<?php

namespace App\Services\Reports\Topics;

use App\Models\{Invoice, User};
use App\Services\Reports\Field;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Money that settled invoices, the same way the Statement counts it: the part of each payment used on its
 * invoice, without payments of voided invoices. Money kept in a wallet counts when it is used, never twice.
 */
class PaymentsTopic extends InvoicesTopic
{
    public function code(): string { return 'payments'; }

    public function name(): string { return 'Payments'; }

    public function rowLabel(): string { return 'One row for each payment'; }

    public function rowsName(): string { return 'payments'; }

    public function orderKey(): string { return 'rp_t.id'; }

    public function hiddenUnlessAsked(): array { return []; }

    public function start(): array
    {
        return ['columns' => ['date', 'receipt', 'tenant', 'unit', 'method', 'amount'], 'date' => ['field' => 'date', 'period' => 'this']];
    }

    public function query(User $manager): Builder
    {
        $query = DB::table('transactions as rp_t')->join('invoices as rp_i', 'rp_i.id', '=', 'rp_t.invoice_id')
            ->whereNull('rp_t.deleted_at')->where('rp_i.status', '!=', Invoice::STATUS_VOID)
            ->whereIn('rp_i.id', self::companyInvoices($manager)->select('invoices.id')->toBase());

        return $this->joinBill($query);
    }

    protected function build(User $manager): array
    {
        return [
            new Field('receipt', 'Receipt no.', Field::TEXT, 'Payment', 'rp_t.receipt_no'),
            new Field('date', 'Payment date', Field::DATE, 'Payment', 'rp_t.payment_date'),
            new Field('method', 'Payment method', Field::CHOICE, 'Payment', "REPLACE(rp_t.payment_method, '_', ' ')"),
            new Field('amount', 'Received (RM)', Field::MONEY, 'Payment', 'rp_t.amount_applied'),
            new Field('number', 'Invoice no.', Field::TEXT, 'Payment', 'rp_i.invoice_no'),
            new Field('type', 'Invoice type', Field::CHOICE, 'Payment', self::typeSql(), choices: array_keys(self::TYPES)),
            ...$this->personFields('Tenant / owner', 'Tenant or owner', 'rp_i.user_id'),
            ...$this->placeFields($manager),
        ];
    }
}
