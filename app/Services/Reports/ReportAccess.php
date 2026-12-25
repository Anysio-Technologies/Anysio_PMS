<?php

namespace App\Services\Reports;

use App\Models\{Report, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{Auth, Gate};

/** Who may open, change and share reports, and for which company. */
class ReportAccess
{
    public const ACCOUNT_ROLES = [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN];

    public function __construct(private readonly Topics $topics) {}

    /** $action is one of the 'reports' permissions; each one also needs the Reports page itself. */
    public function can(string $action): bool
    {
        return Gate::any(['super-admin', 'reports.tab'])
            && Gate::any(['super-admin', "reports.$action"])
            && Gate::none(['is-tenant', 'is-owner'])
            && !in_array(Auth::user()?->role, [User::ROLE_TENANT, User::ROLE_OWNER], true);
    }

    /** The company whose records are used. Only a super admin can choose one, by its id. */
    public function account(?string $chosen = null): ?User
    {
        if (Gate::allows('super-admin')) {
            return $chosen ? User::whereIn('role', self::ACCOUNT_ROLES)->findOrFail($chosen) : null;
        }
        $user = get_effective_user();
        abort_unless($user && in_array($user->role, self::ACCOUNT_ROLES, true), 403);

        return $user;
    }

    /** The company of a saved report, or a 404 when this person may not see the report. */
    public function accountOf(Report $report): User
    {
        $manager = Gate::allows('super-admin') ? $report->manager : $this->account();
        abort_unless($manager && $this->list($manager)->whereKey($report->id)->exists(), 404);

        return $manager;
    }

    /** Reports this person sees: shared ones and their own, about data they may open. */
    public function list(User $manager): Builder
    {
        return Report::query()->visibleTo(Auth::user(), $manager)->whereIn('topic', array_keys($this->topics->allowed()));
    }

    /** The account itself may change every report it sees; staff only the ones they made. */
    public function manages(Report $report): bool
    {
        return $report->created_by === Auth::id() || in_array(Auth::user()->role, [User::ROLE_ADMIN, ...self::ACCOUNT_ROLES], true);
    }
}
