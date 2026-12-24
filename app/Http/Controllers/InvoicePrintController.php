<?php

namespace App\Http\Controllers;

use App\Http\Requests\Invoice\{InvoicePrintDocumentsRequest, InvoicePrintListRequest};
use App\Models\Invoice;
use App\Services\InvoicePrintService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/** Print All Invoices: choose invoices by date and download them as PDF files in one zip. */
class InvoicePrintController extends Controller
{
    public function __construct(private readonly InvoicePrintService $printing) {}

    public function list(InvoicePrintListRequest $request): JsonResponse
    {
        $this->authorizePrint();

        return response()->json($this->printing->list($this->visibleInvoices(),
            Carbon::parse($request->validated('print_from')), Carbon::parse($request->validated('print_to'))));
    }

    public function documents(InvoicePrintDocumentsRequest $request): JsonResponse
    {
        $this->authorizePrint();

        return response()->json($this->printing->documents($this->visibleInvoices(), $request->validated('ids')));
    }

    /** The same two switches as opening one invoice and clicking Print. */
    private function authorizePrint(): void
    {
        abort_unless(Gate::allows('super-admin')
            || (Gate::allows('invoice.view invoice') && Gate::allows('document template.print')), 403, 'You have no permission.');
    }

    private function visibleInvoices(): Builder
    {
        return Invoice::query()->visibleTo(Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'));
    }
}
