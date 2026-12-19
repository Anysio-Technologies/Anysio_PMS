<?php

namespace App\Chatbot\Tools;

use App\Models\Invoice;
use App\Models\Lease;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Which leases and invoices the signed-in user may look up through the chatbot.
 * Same rules as the pages: staff see their account's leases (Invoice::statementLeases) when they
 * may open leases / invoices; tenants see only their own leases. Owners: not in this first version.
 */
class ChatbotRecords
{
    public const DENIED = 'Not found, or this user may not see it. Do not guess its details.';

    public const NO_INVOICE_ACCESS = 'This user may not see invoices, so what is owed is unknown to them. Say they do not have '
        .'permission to view invoices and should ask their manager. Do not say that nothing is owed.';

    /** False for users who may open a lease but not its invoices: an empty invoice list then proves nothing. */
    public function maySeeInvoices(): bool
    {
        return Gate::allows('super-admin') || Gate::allows('is-tenant')
            || (Gate::denies('is-owner') && Gate::allows('invoice.tab'));
    }

    public function leases(): Builder
    {
        $user = Auth::user();
        if (!$user) return Lease::query()->whereRaw('1 = 0');
        if (Gate::allows('super-admin')) return Lease::query();
        if (Gate::allows('is-tenant')) {
            return Lease::query()->whereHas('tenant', fn ($tenant) => $tenant->where('user_id', $user->getKey()));
        }
        if (Gate::allows('is-owner') || Gate::denies('leases.show')) return Lease::query()->whereRaw('1 = 0');

        return Invoice::statementLeases(Auth::id(), get_effective_user()?->id, false);
    }

    public function invoices(): Builder
    {
        $user = Auth::user();
        if (!$user) return Invoice::query()->whereRaw('1 = 0');
        if (Gate::allows('super-admin')) return Invoice::query();
        if (Gate::allows('is-tenant')) {
            return Invoice::query()->whereIn('lease_id', $this->leases()->select('leases.id'));
        }
        if (!$this->maySeeInvoices()) return Invoice::query()->whereRaw('1 = 0');

        return Invoice::query()->visibleTo(Auth::id(), get_effective_user()?->id, false);
    }

    /** The lease named in the input, else the one on the user's page; null when not visible. */
    public function lease(array $input, array $context): ?Lease
    {
        $id = trim((string) ($input['lease_id'] ?? $context['lease_id'] ?? ''));

        return $id === '' ? null : $this->leases()->whereKey($id)->first();
    }

    public function invoice(array $input, array $context): ?Invoice
    {
        $no = trim((string) ($input['invoice_no'] ?? $context['invoice_no'] ?? ''));
        $id = trim((string) ($context['invoice_id'] ?? ''));
        if ($no !== '') return $this->invoices()->where('invoice_no', $no)->latest('created_at')->first();

        return $id === '' ? null : $this->invoices()->whereKey($id)->first();
    }

    public static function money(int|float|null $cents): string
    {
        return 'RM '.number_format(((int) $cents) / 100, 2);
    }

    public static function leaseSummary(Lease $lease): array
    {
        $lease->loadMissing(['tenant.user', 'leasable']);

        return [
            'lease_id' => (string) $lease->id,
            'tenant' => $lease->tenant?->user?->name,
            'place' => $lease->leasable_name,
            'status' => $lease->status,
            'is_current_term' => (bool) $lease->is_current,
            'start_date' => $lease->start_date?->format('Y-m-d'),
            'end_date' => $lease->end_date?->format('Y-m-d'),
        ];
    }

    /** The lease and the terms it renewed (parent_lease_id chain), newest first. */
    public static function withEarlierTerms(Lease $lease): array
    {
        $terms = [];
        $current = $lease;
        while ($current && !isset($terms[(string) $current->id])) {
            $terms[(string) $current->id] = $current;
            $current = $current->parent_lease_id ? Lease::find($current->parent_lease_id) : null;
        }

        return array_values($terms);
    }
}
