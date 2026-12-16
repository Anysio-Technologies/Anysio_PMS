<?php

namespace App\Http\Controllers;

use App\Models\Owners;
use App\Models\Tenants;
use App\Models\User;
use App\Services\AccountInviteLinkService;
use App\Services\Hub\HubException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "Share invite link" on tenant and owner pages, and the page the person opens from the link. */
class AccountInviteLinkController extends Controller
{
    public function __construct(private readonly AccountInviteLinkService $links) {}

    public function tenant(Tenants $tenant): RedirectResponse
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.edit')) {
            return back()->with('error', 'You have no permission.');
        }
        abort_unless(Tenants::forManagement(get_effective_user())->whereKey($tenant->id)->exists(), 404);

        return $this->share($tenant->user, $tenant->phone);
    }

    public function owner(Owners $owner): RedirectResponse
    {
        if (Gate::denies('super-admin') && Gate::denies('owner.edit')) {
            return back()->with('error', 'You have no permission.');
        }
        abort_unless(Owners::forManagement(get_effective_user())->whereKey($owner->id)->exists(), 404);

        return $this->share($owner->user, $owner->phone);
    }

    public function show(string $token): View
    {
        $sentTo = session('invite_sent');

        return view('auth.invite-link', [
            'user' => $sentTo ? null : $this->links->find($token),
            'token' => $token,
            'sentTo' => $sentTo,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        try {
            $accepted = $this->links->accept($token, $request->string('email'));
        } catch (HubException $e) {
            return back()->withInput()->withErrors(['email' => $e->getMessage()]);
        }

        return $accepted
            ? redirect()->route('invite.show', $token)->with('invite_sent', mb_strtolower(trim($request->email)))
            : redirect()->route('invite.show', $token);
    }

    private function share(?User $user, ?string $phone): RedirectResponse
    {
        abort_unless($user, 404);

        try {
            $url = $this->links->create($user);
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('invite_link', [
            'url' => $url,
            'name' => $user->name,
            'expires' => $user->invite_expires_at->format('d/m/Y'),
            'whatsapp' => $this->whatsappNumber($phone),
        ]);
    }

    /** wa.me needs the number with its country code: local numbers such as 012-345 6789 become 6012…. */
    private function whatsappNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) < 9) {
            return null;
        }

        return str_starts_with($digits, '0') ? '6'.$digits : $digits;
    }
}
