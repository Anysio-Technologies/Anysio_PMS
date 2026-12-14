<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $redirect = app(\App\Services\LoginSessionService::class)->complete($request, true);
        $request->session()->forget('passkey_setup_offer');
        $user = $request->user();
        // The setup screen is offered once per account; afterwards Settings > System > Passkeys is the place to add one.
        if ($request->boolean('offer_device_setup') && $user->hasVerifiedEmail() && $user->passkey_prompted_at === null
            && \Illuminate\Support\Facades\Gate::any(['super-admin', 'settings.manage passkeys'])
            && !$user->passkeys()->exists()) {
            $user->forceFill(['passkey_prompted_at' => now()])->saveQuietly();
            $request->session()->put('device_sign_in_offer', [
                'user_id' => (string) $user->id,
                'password_hash' => hash('sha256', $user->getAuthPassword()),
                'expires_at' => now()->timestamp + config('passkeys.timeout'),
                'redirect' => $redirect->getTargetUrl(),
            ]);
            return redirect()->route('passkeys.setup');
        }
        return $redirect;
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        app(\App\Services\PushDeviceService::class)->logout($request);
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if (\App\Services\Hub\HubMode::enabled()) {
            // Also end the Anysio account session, so the next person on this device must sign in.
            return redirect()->away(\App\Services\Hub\HubMode::url('sso/logout').'?'.http_build_query(['return_to' => route('welcome')]));
        }

        return redirect('/login')->with('status', 'You have been logged out.');
    }
}
