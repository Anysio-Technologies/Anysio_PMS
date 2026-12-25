<?php

namespace App\Services\Reports\Topics;

use App\Models\{Invoice, User};
use App\Services\Reports\{Field, Sql};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class InvoicesTopic extends Topic
{
    /** Label => stored kinds. Also used for the invoice behind a payment. */
    public const TYPES = [
        'Rent' => ['rent'], 'Deposit' => ['deposit'], 'Deposit top-up' => ['deposit_topup'], 'One-time charge' => ['one_time'],
        'Water' => ['water'], 'Utility' => ['utility'], 'Owner charge' => ['owner_charge'], 'Maintenance' => ['maintenance'],
        'Manual' => ['manual'], 'Renewal' => ['renewal'], 'Late penalty' => ['penalty'], 'Processing fee' => ['processing_fee'],
        'Check out' => ['checkout', 'checkout_refund'], 'Adjustment' => ['adjustment'],
    ];

    private const STATUSES = ['Paid' => ['paid'], 'Partial' => ['partial'], 'Unpaid' => ['unpaid'], 'Overdue' => ['overdue'], 'Void' => ['void']];

    public function code(): string { return 'invoices'; }

    public function name(): string { return 'Invoices'; }

    public function rowLabel(): string { return 'One row for each invoice'; }

    public function rowsName(): string { return 'invoices'; }

    public function permissions(): array { return ['invoice.tab']; }

    public function orderKey(): string { return 'rp_i.id'; }

    /** Voided invoices stay out of every total unless a report asks for them. */
    public function hiddenUnlessAsked(): array { return ['status' => ['Void']]; }

    public function start(): array
    {
        return ['columns' => ['unit', 'tenant', 'number', 'amount', 'paid', 'balance', 'status'], 'date' => ['field' => 'month', 'period' => 'this']];
    }

    /** Every bill of the company, never Anysio's own subscription bills. */
    public static function companyInvoices(User $manager)
    {
        return Invoice::query()->visibleTo($manager->id, $manager->id)
            ->where(fn ($q) => $q->whereNull('invoices.context')->orWhere('invoices.context', '!=', Invoice::CONTEXT_SUBSCRIPTION));
    }

    public function query(User $manager): Builder
    {
        $query = DB::table('invoices as rp_i')
            ->whereIn('rp_i.id', self::companyInvoices($manager)->select('invoices.id')->toBase());

        return $this->joinBill($query);
    }

    /** The lease, person and place an invoice (joined as rp_i) is about. */
    protected function joinBill(Builder $query): Builder
    {
        $query->leftJoin('leases as rp_l', 'rp_l.id', '=', 'rp_i.lease_id')
            ->leftJoin('users as rp_billed', 'rp_billed.id', '=', 'rp_i.user_id');
        $this->joinTenant($query, 'rp_l');

        return $this->joinPlace($query, 'COALESCE(rp_l.leasable_type, rp_i.billable_type)', 'COALESCE(rp_l.leasable_id, rp_i.billable_id)');
    }

    public static function typeSql(): string
    {
        return Sql::labels("COALESCE(rp_i.type, 'rent')", self::TYPES);
    }

    protected function build(User $manager): array
    {
        $today = Sql::text(today()->toDateString());
        $late = "CASE WHEN rp_i.amount_balance > 0 AND rp_i.due_date < $today AND rp_i.status <> 'void' THEN ".Sql::daysBetween('rp_i.due_date', $today).' ELSE 0 END';

        return [
            new Field('number', 'Invoice no.', Field::TEXT, 'Invoice', 'rp_i.invoice_no'),
            new Field('month', 'Billing month', Field::MONTH, 'Invoice', 'rp_i.period'),
            new Field('type', 'Invoice type', Field::CHOICE, 'Invoice', self::typeSql(), choices: array_keys(self::TYPES)),
            new Field('due', 'Due date', Field::DATE, 'Invoice', 'rp_i.due_date'),
            new Field('amount', 'Billed (RM)', Field::MONEY, 'Invoice', 'rp_i.total_amount'),
            new Field('paid', 'Paid (RM)', Field::MONEY, 'Invoice', 'rp_i.amount_paid'),
            new Field('balance', 'Balance (RM)', Field::MONEY, 'Invoice', 'rp_i.amount_balance'),
            new Field('status', 'Status', Field::CHOICE, 'Invoice', Sql::labels('rp_i.status', self::STATUSES), choices: array_keys(self::STATUSES), badge: true),
            new Field('late', 'Days overdue', Field::NUMBER, 'Invoice', $late),
            ...$this->personFields('Tenant / owner', 'Tenant or owner', 'rp_i.user_id'),
            ...$this->placeFields($manager),
        ];
    }
}
