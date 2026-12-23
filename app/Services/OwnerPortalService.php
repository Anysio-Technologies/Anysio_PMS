<?php

namespace App\Services;

use App\Models\{Invoice, Lease, Property, Room, Unit, User};
use Illuminate\Database\Eloquent\{Builder, Collection as EloquentCollection, Model};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only data for the owner portal. Every query is scoped to the signed-in
 * owner, so an owner only ever sees their own places and their own bills.
 *
 * A place belongs to the owner when the owner is its owner or a co-owner. A unit
 * with no owner of its own follows its property, and rooms follow their unit.
 */
class OwnerPortalService
{
    /** Leases that have a tenant living in the place now. */
    public const CURRENT_LEASE_STATUSES = ['New', 'Renew'];

    /**
     * One row per top-level place the owner holds, with the tenants renting it
     * (or renting a unit or room inside it that also belongs to the owner).
     *
     * @return Collection<int, array{place: Property|Unit|Room, type: string, name: string, address: string, status: ?string, tenancies: Collection}>
     */
    public function places(User $owner): Collection
    {
        [$properties, $units, $rooms] = $this->ownedPlaces($owner);
        $leases = $this->currentLeases($properties, $units, $rooms)->groupBy(fn (Lease $lease) => $lease->leasable_type.':'.$lease->leasable_id);
        $tenancies = fn ($places) => collect($places)->flatMap(fn ($place) => $leases->get($place::class.':'.$place->getKey(), collect())
            ->map(fn (Lease $lease) => [
                'tenant' => $lease->tenant?->user?->name ?? 'N/A',
                'place' => $this->placeLabel($place),
                'start' => $lease->start_date,
                'end' => $lease->end_date,
            ]))->sortBy('place', SORT_NATURAL)->values();

        $propertyIds = $properties->modelKeys();
        $unitIds = $units->modelKeys();
        $roomsByUnit = $rooms->groupBy('unit_id');
        $unitsByProperty = $units->groupBy('property_id');

        $rows = collect();
        foreach ($properties as $property) {
            $childUnits = $unitsByProperty->get($property->id, collect());
            $childRooms = $childUnits->flatMap(fn (Unit $unit) => $roomsByUnit->get($unit->id, collect()));
            $rows->push($this->row($property, 'Property', $tenancies([$property, ...$childUnits, ...$childRooms])));
        }
        foreach ($units->reject(fn (Unit $unit) => in_array($unit->property_id, $propertyIds, true)) as $unit) {
            $rows->push($this->row($unit, 'Unit', $tenancies([$unit, ...$roomsByUnit->get($unit->id, collect())])));
        }
        foreach ($rooms->reject(fn (Room $room) => in_array($room->unit_id, $unitIds, true)) as $room) {
            $rows->push($this->row($room, 'Room', $tenancies([$room])));
        }

        return $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Days before a lease end date that the dashboard starts warning the owner. */
    public const LEASE_ENDING_DAYS = 60;

    /** Days before an invoice due date that the dashboard lists it as due soon. */
    public const DUE_SOON_DAYS = 7;

    /**
     * Everything the owner dashboard shows: headline numbers and the messages the
     * owner should act on or know about, most urgent first.
     *
     * @return array{placeCount: int, rentedCount: int, vacantCount: int, outstandingCents: int, walletCents: int, nextInvoice: ?Invoice, alerts: array<int, array{level: string, title: string, detail: string, action: ?string, url: ?string}>}
     */
    public function dashboard(User $owner): array
    {
        $today = now()->startOfDay();
        $places = $this->places($owner);
        $open = Invoice::query()->where('context', Invoice::CONTEXT_OWNER)->where('user_id', $owner->id)
            ->unpaid()->where('amount_balance', '>', 0)
            ->with(['billable' => fn ($morph) => $morph->morphWith([Room::class => ['unit.property'], Unit::class => ['property']])])
            ->orderBy('due_date')->get();
        $overdue = $open->filter(fn (Invoice $invoice) => $invoice->due_date?->lt($today));
        $dueSoon = $open->filter(fn (Invoice $invoice) => $invoice->due_date
            && $invoice->due_date->betweenIncluded($today, $today->copy()->addDays(self::DUE_SOON_DAYS)));
        $rent = fn (int $cents) => 'RM '.number_format($cents / 100, 2);
        $invoicesUrl = route('owner-portal.invoices');
        $propertiesUrl = route('owner-portal.properties');

        $alerts = [];
        if ($overdue->isNotEmpty()) {
            $alerts[] = ['level' => 'danger', 'title' => $overdue->count().' overdue '.str('invoice')->plural($overdue->count()),
                'detail' => $rent((int) $overdue->sum('amount_balance')).' is past its due date. Please pay as soon as you can.',
                'action' => 'View invoices', 'url' => $invoicesUrl];
        }
        foreach ($dueSoon as $invoice) {
            $alerts[] = ['level' => 'warning', 'title' => 'Invoice '.$invoice->invoice_no.' is due '.$invoice->due_date->format('d/m/Y'),
                'detail' => $rent($invoice->amount_balance).' to pay for '.$this->placeLabel($invoice->billable).'.',
                'action' => 'View invoices', 'url' => $invoicesUrl];
        }
        $ending = $places->flatMap(fn ($row) => $row['tenancies'])
            ->filter(fn ($tenancy) => $tenancy['end'] && $tenancy['end']->lte($today->copy()->addDays(self::LEASE_ENDING_DAYS)))
            ->sortBy(fn ($tenancy) => $tenancy['end']->timestamp);
        foreach ($ending as $tenancy) {
            $ended = $tenancy['end']->lt($today);
            $alerts[] = ['level' => 'info',
                'title' => $tenancy['place'].($ended ? ': lease ended ' : ': lease ends ').$tenancy['end']->format('d/m/Y'),
                'detail' => $ended ? 'The lease with '.$tenancy['tenant'].' has passed its end date. Your agent will confirm a renewal or checkout.'
                    : $tenancy['tenant'].'\'s lease ends in '.$today->diffInDays($tenancy['end']).' days. Your agent will handle the renewal or checkout.',
                'action' => null, 'url' => null];
        }
        $vacant = $places->filter(fn ($row) => $row['tenancies']->isEmpty() && $row['status'] !== 'Inactive');
        if ($vacant->isNotEmpty()) {
            $alerts[] = ['level' => 'info', 'title' => $vacant->count().' '.str('place')->plural($vacant->count()).' without a tenant',
                'detail' => $vacant->pluck('name')->take(3)->join(', ').($vacant->count() > 3 ? ' and '.($vacant->count() - 3).' more' : '').'.',
                'action' => 'View my properties', 'url' => $propertiesUrl];
        }

        return [
            'placeCount' => $places->count(),
            'rentedCount' => $places->count() - $places->filter(fn ($row) => $row['tenancies']->isEmpty())->count(),
            'vacantCount' => $vacant->count(),
            'outstandingCents' => (int) $open->sum('amount_balance'),
            'walletCents' => (int) ($owner->wallet()->value('balance') ?? 0),
            'nextInvoice' => $open->first(fn (Invoice $invoice) => !$invoice->due_date?->lt($today)) ?? $open->first(),
            'alerts' => $alerts,
        ];
    }

    /** Invoices the owner has to pay: owner charges and owner water bills, newest first. */
    public function invoices(User $owner): Builder
    {
        return Invoice::query()
            ->where('context', Invoice::CONTEXT_OWNER)
            ->where('user_id', $owner->id)
            ->with([
                'documentTemplate',
                'items.feeType',
                'items.maintenance',
                'transactions.documentTemplate',
                'transactions.approver',
                'billable' => fn ($morph) => $morph->morphWith([Room::class => ['unit.property'], Unit::class => ['property']]),
            ])
            ->orderByDesc('period')
            ->orderByDesc('created_at');
    }

    /** Total still to pay on the owner's open invoices, in cents. */
    public function outstandingCents(User $owner): int
    {
        return (int) Invoice::query()
            ->where('context', Invoice::CONTEXT_OWNER)
            ->where('user_id', $owner->id)
            ->unpaid()
            ->sum('amount_balance');
    }

    /** "Room R1, Unit A-1, Sunrise" style label for a property, unit or room. */
    public function placeLabel(?Model $place): string
    {
        return match (true) {
            $place instanceof Room => implode(', ', array_filter(['Room '.$place->display_name, $place->unit ? 'Unit '.$place->unit->display_name : null, $place->unit?->property?->display_name])),
            $place instanceof Unit => implode(', ', array_filter(['Unit '.$place->display_name, $place->property?->display_name])),
            $place instanceof Property => $place->display_name,
            default => 'N/A',
        };
    }

    /** @return array{0: EloquentCollection<int, Property>, 1: EloquentCollection<int, Unit>, 2: EloquentCollection<int, Room>} */
    private function ownedPlaces(User $owner): array
    {
        $coOwned = DB::table('leasable_owners')->where('owner_id', $owner->id)
            ->get(['leasable_type', 'leasable_id'])
            ->groupBy('leasable_type')
            ->map(fn ($rows) => $rows->pluck('leasable_id')->all());
        $owns = fn (Builder $query, string $class) => $query->where(fn ($q) => $q
            ->where('owner_id', $owner->id)
            ->orWhereIn('id', $coOwned->get($class, [])));

        $properties = $owns(Property::query(), Property::class)->get();
        $units = Unit::query()->with('property')
            ->where(fn ($q) => $owns($q, Unit::class)->orWhere(fn ($inherited) => $inherited
                ->whereNull('owner_id')->whereIn('property_id', $properties->modelKeys())))
            ->get();
        // Rooms have no owner column: they follow their unit, unless linked to the owner directly.
        $rooms = Room::query()->with('unit.property')
            ->where(fn ($q) => $q->whereIn('unit_id', $units->modelKeys())->orWhereIn('id', $coOwned->get(Room::class, [])))
            ->get();

        return [$properties, $units, $rooms];
    }

    private function currentLeases(EloquentCollection $properties, EloquentCollection $units, EloquentCollection $rooms): EloquentCollection
    {
        $places = array_filter([Property::class => $properties->modelKeys(), Unit::class => $units->modelKeys(), Room::class => $rooms->modelKeys()]);
        if (!$places) return new EloquentCollection();

        return Lease::query()
            ->where('is_current', true)
            ->whereIn('status', self::CURRENT_LEASE_STATUSES)
            ->whereNull('cancelled_at')
            ->where(function ($query) use ($places) {
                foreach ($places as $type => $ids) {
                    $query->orWhere(fn ($q) => $q->where('leasable_type', $type)->whereIn('leasable_id', $ids));
                }
            })
            ->with('tenant.user:id,name')
            ->orderBy('start_date')
            ->get(['id', 'tenant_id', 'leasable_type', 'leasable_id', 'start_date', 'end_date']);
    }

    private function row(Property|Unit|Room $place, string $type, Collection $tenancies): array
    {
        return [
            'place' => $place,
            'type' => $type,
            'name' => $this->placeLabel($place),
            'address' => $place->full_address ?: 'N/A',
            'status' => $place->status,
            'tenancies' => $tenancies,
        ];
    }
}
