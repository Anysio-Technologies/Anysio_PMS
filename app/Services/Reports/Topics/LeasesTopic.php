<?php

namespace App\Services\Reports\Topics;

use App\Models\{Invoice, LeaseCharge, User};
use App\Services\Reports\{Field, Sql};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The current term of every lease, as on the Leases page. Earlier terms of a renewed lease are left out. */
class LeasesTopic extends Topic
{
    private const STATUSES = ['Current' => ['new', 'renew'], 'Ended' => ['end'], 'Check Out' => ['check out'], 'Cancelled' => ['cancelled']];

    public function code(): string { return 'leases'; }

    public function name(): string { return 'Leases'; }

    public function rowLabel(): string { return 'One row for each lease'; }

    public function rowsName(): string { return 'leases'; }

    public function permissions(): array { return ['leases.tab']; }

    public function orderKey(): string { return 'rp_l.id'; }

    public function hiddenUnlessAsked(): array { return ['status' => ['Cancelled']]; }

    public function start(): array
    {
        return ['columns' => ['tenant', 'property', 'unit', 'start', 'end', 'rent', 'status'], 'date' => ['field' => 'end', 'period' => 'next3']];
    }

    public function query(User $manager): Builder
    {
        $query = DB::table('leases as rp_l')
            ->where(fn ($q) => $q->where('rp_l.is_current', true)->orWhere('rp_l.status', 'cancelled'))
            ->whereIn('rp_l.id', Invoice::statementLeases($manager->id, $manager->id)->select('leases.id')->toBase());
        $this->joinTenant($query, 'rp_l');

        return $this->joinPlace($query, 'rp_l.leasable_type', 'rp_l.leasable_id');
    }

    protected function build(User $manager): array
    {
        return [
            new Field('start', 'Start date', Field::DATE, 'Lease', 'rp_l.start_date'),
            new Field('end', 'End date', Field::DATE, 'Lease', 'rp_l.end_date'),
            new Field('left', 'Days left', Field::NUMBER, 'Lease', Sql::daysBetween(Sql::text(today()->toDateString()), 'rp_l.end_date')),
            new Field('rent', 'Rent (RM)', Field::MONEY, 'Lease', 'COALESCE('.$this->leaseCharges('rp_l', LeaseCharge::TYPE_RECURRING, 'rent').', 0)'),
            new Field('deposit', 'Deposit (RM)', Field::MONEY, 'Lease', 'COALESCE('.$this->leaseCharges('rp_l', LeaseCharge::TYPE_REFUNDABLE).', 0)'),
            new Field('status', 'Status', Field::CHOICE, 'Lease', Sql::labels('rp_l.status', self::STATUSES), choices: array_keys(self::STATUSES), badge: true),
            ...$this->personFields('Tenant', 'Tenant'),
            ...$this->placeFields($manager),
        ];
    }
}
