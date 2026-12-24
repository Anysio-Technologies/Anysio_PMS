<?php

namespace App\Http\Controllers;

use App\Http\Requests\Invoice\{StoreInvoiceRequest, RecordPaymentRequest, VoidInvoiceRequest};
use App\Models\{Invoice, Lease, Payment, Owners, Tenants, Transaction, Room, Unit, Property};
use App\Services\{InvoiceFormatService, InvoiceService, InvoiceStatementService, WalletService};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly WalletService $walletService
    ) {}

    public function index(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('invoice.tab')) {
            return view('errors.403');
        }

        $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $invoices = app(\App\Services\InvoiceTableService::class)->indexPaginator(
            Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'), max(1, $request->integer('page', 1)), $request->input('search'));
        return view('adminSide.leases.invoices.index', compact('invoices'));
    }

    public function indexRows(Request $request)
    {
        abort_unless(Gate::allows('super-admin') || Gate::allows('invoice.tab'), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:255']]);
        return response()->json(app(\App\Services\InvoiceTableService::class)->allPage(
            Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'), $request->integer('page', 1), $request->input('search')));
    }

    /** The statement window: every invoice the viewer can see, or one lease, filtered by place, payer and dates. */
    public function statement(Request $request, InvoiceStatementService $statements, ?Lease $lease = null)
    {
        [$invoices, $place, $from, $to] = $this->statementFor($request, $statements, $lease);
        $statement = $statements->build($invoices, $from, $to, $request->integer('statement_page', 1));
        $statement['page']->withPath($request->url())->appends($request->only(['statement_from', 'statement_to', 'statement_place', 'statement_payer']));

        return response()->json([
            'html' => view('components.invoice-statement', [
                'statement' => $statement,
                'account' => $place || $lease ? $statements->account($invoices, $place, $lease, $request->input('statement_payer')) : null,
            ])->render(),
            'from' => $from?->toDateString() ?? '',
            'to' => $to->toDateString(),
        ] + ($request->boolean('statement_places') && !$lease
            ? ['places' => $statements->placeOptions(Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'))] : []));
    }

    /** The same statement as a document, with the statement templates the viewer can print it with. */
    public function statementDocument(Request $request, InvoiceStatementService $statements, ?Lease $lease = null)
    {
        abort_unless(Gate::allows('super-admin') || Gate::allows('document template.print'), 403, 'You have no permission.');
        [$invoices, $place, $from, $to] = $this->statementFor($request, $statements, $lease);
        $request->validate(['template' => ['nullable', 'string', 'max:40']]);
        abort_unless($place || $lease, 422, 'Choose a property, unit or room first.');

        return response()->json($statements->document(
            $statements->build($invoices, $from, $to), $statements->account($invoices, $place, $lease, $request->input('statement_payer')), $request->input('template')));
    }

    /** Permission, account and filter checks of the statement. A lease shows all its history, the rest starts this year. */
    private function statementFor(Request $request, InvoiceStatementService $statements, ?Lease $lease): array
    {
        abort_unless(Gate::allows('super-admin') || Gate::allows($lease ? 'leases.show' : 'invoice.tab'), 403, 'You have no permission.');
        $viewer = [Auth::id(), get_effective_user()?->id, Gate::allows('super-admin')];
        if ($lease) {
            abort_unless(Invoice::statementLeases(...$viewer)->whereKey($lease->id)->exists(), 403, 'You have no permission.');
        }
        $filters = $request->validate(InvoiceStatementService::filterRules(), InvoiceStatementService::filterMessages());
        $place = null;
        if (!$lease && filled($filters['statement_place'] ?? null)) {
            $place = $statements->findPlace($filters['statement_place'], ...$viewer);
            abort_unless($place, 404, 'This place has no invoices you can see.');
        }
        $to = filled($filters['statement_to'] ?? null) ? Carbon::parse($filters['statement_to']) : today();
        $from = match (true) {
            filled($filters['statement_from'] ?? null) => Carbon::parse($filters['statement_from']),
            // An emptied From date means from the beginning; not sending one means the usual period.
            $lease !== null || $request->has('statement_from') => null,
            default => today()->startOfYear(),
        };
        $invoices = $statements->scope($viewer[0], $viewer[1], $viewer[2], $lease, $place)
            ->when($filters['statement_payer'] ?? null, fn ($query, $payer) => $query->where('context', $payer));

        return [$invoices, $place, $from, $to];
    }

    public function show(Lease $lease, Invoice $invoice)
    {
        if (Gate::allows('owner-admin') || Gate::allows('is-staff')) {
            Gate::authorize('invoice.view invoice');
        }

        //Gate::authorize('owner-admin', $lease);
        $invoice->load(['items.feeType', 'transactions.approver', 'lease.tenant.user']);
        return view('invoices.show', compact('lease', 'invoice'));
    }

    public function recordPayment(RecordPaymentRequest $request, Invoice $invoice)
    {
        if (Gate::denies('super-admin') && Gate::denies('invoice.record payment')) {
            if ($request->expectsJson()) {
                session()->flash('error', 'You have no permission.');
                return response()->json(['success' => false, 'message' => session('error'),
                    'session_status' => ['type' => 'error', 'message' => session('error')]], 403);
            }
            return redirect()->back()->with('error', 'You have no permission.');
        }
        $this->assertInvoiceVisible($invoice);

        //Gate::authorize('owner-admin', $invoice->lease);
        try {
            $walletSummary = $this->invoiceService->recordPayment($invoice, $request->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->actionError($request, $e);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            if (!$request->expectsJson()) throw $e;
            return $this->actionError($request, \Illuminate\Validation\ValidationException::withMessages([
                'invoice' => session('error') ?? 'Payment could not be recorded. Please review the invoice.',
            ]));
        }
        if ($request->expectsJson()) {
            session()->forget('error');
            session()->flash('success', 'Payment recorded successfully.');
            if ($request->boolean('preserve_payment_summary') && $walletSummary) {
                session()->flash('wallet_auto_payment_summary', $walletSummary);
            }
            return response()->json(['success' => true, 'message' => 'Payment recorded successfully.',
                'session_status' => ['type' => 'success', 'message' => session('success')],
                'lease_id' => $invoice->lease_id,
                'wallet_balance' => $invoice->payerUserId()
                    ? number_format((int) $this->walletService->getBalance($invoice->payerUserId()) / 100, 2) : '0.00',
                'wallet_auto_payment_summary' => $walletSummary,
                'wallet_summary_html' => $walletSummary
                    ? view('components.modals.wallet-payment-summary-content', ['summary' => $walletSummary])->render() : null]);
        }

        return back()->with('success', 'Payment recorded successfully.')->with('wallet_auto_payment_summary', $walletSummary);
    }

    private function assertInvoiceVisible(Invoice $invoice): void
    {
        abort_unless(Invoice::query()->visibleTo(Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'))
            ->whereKey($invoice->id)->exists(), 403);
    }

    public function leaseRows(Request $request, Lease $lease)
    {
        abort_unless(Gate::allows('super-admin') || Gate::allows('leases.show'), 403);
        abort_unless(Invoice::statementLeases(Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'))->whereKey($lease->id)->exists(), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        return response()->json(app(\App\Services\LeaseInvoiceViewService::class)->page($lease, $request->integer('page', 1)));
    }

    public function placeRows(Request $request, string $type, string $id)
    {
        // Same page permission as the property, unit or room show page, plus the invoice list.
        $permission = ['property' => 'property.show unit', 'unit' => 'unit.show room', 'room' => 'room.show'][$type] ?? null;
        abort_unless($permission, 404);
        abort_unless(Gate::allows('super-admin') || (Gate::allows('invoice.tab') && Gate::allows($permission)), 403);
        $place = (\App\Services\OwnerBillingService::TARGETS[$type])::query()->findOrFail($id);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json(app(\App\Services\InvoiceTableService::class)->placePage(
            $place, Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'), $request->integer('page', 1)));
    }

    /** Invoices billed to an owner (owner charges and owner-paid water), for the owner show page. */
    public function ownerRows(Request $request, Owners $owner)
    {
        // Same access as the owner show page, plus the invoice list.
        abort_unless(Gate::allows('super-admin') || (Gate::allows('invoice.tab') && Gate::allows('owner.show')
            && $owner->agent_id !== null && $owner->agent_id === get_effective_user()?->id), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json(app(\App\Services\InvoiceTableService::class)->ownerPage(
            $owner->user_id, Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'), $request->integer('page', 1)));
    }

    /** Invoices of all leases of a tenant, for the tenant show page. */
    public function tenantRows(Request $request, Tenants $tenant)
    {
        // Same access as the tenant show page, plus the invoice list.
        $manager = get_effective_user();
        $allowed = Gate::allows('super-admin') || (Gate::allows('invoice.tab') && Gate::allows('tenant.show')
            && $manager !== null && Tenants::forManagement($manager)->whereKey($tenant->getKey())->exists());
        if (!$allowed) {
            return response()->json(['message' => 'You have no permission to view this tenant\'s invoices.'], 403);
        }
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json(app(\App\Services\InvoiceTableService::class)->tenantPage(
            $tenant->getKey(), Auth::id(), $manager?->id, Gate::allows('super-admin'), $request->integer('page', 1)));
    }

    /** The invoice as a document, with the formats to choose from for staff who can change it. */
    public function documentData(Invoice $invoice)
    {
        abort_unless(Gate::allows('super-admin') || Gate::allows('invoice.view invoice'), 403);
        $this->assertInvoiceVisible($invoice);
        $invoice->loadMissing('documentTemplate', 'items.feeType');
        abort_unless($invoice->documentTemplate, 404);
        $formats = $this->canChangeFormat() ? app(InvoiceFormatService::class)->options($invoice) : [];
        return response()->json(['type' => 'invoice', 'title' => 'Invoice: '.$invoice->invoice_no,
            'content' => $invoice->documentTemplate->html_template,
            'variables' => $this->invoiceService->getInvoiceVariables($invoice),
            'items' => $this->invoiceService->documentItems($invoice),
            'format' => $formats ? ['options' => $formats, 'current' => $invoice->document_template_id,
                'url' => route('admin.invoices.format', $invoice)] : null]);
    }

    /** Print the invoice with another template. Amounts, items and dates stay as they are. */
    public function changeFormat(Request $request, InvoiceFormatService $formats, Invoice $invoice)
    {
        if (!$this->canChangeFormat()) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }
        $this->assertInvoiceVisible($invoice);
        $template = $formats->change($invoice, $request->validate(['format' => ['required', 'string', 'max:40']])['format']);

        return response()->json(['message' => "Invoice {$invoice->invoice_no} now uses the format {$template->title}."]);
    }

    private function canChangeFormat(): bool
    {
        return Gate::allows('super-admin')
            || (Gate::allows('invoice.view invoice') && Gate::allows('document template.set active document'));
    }

    public function receiptData(Invoice $invoice, Transaction $transaction)
    {
        abort_unless(Gate::allows('super-admin') || Gate::allows('invoice.view receipt'), 403);
        $this->assertInvoiceVisible($invoice);
        abort_unless($transaction->invoice_id === $invoice->id, 404);
        $transaction->loadMissing('documentTemplate', 'approver');
        abort_unless($transaction->documentTemplate, 404);
        $invoice->loadMissing('items.feeType');
        return response()->json(['type' => 'receipt', 'title' => 'Receipt: '.$transaction->receipt_no,
            'content' => $transaction->documentTemplate->html_template,
            'variables' => $this->invoiceService->getInvoiceVariables($invoice),
            'items' => $this->invoiceService->documentItems($invoice),
            'extra' => ['receiptNo' => $transaction->receipt_no,
                'paymentDate' => $transaction->payment_date ? \Carbon\Carbon::parse($transaction->payment_date)->format('d/m/Y') : $transaction->created_at?->format('d/m/Y'),
                'paidAmount' => number_format($transaction->amount_paid / 100, 2),
                'invoiceTotal' => number_format($invoice->total_amount / 100, 2),
                'receiptVariables' => ['payment_method' => $transaction->payment_method,
                    'reference_no' => $transaction->transaction_ref ?? '—',
                    'issued_by_name' => $transaction->approver?->name ?? 'N/A',
                    'issued_by_email' => $transaction->approver?->email ?? 'N/A',
                    'issued_by_phone' => $transaction->approver?->phone ?? $transaction->approver?->phone_number ?? 'N/A']]]);
    }

    /** Tells the Void Invoice box how much was recorded as received, so staff can correct a wrong payment. */
    public function recordedPayment(Invoice $invoice)
    {
        if (Gate::denies('super-admin') && Gate::denies('invoice.void')) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }
        $this->assertInvoiceVisible($invoice);

        return response()->json(['recorded_cents' => $this->invoiceService->recordedReceivedCents($invoice)]);
    }

    public function void(VoidInvoiceRequest $request, Invoice $invoice)
    {
        if (Gate::denies('super-admin') && Gate::denies('invoice.void')) {
            $request->rememberModal($invoice);
            return redirect()->back()->withInput()->with('error', 'You have no permission.');
        }

        $this->assertInvoiceVisible($invoice);

        if ($invoice->settlement_refund_id && Gate::denies('super-admin') && Gate::denies('leases.create refund adjustment')) {
            $request->rememberModal($invoice);
            return back()->withInput()->with('error', 'You have no permission to change a post-refund adjustment.');
        }
        try {
            $this->invoiceService->voidInvoice($invoice, $request->validated('reason'), $request->receivedCents());
        } catch (\Illuminate\Validation\ValidationException $e) {
            $request->rememberModal($invoice);
            return $this->actionError($request, $e);
        }
        return back()->with('success', 'Invoice voided.');
    }

    public function regenerateChargeInvoice(Request $request, Lease $lease, string $chargeId)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.add manual invoice')) {
            return back()->with('error', 'You have no permission.');
        }
        $issuer = get_effective_user();
        if (!$issuer || !Invoice::statementLeases(Auth::id(), $issuer->id, Gate::allows('super-admin'))->whereKey($lease->id)->exists()) {
            return back()->with('error', 'You have no permission.');
        }
        try {
            $invoice = $this->invoiceService->regenerateChargeInvoice($lease, $chargeId, $issuer);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->actionError($request, $e);
        }

        return back()->with('success', "Invoice {$invoice->invoice_no} generated from the original lease charge."
            . ($invoice->amount_paid > 0 ? ' Wallet payment was applied automatically.' : ' Record payment using the tenant wallet when ready.'));
    }

    public function storeManualInvoice(StoreInvoiceRequest $request, Lease $lease)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.add manual invoice')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        //Gate::authorize('owner-admin', $lease);
        if ($request->boolean('post_refund_adjustment') && Gate::denies('super-admin') && Gate::denies('leases.create refund adjustment')) {
            session()->flash('error', 'You have no permission to create a post-refund adjustment.');
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => session('error')], 403)
                : back()->with('error', session('error'));
        }
        try {
            $invoice = $this->invoiceService->createManualInvoice($lease, $request->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->actionError($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Invoice {$invoice->invoice_no} created.",
                'wallet_auto_payment_summary' => request()->attributes->get('generated_wallet_summary'),
                'invoice' => [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'document_template_id' => $invoice->document_template_id ?? '—',
                    'template_title' => $invoice->documentTemplate?->title ?? 'Manual Invoice',
                    'template_html' => $invoice->documentTemplate?->html_template ?? '',
                    'period' => \Carbon\Carbon::parse($invoice->period)->format('m/Y'),
                    'due_date' => $invoice->due_date ? $invoice->due_date->format('d M Y') : '—',
                    'total_amount' => number_format($invoice->total_amount / 100, 2),
                    'amount_paid' => number_format($invoice->amount_paid / 100, 2),
                    'amount_balance' => number_format($invoice->amount_balance / 100, 2),
                    'status' => strtolower($invoice->status ?? 'unpaid'),
                    'remarks' => $invoice->remarks ?? '—',
                    'items' => $invoice->items->map(function ($item) {
                        return [
                            'name' => $item->feeType?->name ?? 'Item',
                            'description' => $item->description,
                            'amount' => number_format($item->amount / 100, 2),
                        ];
                    })
                ]
            ]);
        }

        return back()->with('success', "Invoice {$invoice->invoice_no} created.");
    }

    private function actionError(Request $request, \Illuminate\Validation\ValidationException $exception)
    {
        $message = implode(' ', \Illuminate\Support\Arr::flatten($exception->errors()));
        session()->forget(['success', 'status']);
        session()->flash('error', $message);
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message, 'errors' => $exception->errors(),
                'session_status' => ['type' => 'error', 'message' => session('error')]], 422);
        }
        return back()->withErrors($exception->errors())->withInput()->with('error', $message);
    }

    public function generateAutoInvoice(Request $request, Lease $lease)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.auto generate invoice')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        if (in_array(strtolower((string) $lease->status), ['check out', 'refunded'], true) || $lease->checked_out_at) {
            $message = 'Recurring invoices stop after checkout. Add final charges manually while the refund is Draft.';
            session()->flash('error', $message);
            return $request->expectsJson() ? response()->json(['success' => false, 'message' => $message], 422) : back()->with('error', $message);
        }


        if (!app(\App\Services\SettingService::class)->allowsManualRecurringInvoice(get_effective_user())) {
            $message = 'Manual recurring invoice generation is disabled in Auto mode.';
            session()->flash('error', $message);
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        try {
            $generatedCount = $this->invoiceService->generateRecurringInvoices($lease, throughEnd: true);

            $message = $generatedCount > 0 
                ? "Generated {$generatedCount} recurring invoice(s) for this lease."
                : "No missing recurring invoices found for the remaining lease term.";

            // Flash message to session
            session()->flash('success', $message);

            return response()->json([
                'success' => true,
                'message' => $message,
                'wallet_auto_payment_summary' => request()->attributes->get('generated_wallet_summary'),
            ]);
        } catch (\Exception $e) {
            $errorMessage = 'Failed to generate invoice: ' . $e->getMessage();
            
            // Flash error message to session
            session()->flash('error', $errorMessage);

            return response()->json([
                'success' => false,
                'message' => $errorMessage
            ], 500);
        }
    }
}
