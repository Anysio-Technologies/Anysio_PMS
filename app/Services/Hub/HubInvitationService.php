<?php

namespace App\Services\Hub;

use App\Models\User;
use Illuminate\Support\Facades\Log;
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
        return filled($user->email) && ! $this->isPlaceholder($user->email);
    }

    /** Addresses PMS makes up for people added without an email; they cannot receive mail. */
    public function isPlaceholder(string $email): bool
    {
        return str_ends_with(mb_strtolower($email), self::PLACEHOLDER_DOMAINS[0])
            || str_ends_with(mb_strtolower($email), self::PLACEHOLDER_DOMAINS[1]);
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

    /**
     * Invites people staff have just added, when they ticked "Send login invite now". Placeholder emails
     * are skipped, and a failed invite never undoes the new record: staff can resend from the person's page.
     *
     * @param  iterable<User>  $users
     * @return array{sent: int, skipped: int, failed: int}
     */
    public function inviteAdded(iterable $users): array
    {
        $result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        if (! HubMode::enabled()) {
            return $result;
        }

        foreach ($users as $user) {
            if (! $this->canInvite($user)) {
                $result['skipped']++;

                continue;
            }
            try {
                $this->invite($user);
                $result['sent']++;
            } catch (HubException|ValidationException $exception) {
                Log::warning('Login invite for a new person could not be sent.', ['user_id' => $user->id, 'exception_type' => $exception::class]);
                $result['failed']++;
            }
        }

        return $result;
    }

    /** The sentence added to the success message after inviteAdded(), or null when nothing was asked. */
    public static function addedSummary(array $result): ?string
    {
        $total = ($result['sent'] ?? 0) + ($result['skipped'] ?? 0) + ($result['failed'] ?? 0);

        return match (true) {
            $total === 0 => null,
            $total > 1 => "Login invites: {$result['sent']} sent, {$result['skipped']} skipped (no real email), {$result['failed']} could not be sent.",
            $result['sent'] === 1 => 'They will get an email to set their Anysio password.',
            $result['skipped'] === 1 => 'No login invite was sent because the email is not a real address. Use Share invite link on their page.',
            default => 'The login invite could not be sent. Use Resend login invite on their page.',
        };
    }
}
