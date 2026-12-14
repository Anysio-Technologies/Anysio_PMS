<?php

namespace App\Services\Hub;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Gives someone PMS manages (tenant, owner, staff) an Anysio login. The hub emails them a link to
 * set their password; an email that already has an Anysio account is linked, not duplicated.
 */
class HubInvitationService
{
    private const PLACEHOLDER_DOMAINS = ['@anysio.local', '@example.com'];

    public function __construct(private readonly HubClient $hub) {}

    public function canInvite(User $user): bool
    {
        return filled($user->email) && ! str_ends_with(mb_strtolower($user->email), self::PLACEHOLDER_DOMAINS[0])
            && ! str_ends_with(mb_strtolower($user->email), self::PLACEHOLDER_DOMAINS[1]);
    }

    public function invite(User $user): User
    {
        if (! $this->canInvite($user)) {
            throw ValidationException::withMessages(['email' => 'Add a real email address first, then send the invitation.']);
        }

        $hubUser = $this->hub->invite($user->email, $user->name);

        if (User::where('hub_user_id', $hubUser['id'])->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email is already linked to another person in Anysio PMS.']);
        }
        $user->forceFill(['hub_user_id' => $hubUser['id']])->save();

        return $user;
    }
}
