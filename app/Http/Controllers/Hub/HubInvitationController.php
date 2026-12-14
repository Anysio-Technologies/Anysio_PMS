<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Models\Owners;
use App\Models\Tenants;
use App\Services\Hub\HubException;
use App\Services\Hub\HubInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** "Invite to log in" on tenant and owner pages (hub mode only). */
class HubInvitationController extends Controller
{
    public function __construct(private readonly HubInvitationService $invitations) {}

    public function tenant(Tenants $tenant): RedirectResponse
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.edit')) {
            return back()->with('error', 'You have no permission.');
        }
        abort_unless(Tenants::forManagement(get_effective_user())->whereKey($tenant->id)->exists() || Gate::allows('super-admin'), 404);

        return $this->send($tenant->user);
    }

    public function owner(Owners $owner): RedirectResponse
    {
        if (Gate::denies('super-admin') && Gate::denies('owner.edit')) {
            return back()->with('error', 'You have no permission.');
        }
        abort_unless(Owners::forManagement(get_effective_user())->whereKey($owner->id)->exists() || Gate::allows('super-admin'), 404);

        return $this->send($owner->user);
    }

    private function send($user): RedirectResponse
    {
        try {
            $this->invitations->invite($user);
        } catch (HubException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Invitation sent to '.$user->email.'. They will get an email to set their password.');
    }
}
