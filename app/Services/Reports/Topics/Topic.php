<?php

namespace App\Services\Reports\Topics;

use App\Models\{Property, Room, Unit, User};
use App\Services\LeasableDisplayService;
use App\Services\Reports\{Field, Sql};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * One kind of record a report can list. A topic is the approved list: it names every field a person may
 * pick, and where each one comes from. Nothing outside this list can be asked for, and query() always
 * limits the records to one company.
 *
 * Never add passwords, sign-in data, file paths, internal ids, system settings, the audit log or
 * Anysio's own package billing.
 */
abstract class Topic
{
    /** @var array<string, array<string, Field>> company id => fields */
    private array $fields = [];

    abstract public function code(): string;

    abstract public function name(): string;

    /** What one row stands for, for example "One row for each invoice". */
    abstract public function rowLabel(): string;

    /** Plural of the row, for counting: "invoices". */
    abstract public function rowsName(): string;

    /** Permissions that are all needed to use this topic. */
    abstract public function permissions(): array;

    /** The company's records, with every table that a field reads already joined. */
    abstract public function query(User $manager): Builder;

    /** @return array<int, Field> */
    abstract protected function build(User $manager): array;

    /** Column that keeps rows with equal values in a steady order. */
    abstract public function orderKey(): string;

    /** Records that only show when a report asks for them by name: [field code => [label, ...]]. */
    public function hiddenUnlessAsked(): array
    {
        return [];
    }

    /** Columns, date and grouping a new report starts with. */
    abstract public function start(): array;

    /** @return array<string, Field> */
    public function fields(User $manager): array
    {
        return $this->fields[$manager->id] ??= collect($this->build($manager))->keyBy('code')->all();
    }

    /** @return array<string, Field> the fields the signed-in person may see */
    public function allowedFields(User $manager): array
    {
        return array_filter($this->fields($manager), fn (Field $field) => !$field->permission || Gate::any(['super-admin', $field->permission]));
    }

    public function allowed(): bool
    {
        return Gate::allows('super-admin') || collect($this->permissions())->every(fn (string $ability) => Gate::allows($ability));
    }

    /* ------------------------------------------------- shared by the topics */

    /** Adds the place behind a record: room, its unit, their property and the owner. */
    protected function joinPlace(Builder $query, string $type, string $id): Builder
    {
        [$property, $unit, $room] = array_map(fn ($model) => Sql::text((new $model)->getMorphClass()), [Property::class, Unit::class, Room::class]);

        return $query
            ->leftJoin('rooms as rp_room', fn ($join) => $join->on('rp_room.id', '=', DB::raw("CASE WHEN $type = $room THEN $id END")))
            ->leftJoin('units as rp_unit', fn ($join) => $join->on('rp_unit.id', '=', DB::raw("CASE WHEN $type = $unit THEN $id WHEN $type = $room THEN rp_room.unit_id END")))
            ->leftJoin('properties as rp_property', fn ($join) => $join->on('rp_property.id', '=', DB::raw("CASE WHEN $type = $property THEN $id ELSE rp_unit.property_id END")))
            ->leftJoin('users as rp_owner', fn ($join) => $join->on('rp_owner.id', '=', DB::raw('COALESCE(rp_unit.owner_id, rp_property.owner_id)')));
    }

    /** Property, unit and owner, named the way the company's other pages name them. */
    protected function placeFields(User $manager, string $otherwise = 'NULL'): array
    {
        $names = app(LeasableDisplayService::class)->settingsOf($manager);
        $named = function (string $type, string $name, string $road) use ($names) {
            if (!$names['show_road_no'] || !in_array($type, $names['apply_to'], true)) return $name;

            return "CASE WHEN COALESCE($road, '') = '' THEN $name ELSE ".Sql::concat($name, "'('", $road, "')'").' END';
        };
        $property = $named('property', 'rp_property.name', 'rp_property.road_no');
        $unit = $named('unit', 'rp_unit.unit_no', 'rp_unit.road_no');
        $room = $named('room', 'rp_room.room_no', 'rp_unit.road_no');

        $unitName = "CASE WHEN rp_room.id IS NOT NULL THEN ".Sql::concat("COALESCE($unit, '')", "', Room '", $room)." WHEN rp_unit.id IS NOT NULL THEN $unit END";

        return [
            new Field('property', 'Property', Field::CHOICE, 'Place', $property),
            new Field('unit', 'Unit', Field::TEXT, 'Place', "COALESCE($unitName, $property, $otherwise)", groups: true,
                // Two properties can both have a unit A-01.
                groupBy: "COALESCE(".Sql::concat($unitName, "', '", $property).", $unitName, $property, $otherwise)"),
            new Field('owner', 'Owner', Field::CHOICE, 'Place', 'rp_owner.name'),
        ];
    }

    /** Adds the tenant of the lease that is joined as $lease. */
    protected function joinTenant(Builder $query, string $lease): Builder
    {
        return $query->leftJoin('tenants as rp_tenant', 'rp_tenant.id', '=', "$lease.tenant_id")
            ->leftJoin('users as rp_tenant_user', 'rp_tenant_user.id', '=', 'rp_tenant.user_id');
    }

    /** Name, phone and IC number of the tenant, or of the owner when a bill went to the owner. */
    protected function personFields(string $label, string $section, ?string $billedUser = null): array
    {
        $owner = fn (string $column) => "(SELECT rp_o.$column FROM owners rp_o WHERE rp_o.user_id = $billedUser LIMIT 1)";
        $or = fn (string $tenant, ?string $other) => $other ? "CASE WHEN rp_tenant.id IS NOT NULL THEN $tenant ELSE $other END" : $tenant;

        return [
            new Field('tenant', $label, Field::TEXT, $section, $or('rp_tenant_user.name', $billedUser ? 'rp_billed.name' : null), groups: true),
            new Field('phone', 'Phone', Field::TEXT, $section, $or('rp_tenant.phone', $billedUser ? $owner('phone') : null)),
            new Field('ic', 'IC number', Field::TEXT, $section, $or('rp_tenant.ic_number', $billedUser ? $owner('ic_number') : null), permission: 'tenant.view IC'),
        ];
    }

    /** Charges of a lease that apply today, or on its last (or first) day when it is over (or still to come). */
    protected function leaseCharges(string $lease, string $kind, ?string $category = null): string
    {
        $today = Sql::text(today()->toDateString());
        $day = "CASE WHEN $lease.end_date < $today THEN $lease.end_date WHEN $lease.start_date > $today THEN $lease.start_date ELSE $today END";

        return "(SELECT SUM(rp_c.amount) FROM lease_charges rp_c".($category ? ' JOIN fee_types rp_f ON rp_f.id = rp_c.fee_type_id' : '')
            ." WHERE rp_c.lease_id = $lease.id AND rp_c.deleted_at IS NULL AND rp_c.is_active = 1 AND rp_c.charge_type = ".Sql::text($kind)
            .($category ? ' AND rp_f.category = '.Sql::text($category) : '')
            ." AND (rp_c.effective_from IS NULL OR rp_c.effective_from <= $day) AND (rp_c.effective_to IS NULL OR rp_c.effective_to >= $day))";
    }
}
