<?php

namespace App\Console\Commands;

use App\Models\Lease;
use App\Services\{LeaseService, RefundService};
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class LinkLeaseRenewal extends Command
{
    protected $signature = 'leases:link-renewal
        {previous : ID of the checked-out lease}
        {next : ID of the later lease that was entered as new}
        {--reason= : Why they are linked; kept in the audit log (needed with --apply)}
        {--apply : Make the change; without it nothing is saved}';

    protected $description = 'Link a lease entered as new to the checked-out lease it really renews, keeping all invoices and payments';

    public function handle(LeaseService $leases, RefundService $refunds): int
    {
        $previous = Lease::with('tenant.user')->find($this->argument('previous'));
        $next = Lease::with('tenant.user')->find($this->argument('next'));
        if (!$previous || !$next) {
            $this->error('Lease not found: '.$this->argument($previous ? 'next' : 'previous'));
            return self::FAILURE;
        }

        $money = fn (int $cents) => 'RM '.number_format($cents / 100, 2);
        $row = fn (string $label, Lease $lease) => [$label, $lease->tenant?->user?->name ?? '-', $lease->leasable_name ?? '-',
            $lease->start_date?->format('d/m/Y').' - '.$lease->end_date?->format('d/m/Y'), $lease->status,
            $lease->invoices()->where('status', '!=', 'void')->count().' / '.$money((int) $lease->invoices()->where('status', '!=', 'void')->sum('amount_paid'))];
        $this->table(['Lease', 'Tenant', 'Place', 'Dates', 'Status', 'Invoices / paid'], [$row('Earlier', $previous), $row('Later', $next)]);

        try {
            $leases->assertCanLinkRenewal($previous, $next);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $earlier = $refunds->getDepositCollectedCents($previous);
        $later = $refunds->getDepositCollectedCents($next);
        // Ask the refund code itself what it would count once the leases are linked.
        $linked = (clone $next)->forceFill(['parent_lease_id' => $previous->id]);
        $after = $refunds->getDepositCollectedCents($linked);
        $refund = $previous->openRefunds()->latest('created_at')->first();
        $this->line('Earlier lease: '.$previous->status.' -> '.$leases->statusBeforeCheckout($previous).', no longer the current term.');
        $this->line('Draft refund: '.($refund ? $refund->refund_number.' is cancelled.' : 'none.'));
        $this->line('Later lease: becomes the renewal of the earlier one. No invoice or payment is changed or created.');
        foreach ($leases->keptCheckoutCharges($previous) as $charge) {
            $this->line("Check-out charge kept: {$charge['invoice_no']} {$charge['description']} RM {$charge['total']} ({$charge['status']})");
        }
        $this->line('Deposit paid on earlier terms: '.$money($earlier));
        $this->line('Deposit paid on later lease:   '.$money($later));
        $this->line('Deposit PMS will refund from after linking: '.$money($after));
        if ($earlier > 0 && $later > 0) {
            $this->warn('Both have a paid deposit. If the later one was only carried over, it would be counted twice at check-out.');
        }

        if (!$this->option('apply')) {
            $this->info('Preview only: nothing was saved. Add --apply and --reason="..." to link them.');
            return self::SUCCESS;
        }
        if (blank($this->option('reason'))) {
            $this->error('Add --reason="..." to link them.');
            return self::FAILURE;
        }

        try {
            $leases->linkRenewal($previous, $next, (string) $this->option('reason'));
        } catch (ValidationException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info('Linked.');

        return self::SUCCESS;
    }
}
