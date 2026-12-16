<?php

namespace App\Services;

use App\Models\User;
use App\Services\Hub\HubInvitationService;
use App\Services\Hub\HubMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agents often do not know a tenant's or owner's email when they add them. "Share invite link" gives
 * them a one-time link to send instead; the person opens it and enters their own email, and then
 * gets the usual email to set their password. An IC number alone never gives access.
 */
class AccountInviteLinkService
{
    public const VALID_DAYS = 7;

    private const TOKEN_LENGTH = 48;

    public function __construct(private readonly HubInvitationService $invitations) {}

    /** A new link replaces the last one, so a link sent to the wrong person can be cancelled. */
    public function create(User $user): string
    {
        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['invite' => 'This person is not active, so they cannot get a login.']);
        }

        $token = Str::random(self::TOKEN_LENGTH);
        $user->forceFill([
            'invite_token_hash' => hash('sha256', $token),
            'invite_expires_at' => now()->addDays(self::VALID_DAYS),
        ])->save();

        return route('invite.show', $token);
    }

    public function find(string $token): ?User
    {
        return $this->query($token)?->first();
    }

    /**
     * Saves the email and sends the set-password email. Returns false when the link is no longer valid.
     *
     * @throws ValidationException when the email cannot be used
     * @throws \App\Services\Hub\HubException when the hub cannot be reached (nothing is saved)
     */
    public function accept(string $token, string $email): bool
    {
        $email = mb_strtolower(trim($email));
        if ($this->invitations->isPlaceholder($email)) {
            throw ValidationException::withMessages(['email' => 'Enter your own email address.']);
        }

        $accepted = DB::transaction(function () use ($token, $email) {
            $user = $this->query($token)?->lockForUpdate()->first();
            if (! $user) {
                return false;
            }
            if (User::where('email', $email)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email is already used by another Anysio PMS account. Enter a different email, or ask your agent or owner for help.']);
            }

            $user->forceFill([
                'email' => $email,
                'email_verified_at' => null,
                'invite_token_hash' => null,
                'invite_expires_at' => null,
            ])->save();

            if (HubMode::enabled()) {
                $this->invitations->invite($user); // The hub emails the set-password link.
            }

            return true;
        });

        if ($accepted && ! HubMode::enabled()) {
            Password::sendResetLink(['email' => $email]);
        }

        return $accepted;
    }

    private function query(string $token): ?\Illuminate\Database\Eloquent\Builder
    {
        if (strlen($token) !== self::TOKEN_LENGTH) {
            return null;
        }

        return User::where('invite_token_hash', hash('sha256', $token))
            ->where('invite_expires_at', '>', now())
            ->where('status', 'active');
    }
}
