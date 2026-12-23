<?php
namespace App\Http\Controllers;

use App\FeeTypeCategory;
use App\Models\{Invoice, Role, Staff, User};
use App\Services\{SettingService, InvoiceService, FeeTypeService, LeasableDisplayService, OwnerBillingService};
use App\Services\SmartScan\ReadingFormat;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\{Log, Auth, Gate};
use Spatie\Permission\Models\{Permission};

class SettingsController extends Controller
{
    public function index(SettingService $settingService)
    {
        $settingsUser = request()->attributes->get('settings_account') ?? Auth::user();
        $settingsAccounts = Gate::allows('super-admin') ? User::whereNotNull('email_verified_at')->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'role']) : collect();
        $staffIds = $settingsAccounts->where('role', User::ROLE_STAFF)->pluck('id');
        $staffBossNames = $staffIds->isEmpty() ? [] : Staff::whereIn('user_id', $staffIds)
            ->with('user_management:id,user_id', 'user_management.user:id,name')->get(['user_id', 'user_mgnt_id'])
            ->mapWithKeys(fn ($staff) => [$staff->user_id => $staff->user_management?->user?->name])->filter()->all();
        $settingsAccountId = request()->attributes->get('settings_account')?->id;
        $personalSettingsOnly = Gate::allows('super-admin')
            ? !in_array($settingsUser->role, [User::ROLE_ADMIN, User::ROLE_OWNER_ADMIN, User::ROLE_AGENT_ADMIN], true)
            : in_array($settingsUser->role, [User::ROLE_TENANT, User::ROLE_OWNER], true)
                || (Gate::denies('profile menu.setting') && !in_array(request('tab'), ['fee-types', 'utility'], true));
        $canManagePasskeys = (string) $settingsUser->id === (string) Auth::id()
            && Auth::user()->hasVerifiedEmail() && Gate::any(['super-admin', 'settings.manage passkeys'])
            && \Illuminate\Support\Facades\Schema::hasTable('passkey_credentials');
        $passkeys = $canManagePasskeys ? Auth::user()->passkeys()->latest()->get() : collect();
        $personalData = compact('settingsUser', 'settingsAccounts', 'staffBossNames', 'settingsAccountId', 'personalSettingsOnly', 'canManagePasskeys', 'passkeys');
        if ($personalSettingsOnly) {
            return view('adminSide.setting.index', $personalData);
        }
        $feeTypesRequest = request('tab') === 'fee-types';
        $canFeeTypes = Gate::any(['super-admin', 'fee types.view']);
        if ($feeTypesRequest && !$canFeeTypes) return view('errors.403');
        if ($feeTypesRequest && Gate::denies('super-admin') && Gate::denies('profile menu.setting')) {
            return view('adminSide.setting.index', app(FeeTypeService::class)->settingsData(request()->only('search', 'category')) + [
                'settings' => $settingService->getEffectiveSettings(), 'feeTypesOnly' => true, 'utilityOnly' => true,
            ] + $personalData);
        }
        $utilityRequest = request('tab') === 'utility';
        $canUtilityTariffs = Gate::any(['super-admin', 'settings.utility tab', 'settings.edit utility meter prices'])
            || (Gate::allows('utilities.tab') && Gate::allows('utilities.tariff tab'));
        if ($utilityRequest && !$canUtilityTariffs) return view('errors.403');

        // Utilities-only staff and platform account selection use the same settings view,
        // without loading unrelated payment settings or staff-role data.
        if ($utilityRequest && Gate::denies('super-admin') && Gate::denies('profile menu.setting')) {
            $tariffManager = app(\App\Services\UtilityBillingAccess::class)->manager(request(), true);
            return view('adminSide.setting.index', ['utilityOnly' => true, 'tariffManager' => $tariffManager,
                'settings' => $settingService->getEffectiveSettings($tariffManager),
                'feeTypeSettings' => $canFeeTypes ? $settingService->getEffectiveSettings() : []] +
                ($canFeeTypes ? app(FeeTypeService::class)->settingsData(request()->only('search', 'category')) : []) + $personalData);
        }

        if (Gate::denies('super-admin') && Gate::denies('profile menu.setting')) {
            return view('errors.403');
        }

        /** @var User $user */
        $user = get_effective_user();
        
        // 1. Get resolved settings via service
        $settings = $settingService->getEffectiveSettings($user->id);

        $feeTypeCategoryOptions = collect(FeeTypeCategory::cases())->mapWithKeys(fn ($category) => [
            $category->value => ucfirst($category->value)
        ])->toArray();

        $roles = Role::with('permissions')->where('team_id', $user->id)->get();

        $modules = config('permissions.modules', []);
    
        // Every action in config/permissions.php needs a row. One query finds the missing ones.
        $permissionNames = [];
        foreach ($modules as $moduleName => $actions) {
            foreach ($actions as $key => $value) {
                // A nested action has its own name plus its sub-actions (e.g. 'invoice.record payment', 'invoice.edit penalty').
                foreach (is_array($value) ? [$key, ...$value] : [$value] as $action) {
                    $permissionNames[] = "{$moduleName}.{$action}";
                }
            }
        }
        $existingPermissions = Permission::where('guard_name', 'web')->whereIn('name', $permissionNames)->pluck('name')->all();
        foreach (array_diff(array_unique($permissionNames), $existingPermissions) as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // Fee types that owner billing rules may charge, loaded only when that section is shown.
        $ownerBillingFeeTypes = Gate::any(['super-admin', 'settings.payment collection setting'])
            ? $settingService->filterActiveFeeTypes(
                \App\Models\FeeType::forAccount($user->id)->active()->orderBy('name'), $user->id
            )->mapWithKeys(fn ($fee) => [$fee->id => $fee->name.' ('.ucfirst($fee->category->value).')'])->all()
            : [];
        $ownerBillingProperties = Gate::any(['super-admin', 'settings.payment collection setting'])
            ? OwnerBillingService::pricedProperties($user->id)->mapWithKeys(fn ($property) => [$property->id => $property->display_name])->all()
            : [];

        return view('adminSide.setting.index', compact(
            'settings',
            'ownerBillingFeeTypes',
            'ownerBillingProperties',
            'feeTypeCategoryOptions',
            'roles',
            'modules',
            'settingsAccounts',
            'staffBossNames',
            'settingsAccountId',
            'settingsUser',
            'personalSettingsOnly',
            'canManagePasskeys',
            'passkeys',
        ) + ($canFeeTypes ? app(FeeTypeService::class)->settingsData(request()->only('search', 'category')) : []));
    }

    public function update(Request $request, SettingService $settingService)
    {
        if ($request->has('notification_preferences')) {
            $data = $request->validate([
                'notification_preferences' => ['required', 'array:enabled'],
                'notification_preferences.enabled' => ['required', 'boolean'],
            ]);
            $target = $request->attributes->get('settings_account') ?? Auth::user();
            app(\App\Services\PortalNotificationSettings::class)->savePersonal($target, (bool) $data['notification_preferences']['enabled']);
            if ($request->expectsJson()) {
                session()->flash('success', 'Notification settings updated successfully.');
                return response()->json(['success' => true, 'enabled' => (bool) $data['notification_preferences']['enabled'],
                    'session_status' => ['type' => 'success', 'message' => session('success')]]);
            }
            return redirect()->route('admin.settings.index', ['tab' => 'system', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Notification settings updated successfully.');
        }
        if (in_array(Auth::user()?->role, [User::ROLE_TENANT, User::ROLE_OWNER], true)) {
            return back()->with('error', 'You have no permission.');
        }
        $selectedUser = $request->attributes->get('settings_account');
        if ($selectedUser && !in_array($selectedUser->role, [User::ROLE_ADMIN, User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true) && !$request->has('early_payment_config')) {
            return back()->with('error', 'You have no permission.');
        }
        if ($request->has('portal_notifications')) {
            return back()->with('error', 'You have no permission.');
        }
        if ($request->has('early_payment_config')) {
            if (Gate::denies('super-admin') || ($selectedUser && $selectedUser->role !== User::ROLE_ADMIN)) {
                return back()->with('error', 'You have no permission.');
            }
            $data = $request->validate([
                'early_payment_config' => ['required', 'array:number,mode,is_active'],
                'early_payment_config.number' => ['required', 'integer', 'between:1,365'],
                'early_payment_config.mode' => ['required', 'in:days,months,years'],
                'early_payment_config.is_active' => ['required', 'boolean'],
            ]);
            $settingService->saveSystemEarlyPaymentSettings($data['early_payment_config']);

            return redirect()->route('admin.settings.index', ['tab' => 'system', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Early payment notification settings updated successfully.');
        }
        if ($request->has('utility_payer_config')) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit utility meter prices')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $data = $request->validate(['utility_payer_config.mode' => ['required', Rule::in(SettingService::UTILITY_PAYER_MODES)],
                'utility_payer_config.skip_master_meters' => ['required', 'boolean']]);
            $settingService->saveUtilityPayerSettings(get_effective_user()->id, $data['utility_payer_config']['mode'],
                (bool) $data['utility_payer_config']['skip_master_meters']);
            return redirect()->route('admin.settings.index', ['tab' => 'utility', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Utility bill payer updated successfully.');
        }
        if ($request->has(ReadingFormat::KEY)) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit utility meter prices')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $data = $request->validate([
                ReadingFormat::KEY.'.whole_digits' => ['nullable', 'integer', 'min:1', 'max:'.ReadingFormat::MAX_WHOLE_DIGITS],
                ReadingFormat::KEY.'.decimals' => ['required', 'integer', 'min:0', 'max:'.ReadingFormat::MAX_DECIMALS],
            ], [], [ReadingFormat::KEY.'.whole_digits' => 'whole digits to keep', ReadingFormat::KEY.'.decimals' => 'decimal places']);
            ReadingFormat::save(get_effective_user()->id, $data[ReadingFormat::KEY]);
            return redirect()->route('admin.settings.index', ['tab' => 'utility', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Meter reading format updated successfully.');
        }
        if ($request->has(\App\Services\PremisesUseService::KEY)) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit agreement fields')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $key = \App\Services\PremisesUseService::KEY;
            $data = $request->validate([
                $key => ['required', 'array:premises_use_floors,premises_use_unit_types,premises_use_template_id'],
                "{$key}.premises_use_template_id" => ['nullable', 'string', 'max:64'],
                "{$key}.premises_use_floors" => ['nullable', 'array', 'max:100'],
                "{$key}.premises_use_floors.*" => ['nullable', 'string', 'max:50'],
                "{$key}.premises_use_unit_types" => ['nullable', 'array', 'max:100'],
                "{$key}.premises_use_unit_types.*" => ['nullable', 'string', 'max:100'],
            ]);
            if (!in_array(get_effective_user()?->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true)) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $templateId = $data[$key]['premises_use_template_id'] ?? null;
            if (filled($templateId) && !collect(app(\App\Services\PremisesUseService::class)->options()['templates'])->contains('value', $templateId)) {
                return back()->withInput()->withErrors(["{$key}.premises_use_template_id" => 'Choose one of your active agreement templates.']);
            }
            $settingService->saveLeaseAgreementSettings(get_effective_user()->id,
                $data[$key]['premises_use_floors'] ?? [], $data[$key]['premises_use_unit_types'] ?? [], $templateId ?: null);
            return redirect()->route('admin.settings.index', ['tab' => 'lease', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Agreement fields updated successfully.');
        }
        if ($request->has(LeasableDisplayService::SETTING_KEY)) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit place names')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $key = LeasableDisplayService::SETTING_KEY;
            $data = $request->validate([
                $key => ['required', 'array:show_road_no,apply_to'],
                "{$key}.show_road_no" => ['required', 'boolean'],
                "{$key}.apply_to" => ['nullable', 'array'],
                "{$key}.apply_to.*" => ['distinct', Rule::in(LeasableDisplayService::PLACES)],
            ]);
            $showRoadNo = (bool) $data[$key]['show_road_no'];
            if (!in_array(get_effective_user()?->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true)) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            if ($showRoadNo && empty($data[$key]['apply_to'])) {
                return back()->withInput()->withErrors(["{$key}.apply_to" => 'Choose at least one: Property, Unit or Room.']);
            }
            $settingService->saveLeaseDisplaySettings(get_effective_user()->id, $showRoadNo, $data[$key]['apply_to'] ?? []);
            return redirect()->route('admin.settings.index', ['tab' => 'system', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Name settings updated successfully.');
        }
        if ($request->has('utility_tariff_config')) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit utility meter prices')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $request->validate(['utility_tariff_config' => ['required', 'array']]);
            app(\App\Services\UtilityTariffService::class)->save(get_effective_user()->id, $request->input('utility_tariff_config'));
            return redirect()->route('admin.settings.index', ['tab' => 'utility', 'tariff' => $request->input('utility_tariff_config.profile_id'), 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Utility meter prices updated successfully.');
        }
        if ($request->has(OwnerBillingService::SETTING_KEY)) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit payment collection')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $accountId = get_effective_user()->id;
            // Property prices arrive as one JSON field per charge, so a long list never hits PHP's input limit.
            $input = $request->input(OwnerBillingService::SETTING_KEY);
            foreach (is_array($input['rules'] ?? null) ? $input['rules'] : [] as $i => $rule) {
                if (is_array($rule) && is_string($rule['property_prices'] ?? null)) {
                    $input['rules'][$i]['property_prices'] = json_decode($rule['property_prices'], true) ?? $rule['property_prices'];
                }
            }
            $request->merge([OwnerBillingService::SETTING_KEY => $input]);
            $data = $request->validate(OwnerBillingService::validationRules($accountId) + [
                'is_active.'.OwnerBillingService::SETTING_KEY => ['required', 'boolean'],
            ], [], OwnerBillingService::validationAttributes());
            $settingService->saveOwnerBillingSettings($accountId,
                $data[OwnerBillingService::SETTING_KEY]['rules'] ?? [],
                (bool) $data['is_active'][OwnerBillingService::SETTING_KEY]);
            return redirect()->route('admin.settings.index', ['tab' => 'payment', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Owner billing settings updated successfully.');
        }
        if ($request->has('payment_order_config')) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit recurring invoice')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $data = $request->validate([
                'payment_order_config' => ['required', 'array:oldest_first_groups'],
                'payment_order_config.oldest_first_groups' => ['present', 'array'],
                'payment_order_config.oldest_first_groups.*' => ['nullable', 'distinct', \Illuminate\Validation\Rule::in(array_keys(Invoice::PAYMENT_ORDER_GROUPS))],
            ]);
            $settingService->savePaymentOrder(get_effective_user()->id, $data['payment_order_config']['oldest_first_groups']);
            return redirect()->route('admin.settings.index', ['tab' => 'invoice', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Payment order settings updated successfully.');
        }
        if ($request->has('statement_config')) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit recurring invoice')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $data = $request->validate([
                'statement_config' => ['required', 'array:note'],
                'statement_config.note' => ['nullable', 'string', 'max:1000'],
            ], [], ['statement_config.note' => 'statement note']);
            $settingService->saveStatementNote(get_effective_user()->id, $data['statement_config']['note'] ?? '');
            return redirect()->route('admin.settings.index', ['tab' => 'invoice', 'account_id' => $request->attributes->get('settings_account')?->id])
                ->with('success', 'Statement note updated successfully.');
        }
        if ($request->has('due_date_config')) {
            if (Gate::denies('super-admin') && Gate::denies('settings.edit recurring invoice')) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
            $request->validate(SettingService::recurringInvoiceRules());
        }
        $request->validate([
            'settings' => ['nullable', 'array:late_penalty_config,processing_fee_config'],
            'settings.processing_fee_config' => ['sometimes', 'required', 'array:processing amount,applicable_payment_method'],
            'settings.processing_fee_config.processing amount' => ['required_with:settings.processing_fee_config', 'numeric', 'min:0', 'decimal:0,2'],
            'settings.processing_fee_config.applicable_payment_method' => ['required_with:settings.processing_fee_config', 'array', 'min:1'],
            'settings.processing_fee_config.applicable_payment_method.*' => ['required', 'distinct', \Illuminate\Validation\Rule::enum(\App\Enums\PaymentMethod::class)],
            'is_active.processing_fee_config' => ['sometimes', 'required', 'boolean'],
            'settings.due_date_config' => ['prohibited'],
            'fee_types_config' => ['nullable', 'array'],
            'due_date_config' => ['nullable', 'array'],
            'pending_renewal_config' => ['nullable', 'array'],
            'payment_config' => ['nullable', 'array:allow_unpaid_penalty,auto_pay_from_wallet'],
            'payment_config.allow_unpaid_penalty' => ['sometimes', 'required', 'boolean'],
            'payment_config.auto_pay_from_wallet' => ['sometimes', 'required', 'boolean'],
            'is_active' => ['nullable', 'array'],
        ]);

        // Check every submitted section, including requests sent without the UI.
        foreach ([
            'settings.late_penalty_config' => 'settings.edit late payment',
            'settings.processing_fee_config' => 'settings.edit payment collection',
            'fee_types_config' => 'fee types.change status',
            'pending_renewal_config' => 'settings.edit pending renewal',
            'payment_config' => 'settings.edit payment collection',
        ] as $field => $permission) {
            if ($request->has($field) && Gate::denies('super-admin') && Gate::denies($permission)) {
                return redirect()->back()->with('error', 'You have no permission.');
            }
        }

        $userId = get_effective_user()->id;
        $activeStates = $request->input('is_active', []);

        // Delegate persistence and configuration rule logic to the service
        try {
            $settingService->saveSettings(
                $userId,
                $request->only(['settings', 'fee_types_config', 'due_date_config', 'pending_renewal_config', 'payment_config']),
                $activeStates
            );
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return back()->withInput()->with('error', 'You have no permission.');
        }

        $activeTab = $request->input('tab') ?? $request->query('tab');

        if ($activeTab) {
            return redirect()->route('admin.settings.index', ['tab' => $activeTab, 'account_id' => $request->attributes->get('settings_account')?->id])->with('success', 'Settings updated successfully.');
        }

        return redirect()->back()->with('status', 'settings-updated');
    }

    public function calculatePenaltyPreview(Request $request, Invoice $invoice, \App\Services\InvoicePenaltyService $penalties)
    {
        $data = $request->validate(['payment_date' => ['required', 'date', 'before_or_equal:today']]);
        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => app(\App\Services\RefundService::class)->assertInvoicePaymentAllowed($invoice));
            if ($invoice->amount_balance <= 0 || $invoice->isVoid()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'This invoice is already settled or void. No payment can be recorded.']);
            }
            return response()->json($penalties->quote($invoice, $data['payment_date']));
        } catch (\Illuminate\Validation\ValidationException $exception) {
            session()->flash('error', implode(' ', \Illuminate\Support\Arr::flatten($exception->errors())));
                if ($request->expectsJson()) {
                    return response()->json(['message' => session('error'), 'errors' => $exception->errors(),
                        'session_status' => ['type' => 'error', 'message' => session('error')]], 422);
                }
            throw $exception;
        }
    }

    public function userRolePermissions()
    {
        return redirect()->route('admin.settings.index', ['tab' => 'permissions', 'account_id' => request()->attributes->get('settings_account')?->id]);
    }

    public function updateRolePermissions(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('settings.edit user role')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $request->validate([
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['in:0,1'],
        ]);
        $submittedData = $request->input('permissions', []);
        $manager = get_effective_user();
        $effectiveBossId = $manager?->id;
        $allowed = $manager ? app(\App\Services\AccountPermissionService::class)->delegatablePermissions($manager) : [];

        // 📝 Log incoming request data
        Log::channel('testing')->info('updateRolePermissions Request Received', [
            'effective_boss_id' => $effectiveBossId,
            'submitted_data' => $submittedData,
        ]);

        // 1. Fetch ALL roles for this team so we catch roles where everything was unchecked
        $roles = Role::where('team_id', $effectiveBossId)->get();

        // Validate every role before changing any, so a forged later entry cannot
        // leave earlier roles partially updated or cross workspace boundaries.
        if (array_diff(array_keys($submittedData), $roles->modelKeys())) {
            return redirect()->back()->withInput()->with('error', 'You have no permission.');
        }
        foreach ($submittedData as $rolePermissions) {
            $requested = array_keys(array_filter($rolePermissions, fn ($value) => $value == '1'));
            if (array_diff($requested, $allowed)) {
                return redirect()->back()->withInput()->with('error', 'You have no permission.');
            }
        }

        foreach ($roles as $role) {
            // Grab submitted permissions for this role, or default to an empty array if all were unchecked
            $rolePermissions = $submittedData[$role->id] ?? [];

            $activePermissions = array_keys(array_filter($rolePermissions, function ($value) {
                return $value == '1';
            }));

            // 2. This will now properly wipe out permissions when $activePermissions is empty []
            $role->syncPermissions($activePermissions);

            // 📝 Log each role's sync result
            Log::channel('testing')->info('Role Permissions Synced', [
                'role_id' => $role->id,
                'role_name' => $role->name,
                'synced_permissions' => $activePermissions,
            ]);
        }

        $activeTab = $request->input('active_tab', 'permissions');
        $roleTab = $request->input('role_tab');

        return redirect()->route('admin.settings.index', ['tab' => $activeTab, 'role_tab' => $roleTab, 'account_id' => $request->attributes->get('settings_account')?->id])
            ->with('success', 'Staff role permissions updated successfully.');
    }
}
