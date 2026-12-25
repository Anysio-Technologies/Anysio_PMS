<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveReportRequest;
use App\Models\{Report, User};
use App\Services\Reports\{ChoiceLists, DatePeriod, ReportAccess, ReportDefinition, ReportPrinter, ReportRunner, Topics};
use App\Services\Reports\Topics\Topic;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportAccess $access,
        private readonly Topics $topics,
        private readonly ReportRunner $runner,
    ) {}

    public function index(Request $request)
    {
        if (!$this->access->can('tab')) return view('errors.403');
        $manager = $this->chosenAccount($request);
        $search = trim((string) $request->input('search', ''));

        $reports = $manager ? $this->access->list($manager)->with('creator:id,name')
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match->where('name', 'like', "%{$search}%")->orWhere('about', 'like', "%{$search}%")))
            // Default reports first, then the newest.
            ->orderByRaw('default_key IS NULL')->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)->onEachSide(1)->withQueryString() : null;

        return view('adminSide.reports.index', $this->pageData($manager) + [
            'reports' => $reports,
            'managers' => Gate::allows('super-admin') ? User::whereIn('role', ReportAccess::ACCOUNT_ROLES)->orderBy('name')->get(['id', 'name']) : collect(),
            'topicNames' => array_map(fn (Topic $topic) => $topic->name(), $this->topics->all()),
            'changeable' => fn (Report $report) => $this->access->manages($report),
        ]);
    }

    public function show(Report $report)
    {
        if (!$this->access->can('tab')) return view('errors.403');
        $manager = $this->access->accountOf($report);
        try {
            $definition = $this->definition($report, $manager);
        } catch (ValidationException) {
            return $this->toList($manager)->with('error', 'This report uses details that your role cannot see. Ask the person who made it.');
        }

        return view('adminSide.reports.show', $this->pageData($manager) + [
            'report' => $report, 'definition' => $definition, 'periods' => DatePeriod::LABELS,
            'mayEdit' => $this->access->can('edit') && $this->access->manages($report),
            'mayPrint' => Gate::any(['super-admin', 'document template.print']),
        ]);
    }

    public function create(Request $request)
    {
        if (!$this->access->can('create')) return view('errors.403');
        $manager = $this->chosenAccount($request);
        if (!$manager) return redirect()->route('admin.reports.index')->with('error', 'Choose a management account first.');
        if (!$this->topics->allowed()) return $this->toList($manager)->with('error', 'Your role cannot open any data for a report yet.');

        return $this->form($manager, new Report(['name' => '', 'is_shared' => false]));
    }

    public function edit(Report $report)
    {
        if (!$this->access->can('edit')) return view('errors.403');
        $manager = $this->access->accountOf($report);
        if (!$this->access->manages($report)) return $this->noPermission();
        try {
            $definition = $this->definition($report, $manager);
        } catch (ValidationException) {
            return $this->toList($manager)->with('error', 'This report uses details that your role cannot see, so you cannot edit it.');
        }

        return $this->form($manager, $report, $definition);
    }

    public function store(SaveReportRequest $request): JsonResponse
    {
        if (!$this->access->can('create')) return $this->denied();
        $manager = $this->chosenAccount($request) ?? abort(422, 'Choose a management account first.');
        $input = $request->validated();
        if (Report::where('user_id', $manager->id)->count() >= config('reports.max_reports')) {
            return response()->json(['message' => 'Your company has reached the limit of '.config('reports.max_reports').' reports. Delete one you no longer use.'], 422);
        }

        $report = Report::create([
            'user_id' => $manager->id, 'created_by' => Auth::id(), 'name' => $input['name'], 'topic' => $input['topic'],
            'definition' => ReportDefinition::fromInput($this->topics->find($input['topic']), $manager, $request->input('definition'))->toArray(),
            'is_shared' => $input['is_shared'] && $this->access->can('share'),
        ]);

        return $this->saved($report);
    }

    public function update(SaveReportRequest $request, Report $report): JsonResponse
    {
        if (!$this->access->can('edit')) return $this->denied();
        $manager = $this->access->accountOf($report);
        if (!$this->access->manages($report)) return $this->denied();
        $input = $request->validated();
        $topic = $this->topics->find($report->topic);
        $definition = ReportDefinition::fromInput($topic, $manager, $request->input('definition'))->toArray();
        // Columns this person cannot see stay in the report for the people who can.
        $hidden = array_values(array_diff($report->definition['columns'] ?? [], array_keys($topic->allowedFields($manager))));
        $definition['columns'] = [...$definition['columns'], ...array_intersect($hidden, array_keys($topic->fields($manager)))];

        $report->fill(['name' => $input['name'], 'definition' => $definition]);
        // A default report has no maker, so it always stays with the whole company.
        if ($this->access->can('share') && $report->created_by) $report->is_shared = $input['is_shared'];
        $report->save();

        return $this->saved($report);
    }

    public function destroy(Report $report)
    {
        $manager = $this->access->can('delete') ? $this->access->accountOf($report) : null;
        if (!$manager || !$this->access->manages($report)) return $this->noPermission();
        $report->delete();

        return $this->toList($manager)->with('success', "Report \"{$report->name}\" deleted.");
    }

    /* ------------------------------------------------------------------ data */

    /** One page of a saved report. Only the period, the order and the page can differ from what is saved. */
    public function data(Request $request, Report $report): JsonResponse
    {
        if (!$this->access->can('tab')) return $this->denied();
        $manager = $this->access->accountOf($report);
        $input = $request->validate(['page' => ['nullable', 'integer', 'between:1,100000'], 'charts' => ['nullable', 'boolean']]);

        return response()->json($this->runner->run($this->changed($request, $report, $manager), $manager, (int) ($input['page'] ?? 1), $request->boolean('charts', true)));
    }

    /** What the choices on the Create and Edit page give, without saving anything. */
    public function preview(Request $request): JsonResponse
    {
        if (!$this->access->can('create') && !$this->access->can('edit')) return $this->denied();
        $manager = $this->chosenAccount($request) ?? abort(422, 'Choose a management account first.');
        $definition = ReportDefinition::fromInput($this->topic($request), $manager, (array) $request->input('definition', []));

        return response()->json($this->runner->run($definition, $manager) + [
            'summary' => implode(' · ', array_filter([$definition->describeDate(), ...$definition->describeFilters()])),
        ]);
    }

    public function choices(Request $request, ChoiceLists $choices): JsonResponse
    {
        if (!$this->access->can('create') && !$this->access->can('edit')) return $this->denied();
        $manager = $this->chosenAccount($request) ?? abort(422, 'Choose a management account first.');

        return response()->json(['choices' => $choices->forTopic($this->topic($request), $manager)]);
    }

    public function document(Request $request, Report $report, ReportPrinter $printer): JsonResponse
    {
        if (!$this->access->can('tab') || !Gate::any(['super-admin', 'document template.print'])) return $this->denied();
        $manager = $this->access->accountOf($report);
        $input = $request->validate(['template' => ['nullable', 'string', 'max:26'], 'charts' => ['nullable', 'boolean']]);

        return response()->json($printer->document($report, $this->changed($request, $report, $manager), $manager, $input['template'] ?? null, $request->boolean('charts')));
    }

    /* --------------------------------------------------------------- helpers */

    private function definition(Report $report, User $manager): ReportDefinition
    {
        return ReportDefinition::fromSaved($this->topics->find($report->topic), $manager, $report->definition);
    }

    /** The saved report with the date and order chosen on the page. */
    private function changed(Request $request, Report $report, User $manager): ReportDefinition
    {
        return $this->definition($report, $manager)->with(
            $request->has('period') ? $request->only('period', 'from', 'to') : null,
            $request->filled('sort') ? ['field' => $request->input('sort'), 'dir' => $request->input('dir')] : null,
        );
    }

    private function topic(Request $request): Topic
    {
        return $this->topics->allowed()[$request->validate(['topic' => ['required', 'string']])['topic']]
            ?? throw ValidationException::withMessages(['report' => ReportDefinition::NOT_AVAILABLE]);
    }

    private function chosenAccount(Request $request): ?User
    {
        return $this->access->account($request->validate(['management_user_id' => ['nullable', 'ulid']])['management_user_id'] ?? null);
    }

    private function pageData(?User $manager): array
    {
        return [
            'manager' => $manager,
            // Only a super admin's links and requests name the company.
            'accountQuery' => $manager && Gate::allows('super-admin') ? ['management_user_id' => $manager->id] : [],
            'mayCreate' => $this->access->can('create'), 'mayEditReports' => $this->access->can('edit'), 'mayDelete' => $this->access->can('delete'),
        ];
    }

    private function form(User $manager, Report $report, ?ReportDefinition $definition = null)
    {
        $topics = $this->topics->forForm($manager);

        return view('adminSide.reports.form', $this->pageData($manager) + [
            'report' => $report, 'topics' => $topics, 'topicCode' => $report->topic ?? $topics[0]['code'],
            'definition' => $definition?->toArray(), 'hiddenColumns' => $definition?->hiddenColumns ?? 0,
            'periods' => DatePeriod::LABELS, 'mayShare' => $this->access->can('share'),
        ]);
    }

    private function saved(Report $report): JsonResponse
    {
        session()->flash('success', 'Report saved.');

        return response()->json(['url' => route('admin.reports.show', $report)]);
    }

    private function toList(User $manager)
    {
        return redirect()->route('admin.reports.index', $this->pageData($manager)['accountQuery']);
    }

    private function noPermission()
    {
        return redirect()->back()->with('error', 'You have no permission.');
    }

    private function denied(): JsonResponse
    {
        return response()->json(['message' => 'You have no permission.'], 403);
    }
}
