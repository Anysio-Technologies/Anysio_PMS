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

    public const NO_LEASE_ACCESS = 'This user may not see leases. Say they do not have permission to view leases and should ask '
        .'their manager. Do not say that there are none.';

    /** False for users who may open a lease but not its invoices: an empty invoice list then proves nothing. */
    public function maySeeInvoices(): bool
    {
        return Gate::allows('super-admin') || Gate::allows('is-tenant')
            || (Gate::denies('is-owner') && Gate::allows('invoice.tab'));
    }

    private const OWNER = 'The chat does not look up records for owners. In their own menu, My Properties shows their places, which are '
        .'vacant and who rents them, and My Invoices shows their invoices. Tell them to look there. Do not mention a permission or a manager.';

    /** What to say instead of a list to a user who may not see it. */
    public static function refusal(string $forStaff): string
    {
        return Gate::allows('is-owner') && Gate::denies('super-admin') ? self::OWNER : $forStaff;
    }

    /** False for users who may not open leases: an empty list then proves nothing. */
    public function maySeeLeases(): bool
    {
        return Gate::allows('super-admin') || Gate::allows('is-tenant')
            || (Gate::denies('is-owner') && Gate::allows('leases.show'));
    }

    public function leases(): Builder
    {
        $user = Auth::user();
        if (!$user) return Lease::query()->whereRaw('1 = 0');
        if (Gate::allows('super-admin')) return Lease::query();
        if (Gate::allows('is-tenant')) {
            return Lease::query()->whereHas('tenant', fn ($tenant) => $tenant->where('user_id', $user->getKey()));
        }
        if (!$this->maySeeLeases()) return Lease::query()->whereRaw('1 = 0');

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

    public static function leaseUrl(string $id): string
    {
        return route(Gate::allows('is-tenant') && Gate::denies('super-admin') ? 'tenants.leases.show' : 'admin.leases.show', $id, absolute: false);
    }

    /** Whole days since the due date; 0 when it has not passed. */
    public static function daysLate(Invoice $invoice): int
    {
        return $invoice->due_date ? max(0, (int) $invoice->due_date->diffInDays(today(), false)) : 0;
    }

    /** One unpaid invoice as a card in the chat; staff get it alone in the invoice list, tenants their own list. */
    public static function invoiceCard(array $invoice, ?string $tenant, ?string $place): array
    {
        $isTenant = Gate::allows('is-tenant') && Gate::denies('super-admin');

        return [
            'title' => $tenant ?: $invoice['invoice_no'],
            'subtitle' => implode(', ', array_filter([$place, $invoice['invoice_no'], ucfirst(str_replace('_', ' ', (string) $invoice['type']))])),
            'value' => $invoice['balance'],
            'note' => $invoice['days_late'] > 0 ? $invoice['days_late'].' '.str('day')->plural($invoice['days_late']).' late'
                : ($invoice['due_date'] ? 'Due '.\Carbon\CarbonImmutable::parse($invoice['due_date'])->format('j M Y') : null),
            'alert' => $invoice['days_late'] > 0,
            'url' => $isTenant ? route('tenants.invoices.index', absolute: false) : route('admin.invoices.index', ['search' => $invoice['invoice_no']], absolute: false),
            'button' => $isTenant ? 'Open my invoices' : 'Open invoice',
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
