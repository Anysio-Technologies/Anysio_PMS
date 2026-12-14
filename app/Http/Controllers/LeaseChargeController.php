<?php

namespace App\Http\Controllers;

use App\Http\Requests\Lease\ModifyLeaseChargesRequest;
use App\Models\{Invoice, Lease};
use App\FeeTypeCategory;
use App\Services\{LeaseChargeService, LeaseService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;

/** Lease page > Modify Lease (current term). */
class LeaseChargeController extends Controller
{
    /** The Modify Lease window's data, so any page (such as the Leases list) can open it. */
    public function edit(Request $request, Lease $lease, LeaseChargeService $service, LeaseService $leaseService)
    {
        if (!$this->canModify($lease)) {
            return response()->json(['success' => false, 'message' => 'You have no permission.'], 403);
        }

        $options = fn ($fees) => $fees->map(fn ($fee) => ['value' => (string) $fee->id, 'label' => $fee->name])->values()->all();
        $feeTypes = $leaseService->leaseFeeTypes(get_effective_user());

        return response()->json(['success' => true, 'editor' => $service->editorData($lease) + [
            'deposit_options' => $options($feeTypes->where('category', FeeTypeCategory::DEPOSIT->value)),
            'charge_options' => $options($feeTypes->whereIn('category', [
                FeeTypeCategory::RENT->value, FeeTypeCategory::MANAGEMENT->value, FeeTypeCategory::SERVICE->value,
            ])),
        ]]);
    }

    public function update(ModifyLeaseChargesRequest $request, Lease $lease, LeaseChargeService $service)
    {
        $issuer = get_effective_user();
        if (!$this->canModify($lease)) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'You have no permission.'], 403)
                : redirect()->back()->with('error', 'You have no permission.');
        }

        try {
            $service->modify($lease, $issuer, $request->safe()->only(['start_date', 'end_date', 'document_id']), $request->validated('charges') ?? [], $request->validated('new_charges') ?? [], $request->validated('reason'));
        } catch (ValidationException $exception) {
            if (!$request->expectsJson()) throw $exception;
            return response()->json(['success' => false, 'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors()], 422);
        }

        session()->flash('success', 'Lease updated.');

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Lease updated.'])
            : redirect()->back();
    }

    /** Modify Lease permission, and the lease belongs to the signed-in account (staff use their boss's). */
    private function canModify(Lease $lease): bool
    {
        $issuer = get_effective_user();

        return (Gate::allows('super-admin') || Gate::allows('leases.modify lease'))
            && $issuer
            && Invoice::statementLeases(Auth::id(), $issuer->id, Gate::allows('super-admin'))->whereKey($lease->id)->exists();
    }
}
