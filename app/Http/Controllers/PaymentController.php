<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payment\UploadPaymentReceiptRequest;
use Illuminate\Http\RedirectResponse;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\PaymentService;

class PaymentController extends Controller
{
    public function __construct(protected PaymentService $paymentService) 
    {}

    public function store(UploadPaymentReceiptRequest $request, Invoice $invoice)
    {
        $this->paymentService->submitReceipt($invoice, Auth::user(), $request->validated());
        return back()->with('success','Payment receipt submitted successfully. Waiting for verification.');
    }

    public function show(Payment $payment)
    {

    }

    public function destroy(Payment $payment)
    {

    }

    /**
     * Smart Scan for Record Payment: reads the tenant's payment proof once, then checks it against the invoice.
     * Accounts without the add-on get locked: true and nothing is read.
     */
    public function readReceipt(Payment $payment, \App\Services\SmartScan\ReceiptReader $reader, \App\Services\SmartScan\ReceiptCheck $check)
    {
        $gate = \Illuminate\Support\Facades\Gate::class;
        if ($gate::denies('super-admin') && $gate::denies('invoice.record payment')) return response()->json(['message' => 'You have no permission.'], 403);
        $invoice = $payment->invoice;
        abort_unless($invoice && $invoice->lease && $payment->receipt_path, 404);
        abort_unless(Invoice::query()->visibleTo(Auth::id(), get_effective_user()?->id, $gate::allows('super-admin'))->whereKey($invoice->id)->exists(), 403);
        $manager = app(\App\Services\LeaseManagementResolver::class)->resolve($invoice->lease);
        if (!\App\Services\SmartScan\SmartScan::enabledFor($manager)) return response()->json(['locked' => true]);
        if (!$reader->enabled()) return response()->json(['message' => 'Smart Scan cannot read receipts right now. Type the details.'], 503);

        if (!$payment->receipt_reading) {
            $path = storage_path('app/private/'.$payment->receipt_path);
            abort_unless(is_file($path), 404);
            $contents = file_get_contents($path);
            $sha = hash('sha256', $contents);
            // The same file read before (for any payment) is not read, or paid for, again.
            $reading = Payment::where('receipt_sha256', $sha)->whereNotNull('receipt_reading')->value('receipt_reading');
            $reading = is_string($reading) ? json_decode($reading, true) : $reading;
            @set_time_limit(120);
            $reading ??= $reader->read($contents, pathinfo($payment->receipt_path, PATHINFO_EXTENSION));
            if ($reading === null) return response()->json(['message' => 'This receipt could not be read. Type the details from it.'], 422);
            $payment->forceFill(['receipt_reading' => $reading, 'receipt_reference' => \App\Services\SmartScan\ReceiptValues::receiptKey($reading), 'receipt_sha256' => $sha])->save();
        }
        $printed = (array) ($payment->receipt_reading['printed'] ?? []);
        return response()->json([
            'locked' => false,
            'printed' => array_intersect_key($printed, array_flip(['amount', 'date', 'status', 'reference', 'payee', 'payer', 'bank'])),
            'fill' => $check->fill($payment),
            'checks' => $check->for($payment),
        ]);
    }

    public function viewReceipt(Payment $payment)
    {
        $invoice = $payment->invoice;
        $ownInvoiceProof = Auth::check() && $invoice && (
            $invoice->lease?->tenant?->user_id === Auth::id()
            || (!$invoice->lease_id && $invoice->user_id === Auth::id())
        );
        if (!$ownInvoiceProof) {
            abort_unless(\Illuminate\Support\Facades\Gate::allows('super-admin')
                || \Illuminate\Support\Facades\Gate::allows('invoice.view payment proof'), 403);
            abort_unless(\App\Models\Invoice::query()->visibleTo(Auth::id(), get_effective_user()?->id,
                \Illuminate\Support\Facades\Gate::allows('super-admin'))->whereKey($payment->invoice_id)->exists(), 403);
        }
        if (\Illuminate\Support\Facades\Gate::allows('owner-admin') || \Illuminate\Support\Facades\Gate::allows('is-staff')) {
            \Illuminate\Support\Facades\Gate::authorize('invoice.view payment proof');
        }

        abort_unless($payment->receipt_path, 404);

        $fullPath = storage_path('app/private/' . $payment->receipt_path);

        // Safeguard: Ensure the file physically exists on disk
        if (!file_exists($fullPath)) {
            abort(404, 'Receipt file not found on server.');
        }

        return response()->file($fullPath);
    }
}
