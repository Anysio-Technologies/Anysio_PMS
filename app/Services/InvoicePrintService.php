<?php

namespace App\Services;

use App\Models\{Invoice, Property, Room, Unit};
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/** Lists the invoices of a period and hands out their documents, for the Print All Invoices download. */
class InvoicePrintService
{
    /** Invoices one download may hold. The browser makes the PDF files, so a very large list would run it out of memory. */
    public const MAX_INVOICES = 1000;

    /** Documents sent in one request. */
    public const BATCH_SIZE = 20;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly OwnerBillingService $ownerBilling,
    ) {}

    /** Invoices dated in the period, oldest first. $visible is already limited to what the viewer may see. */
    public function list(Builder $visible, CarbonInterface $from, CarbonInterface $to): array
    {
        $period = $visible->where('status', '!=', Invoice::STATUS_VOID)
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
        $total = (clone $period)->count();
        $printable = $period->whereHas('documentTemplate');
        $printableTotal = (clone $printable)->count();

        $rows = $printable->with(['user:id,name', 'lease.tenant.user:id,name', 'lease.leasable',
            'billable' => fn ($morph) => $morph->morphWith([Room::class => ['unit']])])
            ->oldest()->orderBy('id')->limit(self::MAX_INVOICES)->get();

        return [
            'invoices' => $rows->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'date' => $invoice->created_at->format('d/m/Y'),
                'billed_to' => $this->billedTo($invoice),
                'place' => $this->place($invoice),
                'total_amount' => Money::amount($invoice->total_amount),
                'status' => strtolower($invoice->status),
                'document_url' => route('admin.invoices.document-data', $invoice),
            ])->all(),
            'total' => $printableTotal,
            'without_format' => $total - $printableTotal,
        ];
    }

    /**
     * The documents of the chosen invoices. Invoices that share a format share one copy of it, because a
     * template can be large. Invoices the viewer may not see, or that were voided meanwhile, are left out.
     */
    public function documents(Builder $visible, array $ids): array
    {
        $invoices = $visible->whereIn('id', $ids)->where('status', '!=', Invoice::STATUS_VOID)
            ->with(['documentTemplate', 'user', 'billable', 'items.feeType', 'lease.tenant.user',
                'lease.leasable' => fn ($morph) => $morph->morphWith([
                    Room::class => ['unit.owner', 'unit.property', 'owner'], Unit::class => ['owner', 'property'], Property::class => ['owner'],
                ])])
            ->get()->filter(fn (Invoice $invoice) => $invoice->documentTemplate !== null);

        return [
            'templates' => $invoices->pluck('documentTemplate')->unique('id')
                ->mapWithKeys(fn ($template) => [$template->id => $template->html_template]),
            'documents' => $invoices->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'template' => $invoice->document_template_id,
                'variables' => $this->invoices->getInvoiceVariables($invoice),
                'items' => $this->invoices->documentItems($invoice),
            ])->values(),
        ];
    }

    private function billedTo(Invoice $invoice): string
    {
        return $invoice->lease?->tenant?->user?->name ?? $invoice->billed_to['name'] ?? $invoice->user?->name ?? 'N/A';
    }

    private function place(Invoice $invoice): string
    {
        return match (true) {
            (bool) $invoice->lease => $invoice->lease->leasable_name ?? '—',
            $invoice->isOwnerInvoice() => $invoice->billed_to['place']
                ?? ($invoice->billable ? $this->ownerBilling->placeLabel($invoice->billable) : '—'),
            default => 'Subscription',
        };
    }
}
