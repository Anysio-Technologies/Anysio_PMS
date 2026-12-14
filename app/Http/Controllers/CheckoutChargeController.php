<?php

namespace App\Http\Controllers;

use App\FeeTypeCategory;
use App\Models\{Invoice, Lease};
use App\Services\{CheckoutChargeService, LeaseManagementResolver};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Deductions (TNB, water, lost key...) added in the Check Out window; each one is a lease invoice. */
class CheckoutChargeController extends Controller
{
    public function __construct(private CheckoutChargeService $charges) {}

    public function store(Request $request, Lease $lease): JsonResponse
    {
        $this->authorizeLease($lease);
        $data = $request->validate([
            // Invoice fee types, the same list as Add Manual Invoice.
            'fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('category', FeeTypeCategory::INVOICE->value)],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['amount.regex' => 'Enter the amount as a number with up to 2 decimals, e.g. 86.40.']);

        $invoice = $this->charges->add($lease, $data, get_effective_user());

        return response()->json([
            'message' => "Invoice {$invoice->invoice_no} added and charged to the tenant.",
            'charges' => $this->charges->list($lease),
        ]);
    }

    public function destroy(Request $request, Lease $lease, Invoice $invoice): JsonResponse
    {
        $this->authorizeLease($lease);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']],
            ['reason.required' => 'Enter a reason for voiding the invoice.'])['reason'];
        $this->charges->remove($lease, $invoice, $reason);

        return response()->json([
            'message' => "Invoice {$invoice->invoice_no} voided.",
            'charges' => $this->charges->list($lease),
        ]);
    }

    /** Adding a deduction creates an invoice, so it needs both permissions and a lease of this account. */
    private function authorizeLease(Lease $lease): void
    {
        $superAdmin = Gate::allows('super-admin');
        if (!$superAdmin && (Gate::denies('leases.add deduction item') || Gate::denies('leases.add manual invoice'))) {
            abort(response()->json(['message' => 'You have no permission to add or remove deductions. You need "Add Deduction Item" and "Add Manual Invoice".'], 403));
        }
        $issuer = get_effective_user();
        // The invoice is issued by the account that manages the lease (its numbering, template and due date rule).
        if (!$issuer || (!$superAdmin && app(LeaseManagementResolver::class)->resolve($lease)?->id !== $issuer->id)) {
            abort(response()->json(['message' => 'This lease was not found in your account.'], 404));
        }
    }
}
