<?php

namespace App\Http\Controllers;

use App\Models\{BankUser, Tenants};
use App\Services\{LeaseService};
use App\Models\User;
use App\Models\Room;
use App\Models\Unit;
use App\Models\Property;
use App\Http\Controllers\InvoiceController;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\{Auth, Gate, Log, DB};
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use App\Traits\RoleBasedDataTrait;
use App\Services\FileService;
use App\Services\BankAccountService;
use App\Services\CompanyService;
use App\Services\Hub\HubInvitationService;
use App\Models\Lease;
use App\Models\Invoice;

class TenantsController extends Controller
{
    use RoleBasedDataTrait;
    use \App\Http\Controllers\Concerns\HandlesBulkOperations;

    public const IC_DOCUMENT_RULES = 'nullable|file|max:2048|mimes:jpeg,png,jpg,gif,pdf|mimetypes:image/jpeg,image/png,image/gif,application/pdf';

    public function leases()
    {
        $user = Auth::user();
        $tenant = $user->tenant;

        $leases = Lease::with([
            'tenant.user',
            'charges',
            'documentTemplate',

            // 根据不同 Lease 类型加载对应资料
            'leasable' => function ($morphTo) {
                $morphTo->morphWith([
                    Room::class => ['unit.owner'],
                    Unit::class => ['owner'],
                    Property::class => ['owner'],
                ]);
            },
        ])
            // Tenant 只能查看属于自己的 Lease
            ->where('tenant_id', $tenant->id)
            ->where('is_current', true)
            ->latest()
            ->get();

        return view('tenantSide.tenants.leases.index', compact('leases'));
    }

    public function leaseShow(Lease $lease)
    {
        $user = Auth::user();

        $tenant = $user->tenant;

        if (!$tenant) {
            abort(404, 'Tenant profile not found.');
        }

        // 防止 Tenant 透過修改 URL 查看其他 Tenant 的 Lease
        if ($lease->tenant_id !== $tenant->id) {
            abort(403);
        }

        $lease->load([
            'tenant.user',
            'charges.feeType',
            'documentTemplate',

            'leasable' => function ($morphTo) {
                $morphTo->morphWith([
                    Room::class => ['unit.owner.owner'],
                    Unit::class => ['owner.owner'],
                    Property::class => ['owner.owner'],
                ]);
            },
        ]);

        return view('tenantSide.tenants.leases.show', compact('lease'));
    }

    public function bulkEdit(\App\Services\TenantBulkService $bulkService)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.bulk edit')) {
            return view('errors.403');
        }

        if (Gate::denies('super-admin') && (Gate::denies('tenant.tab') ||
            (Gate::denies('tenant.edit') && Gate::denies('tenant.create')))) {
            return view('errors.403');
        }

        $user = get_effective_user();
        if (!$user || $user->role === 'tenant') {
            return view('errors.403');
        }

        $canEditBank = Gate::allows('super-admin') || Gate::allows('tenant.modify bank details');
        $query = Tenants::with(['user.companies', 'emergencyContacts'])->where('status', 'active');
        $query->forManagement($user);
        if ($canEditBank) {
            $query->with(['user.bankDetails' => fn ($banks) => $banks->wherePivot('is_default', true)]);
        }

        $input = request()->validate([
            'after' => ['nullable', 'ulid'],
            'ids' => ['sometimes', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'ulid', 'distinct'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $search = trim($input['search'] ?? '');
        if (request()->expectsJson() && isset($input['ids'])) {
            $query->whereIn('id', $input['ids']);
        } else {
            if ($search !== '') {
                $query->searchNameOrIc($search);
            }
            if (request()->expectsJson() && ! empty($input['after'])) {
                $query->where('id', '>', $input['after']);
            }
        }
        $tenants = $query->orderBy('id')->simplePaginate(50, ['*'], 'page', 1);
        $canViewDocuments = Gate::allows('super-admin') || Gate::allows('tenant.view IC');
        $rows = $tenants->getCollection()->map(function (Tenants $tenant) use ($canEditBank, $canViewDocuments, $bulkService): array {
            $company = $tenant->user?->companies->first();
            $bank = $canEditBank ? $tenant->user?->bankDetails->first() : null;
            $existingFiles = [];
            foreach (['icPhoto' => $tenant->ic_photo_path, 'companyLogo' => $company?->logo_path, 'ssmCertificate' => $company?->ssm_cert_path] as $field => $path) {
                if (!$path || ($field !== 'companyLogo' && !$canViewDocuments)) continue;
                $existingFiles[$field] = ['name' => basename($path), 'url' => route('admin.tenants.bulk-file', ['tenant' => $tenant->id, 'field' => $field]), 'isPdf' => strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf'];
            }

            return [
                'key' => $tenant->id,
                'identityScope' => $tenant->created_by,
                'userId' => $tenant->user_id,
                'version' => $bulkService->revision($tenant, $canEditBank),
                'existingFiles' => $existingFiles,
                'name' => $tenant->user?->name ?? '',
                'email' => $tenant->user?->email ?? '',
                'type' => $tenant->tenant_type,
                'phone' => $tenant->phone ?? '',
                'ic' => $tenant->ic_number ?? '',
                'passport' => $tenant->passport ?? '',
                'nationality' => $tenant->nationality ?? '',
                'gender' => $tenant->gender ?? '',
                'occupation' => $tenant->occupation ?? '',
                'companyName' => $company?->name ?? '',
                'ssmOld' => $company?->ssm_old_number ?? '',
                'ssmNew' => $company?->ssm_new_number ?? '',
                'companyPhone' => $company?->phone ?? '',
                'companyEmail' => $company?->email ?? '',
                'companyAddress' => $company?->address ?? '',
                'bankName' => $bank?->bank_name ?? '',
                'bankCode' => $bank?->bank_code ?? '',
                'accountHolder' => $bank?->account_holder_name ?? '',
                'accountNumber' => '',
                'accountLastFour' => $bank?->account_number ? substr($bank->account_number, -4) : '',
                'contacts' => $tenant->emergencyContacts->map(fn ($contact) => [
                    'name' => $contact->name, 'phone' => $contact->phone, 'relationship' => $contact->relationship,
                ])->values()->all(),
            ];
        })->values();

        $gridConfig = ['rowsUrl' => route('admin.tenants.bulk-edit'), 'identityScope' => $user->id,
            'nextCursor' => !isset($input['ids']) && $tenants->hasMorePages() ? $rows->last()['key'] : null,
            'searchTerm' => $search, 'searchHasMatches' => $rows->isNotEmpty()];
        if (request()->expectsJson()) {
            return response()->json(['rows' => $rows, 'nextCursor' => $gridConfig['nextCursor']])->header('Cache-Control', 'no-store');
        }

        $draftKey = $this->bulkDraftKey($user, $tenants->currentPage());

        $saveRequestKey = (string) Str::uuid();
        $pending = \App\Models\TenantBulkOperation::where('actor_id', Auth::id())->where('manager_id', $user->id);
        if (request()->filled('operation')) {
            if (!Str::isUuid(request('operation'))) abort(404);
            $operation = $pending->where('request_key', request('operation'))->firstOrFail();
        } else {
            $operation = $pending->where('page', $tenants->currentPage())->whereNull('acknowledged_at')->latest()->first();
        }
        $operationKey = $operation && !$operation->acknowledged_at ? $operation->request_key : null;
        $progressConfig = ['statusUrl' => route('admin.tenants.bulk-progress', '__KEY__'), 'completeUrl' => route('admin.tenants.bulk-complete', '__KEY__'),
            'initialProgress' => $operationKey ? app(\App\Services\TenantBulkOperationService::class)->progress($operation) : null];

        return view('adminSide.tenants.bulk-edit', compact('tenants', 'rows', 'canEditBank', 'draftKey', 'saveRequestKey', 'operationKey', 'progressConfig', 'gridConfig'));
    }

    public function bulkFile(Tenants $tenant, string $field, FileService $files)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.bulk edit')) {
            return response()->view('errors.403', [], 403);
        }

        $manager = get_effective_user();
        if (!$manager || $manager->role === 'tenant' || (Gate::denies('super-admin') &&
            (Gate::denies('tenant.tab') || ($field !== 'companyLogo' && Gate::denies('tenant.view IC'))))) {
            return response()->view('errors.403', [], 403);
        }
        if (Gate::denies('super-admin') && ($manager->role === 'owner' ? $tenant->owner_id : $tenant->created_by) !== $manager->id) abort(404);
        $tenant->loadMissing('user.companies');
        $path = match ($field) {
            'icPhoto' => $tenant->ic_photo_path,
            'companyLogo' => $tenant->user?->companies->first()?->logo_path,
            'ssmCertificate' => $tenant->user?->companies->first()?->ssm_cert_path,
            default => null,
        };
        if (!$path) abort(404);
        if ($field === 'companyLogo') {
            $disk = \Illuminate\Support\Facades\Storage::disk('public');
            if (!$disk->exists($path)) abort(404);
            return $disk->response($path, basename($path), ['X-Content-Type-Options' => 'nosniff']);
        }
        $response = $files->getStreamResponse($path);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    public function bulkSave(\App\Http\Requests\BulkTenantRequest $request, \App\Services\TenantBulkOperationService $operations)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.bulk edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $manager = get_effective_user();
        return $this->startBulkSave($request, $operations, 'admin.tenants', $manager ? $this->bulkDraftKey($manager, $request->integer('page')) : '');
    }

    public function bulkProgress(string $requestKey, \App\Services\TenantBulkOperationService $operations)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.bulk edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        return $this->operationProgress($requestKey, $operations);
    }

    public function bulkComplete(string $requestKey, \App\Services\TenantBulkOperationService $operations)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.bulk edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        return $this->completeBulkSave($requestKey, $operations, 'admin.tenants', 'tenant');
    }

    private function bulkDraftKey(User $manager, int $page): string
    {
        return 'tenant-bulk:v1:'.Auth::id().':'.$manager->id.':'.$page.':'.implode('', [
            (int) Gate::allows('super-admin'), (int) Gate::allows('tenant.create'),
            (int) Gate::allows('tenant.edit'), (int) Gate::allows('tenant.delete'),
            (int) (Gate::allows('super-admin') || Gate::allows('tenant.modify bank details')),
        ]);
    }

    public function index(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.tab')) {
            return view('errors.403');
        }

        $user = get_effective_user();

        if ($user->role === 'tenant') {
            return view('adminSide.tenants.dashboard');
        }

        // 1. 预加载关联
        $query = Tenants::with(['user.companies', 'emergencyContacts', 'leases.room'])
            ->where('tenants.status', 'active');

        // --- 权限范围过滤重构 ---
        if (in_array($user->role, ['agent', 'agentAdmin', 'ownerAdmin'])) {
            $query->where('tenants.created_by', $user->id);
        } elseif ($user->role === ['owner']) {
            $query->where('tenants.owner_id', $user->id);
        }
        // ----------------------------

        // 2. 搜索逻辑 (包含展示的所有字段)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('users.name', 'like', '%' . $search . '%')
                        ->orWhere('users.email', 'like', '%' . $search . '%');
                })
                    ->orWhere('tenants.phone', 'like', '%' . $search . '%')
                    ->orWhere('tenants.ic_number', 'like', '%' . $search . '%')
                    ->orWhere('tenants.passport', 'like', '%' . $search . '%')
                    ->orWhere('tenants.nationality', 'like', '%' . $search . '%')
                    ->orWhere('tenants.gender', 'like', '%' . $search . '%')
                    ->orWhere('tenants.occupation', 'like', '%' . $search . '%');
            });
        }

        // 3. 排序逻辑 (Details: n, Contact Info: p, Joined Date: jd)
        $sort = $request->get('sort');
        if ($sort) {
            if (str_starts_with($sort, 'n_')) {
                $direction = str_ends_with($sort, '_asc') ? 'asc' : 'desc';
                $query->join('users', 'tenants.user_id', '=', 'users.id')
                    ->select('tenants.*')
                    ->orderBy('users.name', $direction);
            } elseif (str_starts_with($sort, 'p_')) {
                $direction = str_ends_with($sort, '_asc') ? 'asc' : 'desc';
                $query->orderBy('tenants.phone', $direction);
            } elseif (str_starts_with($sort, 'jd_')) {
                $direction = str_ends_with($sort, '_asc') ? 'asc' : 'desc';
                $query->orderBy('tenants.created_at', $direction);
            } else {
                $query->orderBy('tenants.created_at', 'asc');
            }
        } else {
            $query->orderBy('tenants.created_at', 'asc');
        }

        $tenants = $query->paginate(10)->onEachSide(1)->withQueryString();

        return view('adminSide.tenants.index', compact('tenants'));
    }
    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.create')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        return view('adminSide.tenants.create');
    }

    public function store(Request $request, FileService $fileService, BankAccountService $bankAccountService, CompanyService $companyService)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.create')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // 1. 处理随机 Email
        if (!$request->filled('email') || $request->boolean('random_email')) {
            $request->merge(['email' => 'tenant_' . time() . '_' . Str::random(5) . '@anysio.local']);
        }

        // 2. 校验数据 (统一抛出 ValidationException)
        $canModifyBankDetails = Gate::allows('super-admin') || Gate::allows('tenant.modify bank details');
        $this->validateTenantData($request, null, null, $canModifyBankDetails);

        $effectiveUser = get_effective_user();
        $effectiveUserId = $effectiveUser ? $effectiveUser->id : Auth::id();

        $user = DB::transaction(function () use ($request, $fileService, $bankAccountService, $effectiveUserId, $canModifyBankDetails, $companyService) {

            // 4. 创建租客 User 账号
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make(Str::random(10)),
                'role' => 'tenant',
            ]);

            // 5. 准备 Tenant 基础数据
            $tenantType = $request->input('tenant_type', 'individual');
            
            $data = [
                'user_id' => $user->id,
                'created_by' => $effectiveUserId,
                'tenant_type' => $tenantType,
                'phone' => $request->phone,
            ];

            // 根据类型区分字段写入
            if ($tenantType === 'corporate') {
                
                // 清空个人字段
                $data['ic_number'] = null;
                $data['passport'] = null;
                $data['nationality'] = null;
                $data['gender'] = null;
                $data['occupation'] = null;
                $data['address'] = null;

                // 公司 SSM 证书上传处理
                if ($request->filled('company_name')) $companyService->saveForTenant($user, $request->only(['company_name', 'ssm_old_number', 'ssm_new_number', 'company_address', 'company_phone', 'company_email']), $request->file('ssm_cert_path'), $request->file('company_logo'));
            } else {
                // 个人租客数据
                $data['nationality'] = $request->nationality;
                $data['gender'] = $request->gender;
                $data['occupation'] = $request->occupation;
                $data['address'] = $request->address;

                // 身份类型清理
                if ($request->identity_type === 'ic') {
                    $data['ic_number'] = $request->ic_number;
                    $data['passport'] = null;
                } else {
                    $data['passport'] = $request->passport;
                    $data['ic_number'] = null;
                }

                // 个人证件图片处理
                if ($request->hasFile('ic_photo_path')) {
                    $userId = Auth::id();
                    $data['ic_photo_path'] = $fileService->upload(
                        $request->file('ic_photo_path'),
                        $userId,
                        'tenant_ic'
                    );
                }
            }

            $tenant = Tenants::create($data);

            if ($canModifyBankDetails && $request->filled('bank_name')) {
                $bankAccountService->saveForUser($user, $request->only([
                    'bank_name',
                    'bank_code',
                    'account_holder_name',
                    'account_number',
                    'is_default',
                ]));
            }

            // 6. 紧急联系人处理
            if ($request->has('emergency_contacts')) {
                foreach ($request->emergency_contacts as $contact) {
                    if (empty($contact['name']) || empty($contact['phone']))
                        continue;
                    $tenant->emergencyContacts()->create([
                        'name' => $contact['name'],
                        'phone' => $contact['phone'],
                        'relationship' => $contact['relationship'] ?? '',
                    ]);
                }
            }

            return $user;
        });

        // After the commit, so the record stays even when the hub cannot be reached.
        $inviteNote = $request->boolean('send_login_invite')
            ? HubInvitationService::addedSummary(app(HubInvitationService::class)->inviteAdded([$user]))
            : null;

        return redirect()->route('admin.tenants.index')->with('success', trim('Tenant created successfully. '.$inviteNote));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tenants $tenant)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // No need to fetch users list as the user field is disabled/readonly
        $tenant->load(['emergencyContacts', 'user.companies']);
        $bankDetail = app(BankAccountService::class)->getDefaultForUser($tenant->user);
        //dd($tenant->emergencyContacts->toArray());
        return view('adminSide.tenants.edit', compact('tenant', 'bankDetail'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Tenants $tenant, FileService $fileService, BankAccountService $bankAccountService, CompanyService $companyService)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // 1. 执行验证（内部若失败会抛出异常，自动返回）
        $request->mergeIfMissing([
            'email' => $tenant->user->email, 'phone' => $tenant->phone,
            'nationality' => $tenant->nationality, 'gender' => $tenant->gender, 'occupation' => $tenant->occupation,
            'address' => $tenant->address,
            'ic_number' => $tenant->ic_number, 'passport' => $tenant->passport,
            'identity_type' => $tenant->passport ? 'passport' : 'ic',
        ]);
        if (!$request->filled('email')) $request->merge(['email' => $tenant->user->email]);
        $request->merge(['tenant_type' => $tenant->tenant_type]);
        $canModifyBankDetails = Gate::allows('super-admin') || Gate::allows('tenant.modify bank details');
        $this->validateTenantData($request, $tenant->id, $tenant->user_id, $canModifyBankDetails);

        return DB::transaction(function () use ($tenant, $request, $fileService, $bankAccountService, $canModifyBankDetails, $companyService) {

            // 2. 更新关联的 User 账号
            $tenant->user->update([
                'name' => $request->name,
                'email' => $request->email,
                'email_verified_at' => $request->boolean('is_email_verified')
                    ? ($tenant->user->email_verified_at ?? now())
                    : null,
            ]);

            // 3. 准备 Tenant 基础数据
            $data = [
                'phone' => $request->phone,
            ];

            // 4. 根据租客类型分流更新字段
            if ($tenant->tenant_type === 'corporate') {

                // 清理个人字段
                $data['ic_number'] = null;
                $data['passport'] = null;
                $data['nationality'] = null;
                $data['gender'] = null;
                $data['occupation'] = null;
                $data['address'] = null;

                // 公司 SSM 证书更新处理
                if ($request->filled('company_name')) $companyService->saveForTenant($tenant->user, $request->only(['company_name', 'ssm_old_number', 'ssm_new_number', 'company_address', 'company_phone', 'company_email']), $request->file('ssm_cert_path'), $request->file('company_logo'));
            } else {
                // 个人租客数据
                $data['nationality'] = $request->nationality;
                $data['gender'] = $request->gender;
                $data['occupation'] = $request->occupation;
                $data['address'] = $request->address;

                // 身份类型与号码清理
                $data['ic_number'] = $request->identity_type === 'ic' ? $request->ic_number : null;
                $data['passport'] = $request->identity_type === 'passport' ? $request->passport : null;

                // 个人证件图片处理
                if ($request->hasFile('ic_photo_path')) {
                    $userId = Auth::id();

                    if (!empty($tenant->ic_photo_path)) {
                        $fileService->delete($tenant->ic_photo_path);
                    }

                    $data['ic_photo_path'] = $fileService->upload(
                        $request->file('ic_photo_path'),
                        $userId,
                        'tenant_ic'
                    );
                }
            }

            $tenant->update($data);

            if ($canModifyBankDetails && $request->filled('bank_name')) {
                $bankAccountService->saveForUser($tenant->user, $request->only([
                    'bank_name',
                    'bank_code',
                    'account_holder_name',
                    'account_number',
                    'is_default',
                ]));
            }

            // 5. 处理紧急联系人 (逻辑修正)
            if ($request->has('emergency_contacts')) {
                // 先一次性清空旧的
                $tenant->emergencyContacts()->delete();

                // 一次性插入新的
                foreach ($request->emergency_contacts as $contact) {
                    $name = trim($contact['name'] ?? '');

                    // 过滤掉被标记删除或名字为空的行
                    if ($name !== '' && ($contact['delete'] ?? '0') !== '1') {
                        $tenant->emergencyContacts()->create([
                            'name' => $name,
                            'phone' => $contact['phone'] ?? '',
                            'relationship' => $contact['relationship'] ?? '',
                        ]);
                    }
                }
            }

            return redirect()->route('admin.tenants.index')
                ->with('success', 'Tenant and User updated successfully.');
        });
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tenants $tenant)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.delete')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        $manager = get_effective_user();
        if (Gate::denies('super-admin') && ($manager?->role === 'owner' ? $tenant->owner_id : $tenant->created_by) !== $manager?->id) abort(404);

        if ($tenant->leases()->unsettled()->exists()) {
            return redirect()->back()->with('error', 'This tenant still has a lease that is running, ended without checkout, or waiting for its refund. Check out the tenant and complete the refund, or cancel the lease, before making the tenant inactive.');
        }

        $tenant->update(['status' => 'inactive']);

        return redirect()->route('admin.tenants.index')->with('success', 'Tenant is inactive.');
    }

    public function dashboard(\App\Services\TenantDashboardService $dashboard)
    {
        return view('tenantSide.tenants.dashboard', $dashboard->data(Auth::user()));
    }

    public function invoices()
    {
        $user = Auth::user();

        $tenant = $user->tenant;

        if (!$tenant) {
            abort(404, 'Tenant profile not found.');
        }

        /*
    |--------------------------------------------------------------------------
    | Tenant Invoices
    |--------------------------------------------------------------------------
    | Tenant 只能看到属于自己 Lease 的 Invoice
    */

        $invoices = app(\App\Services\TenantDashboardService::class)->invoices($user)->with([
            'documentTemplate',
            'lease.tenant.user',
            'lease.leasable',
            'items.feeType',
            'transactions.documentTemplate',
            'transactions.approver',
        ])
            ->latest()
            ->paginate(10);

        return view(
            'tenantSide.tenants.invoices.index',
            compact('invoices')
        );
    }
    public function show(
        Tenants $tenant,
        LeaseService $leaseService,
        BankAccountService $bankAccountService,
        Request $request
    )
    {
        if ((Gate::denies('super-admin') && Gate::denies('tenant.show')) || !$this->canAccessTenant($tenant)) {
            return view('errors.403');
        }

        // 1. 先加载租户的基础关联（不需要分页的）
        $tenant->load([
            'emergencyContacts',
            'user:id,name,email',
            'user.companies',
        ]);
        $bankDetail = $bankAccountService->getDefaultForUser($tenant->user);

        // 2. 单独处理 Lease 的分页查询 (核心修正点)
        $leases = $tenant->leases()
            ->with([
                'charges',
                'leasable' => function ($morph) {
                    $morph->morphWith([
                        Room::class => ['unit'],
                        Unit::class,
                        Property::class,
                    ]);
                }
            ])
            ->orderBy('start_date', 'desc')
            ->paginate(5, ['*'], 'lease_page')
            ->onEachSide(1);

        $latestLease = $leases->first(); // 注意：从分页结果中获取第一个

        $user = get_effective_user();
        $leaseModalData = $leaseService->getLeaseFormPayload($user, $request);

        return view('adminSide.tenants.show', array_merge(
            $leaseModalData,
            [
                'tenant' => $tenant,
                'leases' => $leases,
                'latestLease' => $latestLease,
                'bankDetail' => $bankDetail,
                'walletCents' => (int) app(\App\Services\WalletService::class)->getBalance($tenant->user_id),
            ]
        ));
    }

    public function wallet(Tenants $tenant, \App\Services\WalletHistoryService $history)
    {
        if ((Gate::denies('super-admin') && Gate::denies('tenant.show')) || !$this->canAccessTenant($tenant)) {
            return view('errors.403');
        }

        $tenant->loadMissing('user:id,name');

        return view('adminSide.wallets.transactions', array_merge($history->forUser($tenant->user_id), [
            'holderName' => $tenant->user?->name ?? 'Tenant',
            'holderType' => 'Tenant',
            'backUrl' => route('admin.tenants.show', $tenant),
            'backLabel' => 'Back to Tenant Details',
        ]));
    }

    private function canAccessTenant(Tenants $tenant): bool
    {
        $manager = get_effective_user();

        return $manager !== null && Tenants::forManagement($manager)->whereKey($tenant->getKey())->exists();
    }

    public function showIcPhoto(Request $request, $filename, FileService $fileService)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.view IC')) {
            abort(403);
        }

        $tenant = Tenants::with('user.companies')->where(function ($query) use ($filename) {
            $query->where('ic_photo_path', 'LIKE', '%' . $filename)
                ->orWhereHas('user.companies', fn ($company) => $company->where('ssm_cert_path', 'LIKE', '%' . $filename));
        })->firstOrFail();

        $filePath = $tenant->tenant_type === 'corporate'
            ? $tenant->user->companies->first()?->ssm_cert_path
            : $tenant->ic_photo_path;

        if (!$filePath || basename($filePath) !== $filename) {
            abort(404, 'Document path not found.');
        }

        return $fileService->getStreamResponse($filePath);
    }

    public function viewIc(Tenants $tenant)
    {
        if (Gate::denies('super-admin') && Gate::denies('tenant.view IC')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // Check if neither document is uploaded
        if (empty($tenant->ic_photo_path) && empty($tenant->user->companies->first()?->ssm_cert_path)) {
            abort(404, 'No identity document or SSM certificate uploaded.');
        }

        return view('adminSide.tenants.view-ic', compact('tenant'));
    }


    /**
     * 统一处理 Tenant 和 Emergency Contacts 的验证逻辑 (支援 Individual 与 Corporate)
     */
    private function validateTenantData(Request $request, $tenantId = null, $userId = null, $canModifyBankDetails = false)
    {
        $tenantType = $request->input('tenant_type', 'individual');
        $request->merge(['tenant_type' => $tenantType]);
        if ($request->has('emergency_contacts')) {
            $contacts = $request->input('emergency_contacts') ?? [];
            if (is_array($contacts)) {
                $request->merge(['emergency_contacts' => array_values(array_filter($contacts, fn ($contact) => !is_array($contact) || (($contact['delete'] ?? '0') !== '1' && collect($contact)->except(['delete'])->contains(fn ($value) => filled($value)))))]);
            }
        }


        // 数据清洗处理
        if ($tenantType === 'individual') {
            if ($request->identity_type === 'ic') {
                $request->merge(['passport' => null]);
            } else {
                $request->merge(['ic_number' => null]);
            }
        }

        // 1. 基础字段通用验证
        $rules = [
            'tenant_type' => 'required|in:individual,corporate',
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $userId,
            'phone' => 'nullable|numeric',
            'emergency_contacts' => 'nullable|array',
            'emergency_contacts.*.name' => 'required|string|max:255',
            'emergency_contacts.*.phone' => 'required|numeric',
        ];

        // 2. 根据类型动态追加验证规则
        if ($tenantType === 'corporate') {
            $rules['company_name'] = 'nullable|required_with:ssm_old_number,ssm_new_number,company_address,company_phone,company_email,company_logo,ssm_cert_path|string|max:255';
            $companyId = $userId ? User::findOrFail($userId)->companies()->first()?->id : null;
            $rules['ssm_new_number'] = ['nullable', 'string', 'max:50', Rule::unique('companies', 'ssm_new_number')->ignore($companyId)];
            $rules['ssm_old_number'] = 'nullable|string|max:255';
            $rules['company_phone'] = 'nullable|string|regex:/^[0-9]+$/|max:20';
            $rules['company_email'] = 'nullable|email|max:255';
            $rules['company_logo'] = 'nullable|image|mimes:jpeg,png,webp|max:2048';
            $rules['company_address'] = 'nullable|string|max:500';
            $rules['ssm_cert_path'] = self::IC_DOCUMENT_RULES; // 复用文件验证规则
        } else {
            $rules['identity_type'] = 'nullable|in:ic,passport';
            $rules['ic_number'] = [
                'nullable',
                'numeric',
                'digits:12',
                Rule::unique('tenants', 'ic_number')
                    ->where(function ($query) {
                        return $query->where('created_by', Auth::id())
                            ->where('status', 'active');
                    })
                    ->ignore($tenantId),
            ];
            $rules['passport'] = 'nullable|string|max:30|regex:/^[A-Z0-9]+$/|unique:tenants,passport,' . $tenantId;
            $rules['nationality'] = 'nullable|string|max:100';
            $rules['gender'] = 'nullable|string|in:Male,Female,MALE,FEMALE';
            $rules['occupation'] = 'nullable|string|max:100';
            $rules['address'] = 'nullable|string|max:500';
            $rules['ic_photo_path'] = self::IC_DOCUMENT_RULES;
        }

        if ($canModifyBankDetails) {
            $hasBankInput = $request->anyFilled(['bank_name', 'bank_code', 'account_holder_name', 'account_number']);
            $rules['bank_name'] = ($hasBankInput ? 'required' : 'nullable').'|string|max:255';
            $rules['bank_code'] = 'nullable|string|max:100';
            $rules['account_holder_name'] = ($hasBankInput ? 'required' : 'nullable').'|string|max:255';
            $hasExistingBankAccount = $userId
                ? BankUser::where('user_id', $userId)
                    ->where('is_default', true)
                    ->exists()
                : false;
            $rules['account_number'] = ($hasExistingBankAccount || !$hasBankInput ? 'nullable' : 'required').'|string|regex:/^[0-9]+$/|max:50';
            $rules['is_default'] = 'nullable|boolean';
        }

        $request->validate($rules);

        // 3. 紧急联系人电话重复性检查
        $tenantPhone = trim((string) $request->phone);
        foreach ((array) $request->input('emergency_contacts', []) as $index => $contact) {
            if (($contact['delete'] ?? '0') === '1')
                continue;

            $emergencyPhone = trim($contact['phone'] ?? '');
            if ($emergencyPhone !== '' && $emergencyPhone === $tenantPhone) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "emergency_contacts.{$index}.phone" => 'Emergency contact phone number cannot be the same as the tenant\'s phone number.'
                ]);
            }
        }
    }
}
