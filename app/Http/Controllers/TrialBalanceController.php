<?php

namespace App\Http\Controllers;

use App\Models\{Property, User};
use App\Services\TrialBalance\{ChartOfAccounts, DailyChecks, TrialBalanceReport};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;

class TrialBalanceController extends Controller
{
    public function __construct(private readonly TrialBalanceReport $report) {}

    private function can(string $permission): bool
    {
        return Gate::any(['super-admin', 'trial balance.tab'])
            && Gate::any(['super-admin', $permission])
            && Gate::none(['is-tenant', 'is-owner'])
            && !in_array(Auth::user()?->role, [User::ROLE_TENANT, User::ROLE_OWNER], true);
    }

    /** The company whose books are shown. Only a super admin can choose another one. */
    private function managementAccount(Request $request): ?User
    {
        $roles = [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN];
        if (Gate::allows('super-admin')) {
            $id = $request->validate(['management_user_id' => ['nullable', 'ulid']])['management_user_id'] ?? null;

            return $id ? User::whereIn('role', $roles)->findOrFail($id) : null;
        }
        $user = get_effective_user();
        abort_unless($user && in_array($user->role, $roles, true), 403);

        return $user;
    }

    private function day(Request $request): Carbon
    {
        try {
            $day = $request->validate(['date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today']],
                ['date.before_or_equal' => 'Choose today or an earlier day.'])['date'] ?? null;
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('admin.trial-balance.index', $request->only('management_user_id')));
        }

        return $day ? Carbon::createFromFormat('!Y-m-d', $day) : today();
    }

    private function property(Request $request, User $manager): ?Property
    {
        $id = $request->validate(['property_id' => ['nullable', 'ulid']])['property_id'] ?? null;

        return $id ? Property::ofManagement($manager)->findOrFail($id) : null;
    }

    public function index(Request $request, DailyChecks $checks)
    {
        if (!$this->can('trial balance.tab')) return view('errors.403');
        $manager = $this->managementAccount($request);
        $day = $this->day($request);
        $managers = Gate::allows('super-admin')
            ? User::whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])->orderBy('name')->get(['id', 'name']) : collect();
        if (!$manager) return view('adminSide.trialBalance.index', compact('manager', 'managers', 'day'));

        $property = $this->property($request, $manager);
        $report = $this->report->build($manager, $day, $property);
        $check = $property ? null : $this->report->check($manager, $day);

        return view('adminSide.trialBalance.index', [
            'manager' => $manager, 'managers' => $managers, 'day' => $day, 'property' => $property,
            'properties' => Property::ofManagement($manager)->orderBy('name')->get(['id', 'name'])->pluck('name', 'id'),
            'report' => $report, 'checks' => $checks->run($manager, $day, $property),
            'check' => $check, 'changedAfterCheck' => $check && $check->figures != $report['day_figures'],
            'fingerprint' => TrialBalanceReport::fingerprint($report),
            'canCheck' => $this->can('trial balance.mark day as checked'),
            'canPrint' => $this->can('trial balance.print'),
            'canManageAccounts' => $this->can('trial balance.manage accounts'),
        ]);
    }

    /** The transactions behind one account, loaded when the account is opened. */
    public function entries(Request $request)
    {
        if (!$this->can('trial balance.tab')) return response()->json(['message' => 'You have no permission.'], 403);
        $manager = $this->managementAccount($request);
        if (!$manager) return response()->json(['message' => 'Choose a management account first.'], 422);
        $input = $request->validate(['account' => ['required', 'string', 'max:60'], 'page' => ['nullable', 'integer', 'min:1']]);

        return view('adminSide.trialBalance.entries', [
            'entries' => $this->report->entries($manager, $this->day($request), $input['account'], $this->property($request, $manager), (int) ($input['page'] ?? 1)),
        ]);
    }

    public function markChecked(Request $request)
    {
        if (!$this->can('trial balance.mark day as checked')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        abort_unless($manager, 404);
        $day = $this->day($request);
        $money = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'];
        $data = $request->validate([
            'cash_counted' => $money, 'bank_counted' => $money,
            'remarks' => ['nullable', 'string', 'max:255'], 'seen' => ['required', 'string', 'size:64'],
        ], [], ['cash_counted' => 'cash counted', 'bank_counted' => 'bank received']);
        $cents = fn (string $field) => (int) round((float) $data[$field] * 100);
        $this->report->markChecked($manager, $day, ['cash' => $cents('cash_counted'), 'bank' => $cents('bank_counted'),
            'remarks' => $data['remarks'] ?? null, 'seen' => $data['seen']], Auth::user());

        return $this->backToDay($request, $manager, $day)->with('success', $day->format('d/m/Y').' is marked as checked.');
    }

    public function updateAccounts(Request $request)
    {
        if (!$this->can('trial balance.manage accounts')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        abort_unless($manager, 404);
        $data = $request->validateWithBag('accounts', ChartOfAccounts::for($manager->id)->rules(), ChartOfAccounts::messages());
        ChartOfAccounts::save($manager->id, $data);

        return $this->backToDay($request, $manager, $this->day($request))->with('success', 'Accounts saved.');
    }

    private function backToDay(Request $request, User $manager, Carbon $day)
    {
        return redirect()->route('admin.trial-balance.index', array_filter([
            'date' => $day->toDateString(),
            'management_user_id' => Gate::allows('super-admin') ? $manager->id : null,
        ]));
    }
}
