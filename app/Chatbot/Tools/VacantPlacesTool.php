<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\ShowsCards;
use App\Models\{Property, Room, Unit};
use Illuminate\Support\Facades\Gate;

/**
 * Places nobody rents now. Each place is counted once, at its smallest part: a vacant room, a unit
 * without rooms, or a property without units. The status is the one the Property, Unit and Room pages show.
 */
class VacantPlacesTool implements ShowsCards
{
    private const LIMIT = 10;

    private const VACANT = "LOWER(TRIM(status)) = 'vacant'";

    public function name(): string
    {
        return 'vacant_places';
    }

    public function description(): string
    {
        return 'Rooms, units and properties that are vacant now and can be rented out: how many of each, and up to '.self::LIMIT.' of them. '
            .'Places under maintenance are not vacant.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'property' => ['type' => 'string', 'description' => 'Only in properties with this in their name. Leave out for all.'],
        ]];
    }

    public function run(array $input, array $context): array|string
    {
        if (Gate::denies('super-admin') && (Gate::allows('is-tenant') || Gate::allows('is-owner') || Gate::denies('property.tab'))) {
            return ChatbotRecords::refusal('This user may not see the list of properties. Say so and do not guess.');
        }

        $manager = get_effective_user();
        $name = mb_strtolower(trim((string) ($input['property'] ?? '')));
        $named = fn ($property) => $property->whereRaw('LOWER(name) LIKE ?', ['%'.addcslashes($name, '%_\\').'%']);

        $rooms = Room::query()->whereRaw(self::VACANT)->whereIn('unit_id', Unit::query()->forViewing($manager)->select('units.id'))
            ->when($name !== '', fn ($query) => $query->whereHas('unit.property', $named));
        $units = Unit::query()->forViewing($manager)->whereRaw(self::VACANT)->doesntHave('rooms')
            ->when($name !== '', fn ($query) => $query->whereHas('property', $named));
        $properties = Property::query()->forViewing($manager)->whereRaw(self::VACANT)->doesntHave('units')->when($name !== '', $named);
        $counts = ['rooms' => (clone $rooms)->count(), 'units' => (clone $units)->count(), 'properties' => (clone $properties)->count()];

        $shown = $rooms->with('unit.property')->orderBy('room_no')->limit(self::LIMIT)->get()
            ->map(fn ($room) => ['type' => 'room', 'id' => (string) $room->id, 'name' => $room->room_no, 'in' => implode(', ', array_filter([$room->unit?->property?->name, $room->unit?->unit_no]))])
            ->concat($units->with('property')->orderBy('unit_no')->limit(self::LIMIT)->get()
                ->map(fn ($unit) => ['type' => 'unit', 'id' => (string) $unit->id, 'name' => $unit->unit_no, 'in' => (string) $unit->property?->name]))
            ->concat($properties->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn ($property) => ['type' => 'property', 'id' => (string) $property->id, 'name' => $property->name, 'in' => '']))
            ->take(self::LIMIT)->values()->all();

        return ['vacant_rooms' => $counts['rooms'], 'vacant_units_without_rooms' => $counts['units'], 'vacant_properties_without_units' => $counts['properties'], 'shown' => $shown];
    }

    public function cards(array $result): array
    {
        $pages = ['room' => ['admin.rooms.show', 'room.show'], 'unit' => ['admin.units.show', 'unit.show room'], 'property' => ['admin.properties.show', 'property.show unit']];

        return array_map(fn ($row) => [
            'title' => $row['name'],
            'subtitle' => $row['in'],
            'note' => 'Vacant '.$row['type'],
            'url' => Gate::any(['super-admin', $pages[$row['type']][1]]) ? route($pages[$row['type']][0], $row['id'], absolute: false) : null,
            'button' => 'Open '.$row['type'],
        ], $result['shown']);
    }
}
