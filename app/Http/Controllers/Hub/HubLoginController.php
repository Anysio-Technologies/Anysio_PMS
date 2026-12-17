<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Services\Hub\HubAccountSync;
use App\Services\Hub\HubClient;
use App\Services\Hub\HubException;
use App\Services\Hub\HubMode;
use App\Services\Hub\HubProducts;
use App\Services\LoginSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Single sign-on with the Anysio hub (OAuth authorization code + PKCE). */
class HubLoginController extends Controller
{
    public function __construct(private readonly HubClient $hub) {}

    public function redirect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('hub.oauth', ['state' => $state, 'verifier' => $verifier]);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return redirect()->away($this->hub->authorizeUrl($state, $challenge));
    }

    public function callback(Request $request, HubAccountSync $sync, LoginSessionService $loginSession): RedirectResponse|Response
    {
        $pending = $request->session()->pull('hub.oauth');
        if (! is_array($pending) || ! hash_equals($pending['state'], (string) $request->query('state'))) {
            return $this->failed('Your sign-in expired. Please try again.');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->failed('Sign-in was cancelled.');
        }

        try {
            $me = $this->hub->me($this->hub->exchangeCode((string) $request->query('code'), $pending['verifier']));
        } catch (HubException $e) {
            return $this->failed($e->getMessage());
        }

        if (($me['user']['status'] ?? null) !== 'active') {
            return $this->failed('Your Anysio account is inactive. Please contact Anysio support.');
        }
        if (empty($me['user']['email_verified_at'])) {
            return $this->failed('Please verify your email in your Anysio account first, then open Anysio PMS again.', HubMode::url('verify-email'), 'Verify my email');
        }

        $user = $sync->resolveSignIn($me);
        if (! $user) {
            return $this->failed('Your Anysio account does not have access to Anysio PMS yet. Ask your agent or company to invite you, or subscribe to a PMS plan in your Anysio account.', HubMode::url('dashboard'), 'Go to my Anysio account');
        }
        if ($user->status !== 'active') {
            return $this->failed('Your Account has been inactive. Please contact administrator');
        }

        Auth::guard('web')->login($user, true);
        // Lets the user menu offer "Change Product" when this person can open more than one Anysio product.
        HubProducts::remember($me['products'] ?? []);

        return $loginSession->complete($request);
    }

    /** A page, not a redirect to "login", which would loop straight back to the hub. */
    private function failed(string $message, ?string $actionUrl = null, ?string $actionLabel = null): Response
    {
        return response()->view('auth.hub-error', [
            'message' => $message,
            'actionUrl' => $actionUrl,
            'actionLabel' => $actionLabel,
            'logoutUrl' => HubMode::url('sso/logout').'?'.http_build_query(['return_to' => route('login')]),
        ], 403);
    }
}
