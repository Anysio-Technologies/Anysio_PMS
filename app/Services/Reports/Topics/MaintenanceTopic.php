<?php

namespace App\Services\Reports\Topics;

use App\Models\User;
use App\Services\MaintenanceService;
use App\Services\Reports\{Field, Sql};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\{DB, Gate};

class MaintenanceTopic extends Topic
{
    private const STATUSES = ['Pending' => ['pending'], 'In progress' => ['maintaining'], 'Completed' => ['completed']];
    private const PAYERS = ['Owner' => ['owner'], 'Tenant' => ['tenant'], 'Outsider' => ['outsider']];

    /** @var array<string, \Illuminate\Database\Eloquent\Builder> company id => its jobs; finding them reads every service request */
    private array $orders = [];

    public function __construct(private readonly MaintenanceService $maintenance) {}

    public function code(): string { return 'maintenance'; }

    public function name(): string { return 'Maintenance'; }

    public function rowLabel(): string { return 'One row for each job'; }

    public function rowsName(): string { return 'jobs'; }

    public function permissions(): array { return ['maintenance.tab', 'maintenance.view']; }

    public function orderKey(): string { return 'rp_m.id'; }

    public function start(): array
    {
        return ['columns' => ['date', 'job', 'title', 'unit', 'status', 'by', 'cost'], 'date' => ['field' => 'date', 'period' => 'this']];
    }

    public function query(User $manager): Builder
    {
        $orders = $this->orders[$manager->id] ??= $this->maintenance->visibleOrders(Gate::allows('super-admin') ? $manager : null);
        $query = DB::table('maintenance as rp_m')->whereIn('rp_m.id', (clone $orders)->select('maintenance.id')->toBase())
            ->leftJoin('leases as rp_l', 'rp_l.id', '=', 'rp_m.lease_id');

        return $this->joinPlace($query, 'COALESCE(rp_m.leasable_type, rp_l.leasable_type)', 'COALESCE(rp_m.leasable_id, rp_l.leasable_id)');
    }

    protected function build(User $manager): array
    {
        return [
            new Field('job', 'Job no.', Field::TEXT, 'Job', 'rp_m.maintenance_number'),
            new Field('title', 'Job title', Field::TEXT, 'Job', 'rp_m.title'),
            new Field('date', 'Date created', Field::DATE, 'Job', 'rp_m.created_at'),
            new Field('done', 'Date completed', Field::DATE, 'Job', 'rp_m.completed_at'),
            new Field('status', 'Status', Field::CHOICE, 'Job', Sql::labels('rp_m.status', self::STATUSES), choices: array_keys(self::STATUSES), badge: true),
            new Field('by', 'Paid by', Field::CHOICE, 'Job', Sql::labels('rp_m.paid_by', self::PAYERS), choices: array_keys(self::PAYERS)),
            new Field('cost', 'Cost (RM)', Field::MONEY, 'Job', 'rp_m.cost'),
            // An outsider's job has no unit of ours, only the address that was typed in.
            ...$this->placeFields($manager, 'rp_m.location_snapshot'),
        ];
    }
}
