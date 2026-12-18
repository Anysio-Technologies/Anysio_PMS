<?php

namespace App\Services;

use App\Models\{Lease, Owners, Property, Room, Unit, User};

class LeaseManagementResolver
{
    public function resolveLeasable(Property|Unit|Room $leasable): ?User
    {
        return $this->resolve((new Lease())->setRelation('leasable', $leasable));
    }

    /** Resolve the recorded management relationship; ambiguous records need review. */
    public function resolve(Lease $lease): ?User
    {
        [$creatorId, $ownerId] = $this->participantIds($lease);
        $agentId = $ownerId ? Owners::where('user_id', $ownerId)->value('agent_id') : null;
        return $this->uniqueManager(User::whereIn('id', array_filter([$creatorId, $agentId, $ownerId]))->get());
    }

    /**
     * The management account whose company letterhead (logo, name, address) goes on the
     * lease's documents. Uses the management rule first; when that is ambiguous, prefers
     * the owner's agent, then the place's creator, then the owner. Never the viewer.
     */
    public function letterheadIssuer(Lease $lease): ?User
    {
        if ($manager = $this->resolve($lease)) return $manager;
        [$creatorId, $ownerId] = $this->participantIds($lease);
        $agentId = $ownerId ? Owners::where('user_id', $ownerId)->value('agent_id') : null;
        $users = User::whereIn('id', array_filter([$creatorId, $agentId, $ownerId]))
            ->whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])->get()->keyBy('id');
        foreach ([$agentId, $creatorId, $ownerId] as $id) {
            if ($id && $users->has($id)) return $users->get($id);
        }
        return null;
    }

    /** Bulk database inputs, using exactly the single-lease resolution rule. */
    public function resolveMany(\Illuminate\Database\Eloquent\Collection $leases): array
    {
        if ($leases->isEmpty()) return [];
        $leases->loadMorph('leasable', [Room::class => ['unit.property'], Unit::class => ['property']]);
        return $this->managerIds($leases->mapWithKeys(fn ($lease) => [$lease->id => $this->participantIds($lease)]));
    }

    /**
     * Manager IDs for many places at once (same rule as resolveLeasable), keyed by "Class:id".
     * Load unit.property / property on the places first to avoid lazy loading.
     */
    public function resolveLeasables(iterable $leasables): array
    {
        $participants = collect($leasables)->mapWithKeys(fn ($place) => [$place::class.':'.$place->getKey()
            => $this->participantIds((new Lease())->setRelation('leasable', $place))]);
        return $participants->isEmpty() ? [] : $this->managerIds($participants);
    }

    /** Manager IDs for [creatorId, ownerId] pairs, keyed like the input. */
    public function managerIds(\Illuminate\Support\Collection $participants): array
    {
        $ownerIds = $participants->pluck(1)->filter()->unique();
        $owners = $ownerIds->isEmpty() ? collect() : Owners::whereIn('user_id', $ownerIds)->get()->groupBy('user_id');
        $ids = $participants->flatten()->merge($owners->map(fn ($rows) => $rows->first()->agent_id));
        $ids = $ids->filter()->unique();
        $users = $ids->isEmpty() ? collect() : User::whereIn('id', $ids)->get()->keyBy('id');
        return $participants->map(function ($pair) use ($owners, $users) {
            [$creatorId, $ownerId] = $pair;
            $agentId = $owners->get($ownerId)?->first()?->agent_id;
            return $this->uniqueManager($users->only(array_filter([$creatorId, $agentId, $ownerId])))?->id;
        })->all();
    }

    /** [creatorId, ownerId] of a place: the inputs of the management rule. */
    public function participantsOf(Property|Unit|Room $place): array
    {
        return $this->participantIds((new Lease())->setRelation('leasable', $place));
    }

    private function participantIds(Lease $lease): array
    {
        $model = $lease->leasable;
        $asset = $model instanceof Room ? $model->unit : $model;
        if (!$asset instanceof Property && !$asset instanceof Unit) return [null, null];
        $property = $asset instanceof Unit ? $asset->property : $asset;
        $creatorId = $asset->created_by ?: $property?->created_by;
        $ownerId = $asset->owner_id ?: $property?->owner_id;
        return [$creatorId, $ownerId];
    }

    private function uniqueManager($candidates): ?User
    {
        $managers = $candidates->filter(fn ($u) => in_array($u->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN]));
        return $managers->count() === 1 ? $managers->sole() : null;
    }
}
