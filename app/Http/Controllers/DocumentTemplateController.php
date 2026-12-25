<?php

namespace App\Http\Controllers;

use App\Models\Owners;
use App\Models\User;
use App\Models\DocumentTemplate;
use App\Traits\RoleBasedDataTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Services\DocumentTemplateService;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocumentTemplateController extends Controller
{
    use RoleBasedDataTrait;
    
    public function __construct(
        protected DocumentTemplateService $documentTemplateService
    ) {}

    public function index(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.agreement template')) {
            return view('errors.403');
        }

        $search = $request->input('search');
        $categoryFilter = $request->input('category'); 
        
        // 🌟 核心修復：移除 ->where('status', 'active')
        // 改成：利用原生 SQL 子查詢，抓取每個「範本家族」中最新建立的那一筆！
        $query = DocumentTemplate::with(['user']) 
            ->whereIn('id', function($q) {
                $q->selectRaw('MAX(id)')
                  ->from('document_templates')
                  ->groupByRaw('COALESCE(parent_id, id)');
            });

        // 权限判断逻辑
        $user = get_effective_user();
        if (!Gate::allows('super-admin')) {
            if ($user->role === 'agentAdmin') {
                $managedOwnerUserIds = Owners::where('agent_id', $user->id)->pluck('user_id');
                
                $query->where(function($q) use ($user, $managedOwnerUserIds) {
                    $q->where('user_id', $user->id)
                      ->orWhereIn('user_id', $managedOwnerUserIds);
                });
            } else {
                $query->where('user_id', $user->id);
            }
        }

        // 搜索过滤
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('version', 'like', "%{$search}%");
            });
        }

        // 💡 应用类别过滤
        if ($categoryFilter && $categoryFilter !== 'all') {
            $query->where('category', $categoryFilter);
        }

        // 💡 使用 appends($request->query())
        $agreements = $query->latest()->paginate(10)->appends($request->query());

        // 獲取本頁所有協議的「始祖 ID」 (Root Parent ID)
        $rootIds = $agreements->map(function ($a) {
            return $a->parent_id ?: $a->id;
        })->unique()->toArray();

        // 一次性把這些家族的所有成員全部撈出來
        $allHistories = collect();
        if (!empty($rootIds)) {
            $allHistories = DocumentTemplate::whereIn('id', $rootIds)
                ->orWhereIn('parent_id', $rootIds)
                ->orderBy('created_at', 'desc')
                ->get();
        }

        // 💡 將資料整理並綁定給前端
        $agreements->getCollection()->transform(function ($agreement) use ($allHistories) {
            
            $rootId = $agreement->parent_id ?: $agreement->id;
            
            // 將屬於這個家族的成員（含始祖）過濾出來
            $family = $allHistories->filter(function ($h) use ($rootId) {
                return $h->id == $rootId || $h->parent_id == $rootId;
            })->values();

            // 🌟 核心修復：在家族中尋找是否有 'active' 的版本
            $activeMember = $family->firstWhere('status', 'active');

            // 🌟 對調邏輯 (Swapping)：如果有 active 版本，強制讓它成為主卡片；沒有的話，維持最新的 $agreement
            $representative = $activeMember ?: $agreement;

            $representative->html_template = preg_replace("/(\r\n|\r|\n){3,}/", "\n\n", $representative->html_template ?? '');
            
            // 把整個家族的歷史塞進去，並確保 Active 版本永遠排在陣列的第一位
            $representative->full_history = $family->sortBy(function ($h) {
                return $h->status === 'active' ? 0 : 1;
            })->values();

            return $representative;
        });

        $availableCategories = $this->availableCategories();

        return view('adminSide.setting.document_template.index', compact('agreements', 'availableCategories', 'categoryFilter'));
    }

    public function create(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('document template.create')) {
            return view('errors.403');
        }

        $source = null;
        if ($request->filled('from_id')) {
            $source = DocumentTemplate::findOrFail($request->input('from_id'));
            if (!$this->canManageTemplate($source)) {
                return view('errors.403');
            }
        }

        $category = $source?->category ?? $request->input('category', 'agreement');
        abort_unless(isset($this->availableCategories()[$category]), 404);

        return $this->editor($category, source: $source);
    }

    /** Kinds of document this account can write. */
    private function availableCategories(): array
    {
        $platform = in_array(get_effective_user()->role, ['admin', 'superadmin', 'super-admin'], true);

        return ($platform ? ['tos' => 'Terms of Service', 'privacy' => 'Privacy Policy'] : []) + [
            'agreement' => 'Agreement',
            'invoice' => 'Invoice',
            DocumentTemplate::CATEGORY_MAINTENANCE_INVOICE => 'Maintenance Invoice',
            'receipt' => 'Receipt',
            'refund' => 'Refund',
            DocumentTemplate::CATEGORY_STATEMENT => 'Statement',
            DocumentTemplate::CATEGORY_REPORT => 'Report',
        ];
    }

    /** The editor for a new template, a copy of one, or a new version of one. */
    private function editor(string $category, ?DocumentTemplate $documentTemplate = null, ?DocumentTemplate $source = null)
    {
        $user = get_effective_user();
        $rule = app(\App\Services\PremisesUseService::class)->rule($user);
        $form = $this->ownerFormData();
        $companyVariables = array_values(array_filter(
            $this->documentTemplateService->variableNames(),
            fn (string $name) => str_starts_with($name, 'user_') && !preg_match('/bank|account/', $name)
        ));
        $standardLayout = resource_path("document-templates/defaults/{$category}.html");

        return view('adminSide.setting.document_template.editor', $form + [
            'category' => $category,
            'categories' => $this->availableCategories(),
            'documentTemplate' => $documentTemplate,
            'source' => $documentTemplate ?? $source,
            'standardLayout' => is_file($standardLayout) ? file_get_contents($standardLayout) : '',
            'nextVersion' => $documentTemplate ? $this->documentTemplateService->nextVersion($documentTemplate) : '1.0.0',
            // The preview uses the account's own logo and company details with sample data.
            'sample' => $this->documentTemplateService->userVariables($user, 'user', $companyVariables),
            'hiddenVariables' => \App\Services\PremisesUseService::enabled($rule) ? [] : [\App\Services\PremisesUseService::VARIABLE],
            // Owners whose active template would be switched off by a new one ('' is the system).
            'activeOwners' => $documentTemplate ? [] : $this->ownersWithActive($category, $form['ownerOptions']->pluck('id')),
            // Templates the account can copy: the active version of each.
            'copyOptions' => $documentTemplate || $source ? collect() : $this->applyOwnershipFilter(
                DocumentTemplate::query()->where('category', $category)->where('status', 'active'),
                Auth::user(),
                'user_id'
            )->orderBy('title')->limit(100)->get(['id', 'title', 'version']),
        ]);
    }

    private function ownersWithActive(string $category, \Illuminate\Support\Collection $ownerIds): array
    {
        if (in_array($category, DocumentTemplate::MULTI_ACTIVE_CATEGORIES, true)) {
            return [];
        }

        return DocumentTemplate::where('status', 'active')->where('category', $category)
            ->where(fn ($query) => $query->whereIn('user_id', $ownerIds)
                ->when(Gate::allows('super-admin'), fn ($q) => $q->orWhereNull('user_id')))
            ->pluck('user_id')->map(fn (?string $id) => $id ?? '')->unique()->values()->all();
    }

    /** Owner choices shared by the create and edit pages. */
    private function ownerFormData(): array
    {
        $user = get_effective_user();
        $isOwnerAdmin = $user->role === 'ownerAdmin';
        $isAgentAdmin = $user->role === 'agentAdmin';
        $ownerOptions = $isAgentAdmin ? $this->getAuthorizedOwnersOnly() : $this->getAuthorizedOwners();

        // Ensure the current user's account is always available as an option
        if (!$ownerOptions->contains('id', $user->id)) {
            $ownerOptions->prepend($user);
        }

        return compact('user', 'isOwnerAdmin', 'isAgentAdmin', 'ownerOptions') + ['ownerAdmin' => [$user->id, $user->name]];
    }

    /**
     * The account a template is saved for. Only the super admin may leave it
     * empty (a system template) or choose any account; everyone else is kept to
     * their own account and the owners they manage.
     */
    private function templateOwnerId(?string $userId, ?DocumentTemplate $current = null): ?string
    {
        if (Gate::allows('super-admin')) {
            return $userId ?: null;
        }

        $userId = $userId ?: ($current?->user_id ?? get_effective_user()->id);
        if (!$this->ownerFormData()['ownerOptions']->contains('id', $userId)) {
            throw ValidationException::withMessages(['user_id' => 'Choose an owner from the list.']);
        }

        return $userId;
    }

    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'category' => ['required', Rule::in(array_keys($this->availableCategories()))],
            'title' => 'required|string|max:255',
            'details' => 'nullable|string',
            'html_template' => 'required|string|max:'.DocumentTemplate::MAX_HTML_LENGTH,
        ], [
            'title.required' => 'Enter a template title.',
            'html_template.required' => 'Write the document before you save it.',
            'html_template.max' => 'This document is too large to save. Remove a picture or use smaller pictures.',
        ]);
    }

    public function store(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('document template.create')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $validated = $this->validateTemplate($request);
        $validated['user_id'] = $this->templateOwnerId($validated['user_id'] ?? null);
        $validated['version'] = '1.0.0';

        $this->documentTemplateService->create($validated);

        return redirect()
            ->route('admin.document-templates.index')
            ->with('success', 'Document template created successfully.');
    }

    public function activate(DocumentTemplate $documentTemplate)
    {
        if (Gate::denies('super-admin') && Gate::denies('document template.set active document')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        if (!$this->canManageTemplate($documentTemplate)) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $this->documentTemplateService->activate($documentTemplate);

        return redirect()->back()->with('success', 'Template set as active.');
    }

    public function deactivate(DocumentTemplate $documentTemplate)
    {
        if (Gate::denies('super-admin') && Gate::denies('document template.set active document')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        if (!$this->canManageTemplate($documentTemplate)) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        try {
            $this->documentTemplateService->deactivate($documentTemplate);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Template set as inactive. It is no longer offered when you choose a template.');
    }

    /** Same account rule as the templates list: own templates and managed owners' templates. */
    private function canManageTemplate(DocumentTemplate $documentTemplate): bool
    {
        return $this->applyOwnershipFilter(
            DocumentTemplate::query()->whereKey($documentTemplate->id),
            Auth::user(),
            'user_id'
        )->exists();
    }

    public function edit(DocumentTemplate $documentTemplate)
    {
        if (Gate::denies('super-admin') && Gate::denies('document template.edit')) {
            return view('errors.403');
        }
        if (!$this->canManageTemplate($documentTemplate)) {
            return view('errors.403');
        }

        return $this->editor($documentTemplate->category, $documentTemplate);
    }

    public function update(Request $request, DocumentTemplate $documentTemplate)
    {
        if (Gate::denies('super-admin') && Gate::denies('document template.edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        if (!$this->canManageTemplate($documentTemplate)) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // A template keeps its kind; only its content, title and owner can change.
        $request->merge(['category' => $documentTemplate->category]);
        $validated = $this->validateTemplate($request);
        $validated['user_id'] = $this->templateOwnerId($validated['user_id'] ?? null, $documentTemplate);
        $validated['version'] = $this->documentTemplateService->nextVersion($documentTemplate);

        $this->documentTemplateService->createNewVersion($documentTemplate, $validated);

        return redirect()->route('admin.document-templates.index')
                         ->with('success', 'New template version saved successfully!');
    }
}
