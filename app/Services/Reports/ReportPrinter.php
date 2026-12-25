<?php

namespace App\Services\Reports;

use App\Models\{DocumentTemplate, Report, User};
use App\Services\{DocumentTemplateService, InvoiceService};
use Illuminate\Support\Facades\Auth;

/** Everything the browser needs to fill in and print one report with the chosen template. */
class ReportPrinter
{
    /** The layout that comes with Anysio, for an account without an active report template. */
    public const STANDARD_TEMPLATE = 'standard';

    /** With more columns than this the paper is turned on its side. */
    private const PORTRAIT_COLUMNS = 7;

    public function __construct(
        private readonly ReportRunner $runner,
        private readonly DocumentTemplateService $templates,
        private readonly InvoiceService $invoices,
    ) {}

    public function document(Report $report, ReportDefinition $definition, User $manager, ?string $templateId, bool $charts): array
    {
        $templates = $this->templates->printable(DocumentTemplate::CATEGORY_REPORT, $manager);
        $chosen = $templateId === null ? $templates->first() : $templates->firstWhere('id', $templateId);
        $isStandard = $templates->isEmpty() && in_array($templateId, [null, self::STANDARD_TEMPLATE], true);
        abort_unless($chosen || $isStandard, 404, 'This template is no longer active. Choose another one.');

        $result = $this->runner->runForPrint($definition, $manager, $charts);
        $filters = array_filter([$definition->describeDate(), ...$definition->describeFilters()]);

        return [
            'templates' => $isStandard ? [['value' => self::STANDARD_TEMPLATE, 'label' => 'Standard Report']]
                : $templates->map(fn ($template) => ['value' => $template->id, 'label' => $template->title])->all(),
            'template' => $chosen?->id ?? self::STANDARD_TEMPLATE,
            'html' => $chosen?->html_template ?? file_get_contents(resource_path('document-templates/defaults/report.html')),
            'landscape' => count($result['columns']) > self::PORTRAIT_COLUMNS,
            'variables' => [
                'report_name' => $report->name,
                'report_filters' => $filters ? implode('. ', $filters) : 'All records',
                'report_count' => $result['count_label'],
                'printed_by' => Auth::user()->name,
                'print_date' => now()->format('d/m/Y'),
            ] + $this->invoices->letterheadFor($manager),
            'result' => $result,
        ];
    }
}
