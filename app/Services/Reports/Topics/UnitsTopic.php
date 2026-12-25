<?php

namespace App\Services\Reports\Topics;

use App\Models\{LeaseCharge, Owners, Property, Room, Unit, User};
use App\Services\Reports\{Field, Sql};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every place that can be rented out, once: a room, a unit without rooms, or a property without units.
 * The rent comes from the place's latest lease, because a place has no rent of its own.
 */
class UnitsTopic extends Topic
{
    private const STATUSES = ['Occupied' => ['occupied'], 'Vacant' => ['vacant'], 'Maintenance' => ['maintenance']];

    public function code(): string { return 'units'; }

    public function name(): string { return 'Properties and units'; }

    public function rowLabel(): string { return 'One row for each unit, room or whole property'; }

    public function rowsName(): string { return 'units'; }

    public function permissions(): array { return ['property.tab']; }

    public function orderKey(): string { return 'rp_p.id'; }

    public function start(): array
    {
        return ['columns' => ['property', 'unit', 'owner', 'status', 'tenant', 'rent'], 'date' => null];
    }

    public function query(User $manager): Builder
    {
        [$property, $unit, $room] = array_map(fn ($model) => Sql::text((new $model)->getMorphClass()), [Property::class, Unit::class, Room::class]);
        // The same rule as Unit::forViewing, for the company whose report it is.
        $owners = $manager->role === User::ROLE_AGENT_ADMIN ? Owners::where('agent_id', $manager->id)->select('user_id') : [$manager->id];

        $places = DB::table('properties')->selectRaw("$property as type, properties.id, properties.status, NULL as sqft")
            ->whereIn('properties.id', Property::ofManagement($manager)->select('properties.id')->toBase())
            ->whereNotExists(fn ($q) => $q->from('units')->whereColumn('units.property_id', 'properties.id'))
            ->unionAll(DB::table('units')->selectRaw("$unit as type, units.id, units.status, units.sqft")
                ->whereIn('units.owner_id', $owners)
                ->whereNotExists(fn ($q) => $q->from('rooms')->whereColumn('rooms.unit_id', 'units.id')))
            ->unionAll(DB::table('rooms')->join('units', 'units.id', '=', 'rooms.unit_id')
                ->selectRaw("$room as type, rooms.id, rooms.status, NULL as sqft")->whereIn('units.owner_id', $owners));

        $query = DB::query()->fromSub($places, 'rp_p')
            ->leftJoin('leases as rp_l', fn ($join) => $join->on('rp_l.id', '=', DB::raw('(SELECT rp_x.id FROM leases rp_x WHERE rp_x.leasable_id = rp_p.id'
                ." AND rp_x.leasable_type = rp_p.type AND LOWER(rp_x.status) <> 'cancelled' ORDER BY rp_x.is_current DESC, rp_x.start_date DESC, rp_x.id DESC LIMIT 1)")));
        $this->joinTenant($query, 'rp_l');

        return $this->joinPlace($query, 'rp_p.type', 'rp_p.id');
    }

    protected function build(User $manager): array
    {
        $vacant = "LOWER(TRIM(rp_p.status)) = 'vacant'";
        $person = array_map(fn (Field $field) => new Field($field->code, $field->label, $field->type, $field->section,
            "CASE WHEN $vacant THEN NULL ELSE {$field->sql} END", $field->permission, groups: $field->groups), $this->personFields('Tenant', 'Tenant'));

        return [
            new Field('status', 'Occupancy', Field::CHOICE, 'Unit', Sql::labels('TRIM(rp_p.status)', self::STATUSES), choices: array_keys(self::STATUSES), badge: true),
            new Field('rent', 'Latest rent (RM)', Field::MONEY, 'Unit', $this->leaseCharges('rp_l', LeaseCharge::TYPE_RECURRING, 'rent')),
            new Field('sqft', 'Size (sq ft)', Field::NUMBER, 'Unit', 'rp_p.sqft'),
            ...$this->placeFields($manager),
            ...$person,
        ];
    }
}
