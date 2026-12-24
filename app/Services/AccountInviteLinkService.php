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

    /**
     * The phone number wa.me needs, with its country code. Records usually hold digits only, so the country has to be
     * told from the number itself. Null when it can't: WhatsApp then asks for the contact. Never guess, because
     * whoever opens the invite link first chooses the email for this person's login.
     */
    public function whatsappNumber(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $phone);
        $international = str_starts_with($phone, '+') || str_starts_with($digits, '00');
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);

        return match (true) {
            strlen($digits) < 9 => null,
            $international => $digits,
            // Malaysian as the forms ask for it: 0123456789.
            str_starts_with($digits, '0') => '6'.$digits,
            // Malaysian mobile without the 0: 12 345 6789, or 11 1234 5678. No complete foreign number has this shape,
            // as the only country code that starts with 1 is followed by 10 digits.
            (bool) preg_match('/^(1[02-46-9]\d{7}|1[15]\d{8})$/', $digits) => '60'.$digits,
            // Too long to be Malaysian without its country code, or clearly Malaysia, Singapore or Brunei.
            strlen($digits) > 10, (bool) preg_match('/^(60\d{8}|65[3689]\d{7}|673\d{7})$/', $digits) => $digits,
            default => null,
        };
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
