<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\{User, DocumentTemplate, RefCodePackage};
use App\Services\SubscriptionService;
use App\Services\AccountDefaultsService;
use App\Services\AccountPermissionService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use \Illuminate\Support\Str;
use Carbon\Carbon;
use App\Services\Hub\HubAccountSync;
use App\Services\Hub\HubClient;
use App\Services\Hub\HubException;
use App\Services\Hub\HubMode;

class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly AccountDefaultsService $accountDefaultsService
    ) {}

    public function create(Request $request): View
    {
        $demoRole = in_array($request->query('role'), ['owner', 'agent'], true)
            ? $request->query('role')
            : '';

        $referenceCode = $request->query('ref_code');
        $referenceCode = $demoRole !== '' && is_string($referenceCode) && strlen($referenceCode) <= 100
            ? trim($referenceCode)
            : '';

        // From the hub's "Get started" link: /register?plan=CODE fills in the package code.
        $plan = $request->query('plan');
        if ($referenceCode === '' && is_string($plan) && strlen($plan) <= 100) {
            $referenceCode = trim($plan);
        }

        return view('auth.register', compact('demoRole', 'referenceCode'));
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Tenants, and owners with an agent, already have a record: their agent or owner sends them an
        // invite link. An IC number is not a secret, so it is never enough to take over a record.
        if ($request->role === 'tenant' || ($request->role === 'owner' && $request->has_agent === 'yes')) {
            return back()->withInput($request->only('role', 'has_agent'))
                ->withErrors(['role' => 'Ask your agent or owner to send you your invite link.']);
        }

        // 1. 验证字段
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role' => ['required', 'in:owner,agent'],
            'has_agent' => ['required_if:role,owner', 'in:no'],
            'ref_code' => [
                // 只有 ownerAdmin (owner + no agent) 或 agentAdmin 需要验证
                Rule::requiredIf(($request->role === 'owner' && $request->has_agent === 'no') || $request->role === 'agent'),
                'nullable',
                'string',
                'max:100',
                // 检查 ref_code 必须存在于 ref_code_packages 表的 ref_code 字段中
                Rule::exists('ref_code_packages', 'ref_code')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'terms' => ['accepted'],
        ]);

        $existingUser = User::where('email', $request->email)->first();
        if ($existingUser && $existingUser->status === 'active') {
            return back()->withErrors(['email' => 'This account is already active.']);
        }

        $latestTos = DocumentTemplate::where('category', 'tos')->where('status', 'active')->latest()->first();
        $latestPrivacy = DocumentTemplate::where('category', 'privacy')->where('status', 'active')->latest()->first();

        if (HubMode::enabled()) {
            return $this->storeWithHub($request, $latestTos, $latestPrivacy);
        }

        return DB::transaction(function () use ($request, $latestTos, $latestPrivacy) {
            $user = null;
            $existingUser = User::where('email', $request->email)->first();
            $package = null;
            if ($request->filled('ref_code')) {
                $package = RefCodePackage::where('ref_code', $request->ref_code)
                    ->where('status', 'active')
                    ->first();
            }

            $complianceData = [
                'is_agree' => true,
                'tos_id' => $latestTos?->id,
                'privacy_id' => $latestPrivacy?->id,
                'agreed_at' => now(),
            ];

            // 全新的注册 (ownerAdmin 或 agentAdmin)
            $finalRole = ($request->role === 'owner') ? 'ownerAdmin' : 'agentAdmin';
            
            $user = $existingUser ?: User::create(array_merge([
                'name'     => $request->name,
                'email'    => $request->email,
                'password' => Hash::make($request->password),
                'role'     => $finalRole,
            ], $complianceData));

            if (!$existingUser) {
                $user->forceFill([
                    'account_permissions' => AccountPermissionService::names(),
                ])->save();
            }

            // 2. 如果是旧用户，确保数据被更新（同步新密码、状态等）
            if ($existingUser) {
                $user->update(array_merge([
                    'name'     => $request->name,
                    'password' => Hash::make($request->password),
                    'role'     => $finalRole,
                    'email_verified_at' => null,
                    'status' => 'active',
                ], $complianceData));
            }

            if ($package) {
                $this->subscriptionService->setupSubscription(
                    $user,
                    $package,
                    $finalRole
                );
            }

            $this->accountDefaultsService->initialize($user);

            event(new Registered($user));
            Auth::login($user);

            return redirect(route('login'));
        });
    }

    /**
     * Hub mode (AUTH_DRIVER=hub): the same new management account as above, but the login is an Anysio
     * account created on the hub, so the person then signs in to every Anysio product with it.
     */
    private function storeWithHub(Request $request, ?DocumentTemplate $latestTos, ?DocumentTemplate $latestPrivacy): RedirectResponse
    {
        $hub = app(HubClient::class);
        $compliance = [
            'is_agree' => true,
            'tos_id' => $latestTos?->id,
            'privacy_id' => $latestPrivacy?->id,
            'agreed_at' => now(),
        ];
        $email = mb_strtolower($request->email);
        $back = fn (string $field, string $message) => back()
            ->withInput($request->except('password', 'password_confirmation'))
            ->withErrors([$field => $message]);

        // Agent, or owner without an agent: a new management account with a package code.
        $finalRole = $request->role === 'owner' ? 'ownerAdmin' : 'agentAdmin';

        try {
            $result = $hub->register([
                'name' => $request->name,
                'email' => $email,
                'password' => $request->password,
                'plan_code' => $request->ref_code,
                'account_role' => $finalRole,
            ]);
        } catch (HubException $e) {
            return $back(str_contains(strtolower($e->getMessage()), 'code') ? 'ref_code' : 'email', $e->getMessage());
        }

        DB::transaction(function () use ($result, $email, $finalRole, $compliance) {
            // An old PMS user with this email (not yet linked to the hub) becomes this account.
            $existing = User::where('email', $email)->whereNull('hub_user_id')->first();
            if ($existing) {
                $existing->forceFill([
                    'hub_user_id' => $result['user']['id'],
                    'name' => $result['user']['name'],
                    'role' => $finalRole,
                    'status' => 'active',
                    'email_verified_at' => null,
                    'account_permissions' => AccountPermissionService::names(),
                ])->save();
                $this->accountDefaultsService->initialize($existing);
            }

            $user = app(HubAccountSync::class)->resolveSignIn([
                'user' => $result['user'],
                'subscription' => $result['subscription'] ?? null,
                'organisation' => null,
            ]);
            $user?->forceFill($compliance)->save();
        });

        return $this->toHubSignIn();
    }


    /** The account is ready: sign in once on the hub, which brings them back into PMS. */
    private function toHubSignIn(): RedirectResponse
    {
        return redirect()->route('login');
    }
}
