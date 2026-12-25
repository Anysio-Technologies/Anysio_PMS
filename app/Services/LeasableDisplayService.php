<?php

namespace App\Services;

use App\Models\{Property, Room, Setting, Unit, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * One place for how a property, unit or room is named and searched.
 *
 * Name: property name / unit no / room no, plus the road (Jalan) number when the
 * account turns it on for that place type, e.g. "23-1-1(10)".
 * Search: "23-1-1(10)", "(10)", "10" or "Jalan 10" also find places on road 10.
 *
 * The road number is stored in properties.road_no and units.road_no (rooms use their
 * unit's) and kept in sync by the HasPlaceName model trait. Scoped per request.
 */
class LeasableDisplayService
{
    public const SETTING_KEY = 'lease_display_config';
    public const PLACES = ['property', 'unit', 'room'];

    /** Road words found in Malaysian addresses; the number after one is the road number. */
    private const ROAD_WORDS = 'jalan|jln|lorong|lrg|persiaran|psn|lebuh';
    private const ROAD_NUMBER = '\d{1,4}[A-Z]?(?:\/\d{1,4}[A-Z]?)*';

    /** @var array<string, ?string> "creatorId|ownerId" => management account id */
    private array $managerIds = [];

    /** @var array<string, array> management account id => normalised setting */
    private array $configs = [];

    private ?array $viewerConfig = null;
    private bool $viewerResolved = false;

    /** @var array<string, bool> schema checks for this request (road_no exists once the migration runs) */
    private array $schema = [];

    public function __construct(private LeaseManagementResolver $resolver) {}

    /* ------------------------------------------------------------------ rules */

    /**
     * Road number in an address: the first number (up to 4 digits, e.g. 10, 3A, 2/24)
     * after Jalan/Jln/Lorong/Lrg/Persiaran/Psn/Lebuh. Null when the address has none.
     * "JALAN KAMPAR BARAT 10, TAMAN KAMPAR BARAT, 31900 KAMPAR" => "10".
     */
    public static function roadNumber(?string $address): ?string
    {
        foreach (preg_split('/[,\n;]+/', (string) $address) as $part) {
            if (preg_match('/\b(?:'.self::ROAD_WORDS.')\b\.?(.*)$/iu', $part, $road)
                && preg_match('/(?<![\d\/])('.self::ROAD_NUMBER.')(?![\d\/])/iu', $road[1], $number)) {
                return strtoupper($number[1]);
            }
        }

        return null;
    }

    /**
     * What a search box text means as a road search:
     * "23-1-1(10)" => name 23-1-1 on road 10; "(10)", "10", "Jalan 10" => road 10.
     */
    public static function parseRoadSearch(?string $search): ?array
    {
        $search = trim((string) $search);
        if (preg_match('/^(.*?)\s*\(\s*('.self::ROAD_NUMBER.')\s*\)$/iu', $search, $match)) {
            return ['name' => trim($match[1]) !== '' ? trim($match[1]) : null, 'road' => strtoupper($match[2])];
        }
        if (preg_match('/^(?:(?:'.self::ROAD_WORDS.')\.?\s*)?('.self::ROAD_NUMBER.')$/iu', $search, $match)) {
            return ['name' => null, 'road' => strtoupper($match[1])];
        }

        return null;
    }

    public static function placeType(Property|Unit|Room $place): string
    {
        return match (true) {
            $place instanceof Property => 'property',
            $place instanceof Unit => 'unit',
            $place instanceof Room => 'room',
        };
    }

    public static function nameColumn(string $type): string
    {
        return ['property' => 'name', 'unit' => 'unit_no', 'room' => 'room_no'][$type];
    }

    public static function baseName(Property|Unit|Room $place): string
    {
        $name = $place->getAttribute(self::nameColumn(self::placeType($place)));

        return filled($name) ? (string) $name : 'N/A';
    }

    /** The unit number on a document, for example 61-1-8. A room follows its unit; a whole property shows its name. */
    public static function unitNumber(Property|Unit|Room $place): string
    {
        return $place instanceof Room && $place->unit
            ? self::baseName($place->unit).', Room '.self::baseName($place)
            : self::baseName($place);
    }

    /** Address used for the road number: the unit's own address, else its property's. */
    public static function addressOf(Property|Unit|Room $place): ?string
    {
        $unit = $place instanceof Room ? $place->unit : ($place instanceof Unit ? $place : null);
        $property = $place instanceof Property ? $place : $unit?->property;

        return collect([$unit?->address, $property?->address])->first(fn ($address) => filled($address));
    }

    /** Stored road number (rooms use their unit's); read from the address until the column exists. */
    public static function roadOf(Property|Unit|Room $place): ?string
    {
        $holder = $place instanceof Room ? $place->unit : $place;
        if (!$holder) {
            return null;
        }

        return array_key_exists('road_no', $holder->getAttributes())
            ? $holder->getAttribute('road_no')
            : self::roadNumber(self::addressOf($place));
    }

    public static function hasRoadColumn(string $table): bool
    {
        $service = app(self::class);

        return $service->schema[$table] ??= Schema::hasColumn($table, 'road_no');
    }

    /** False only in a database without settings yet (fresh install, slim test schemas): names stay plain. */
    private static function hasSettingsTable(): bool
    {
        $service = app(self::class);

        return $service->schema['settings:table'] ??= Schema::hasTable('settings');
    }

    public static function defaults(): array
    {
        return config('settings.'.self::SETTING_KEY, ['show_road_no' => false, 'apply_to' => ['unit']]);
    }

    /** Normalise a stored value; anything unexpected falls back to the plain name. */
    public static function normalize(?array $value): array
    {
        $value = array_replace(self::defaults(), $value ?? []);

        return [
            'show_road_no' => filter_var($value['show_road_no'], FILTER_VALIDATE_BOOLEAN),
            'apply_to' => array_values(array_intersect(self::PLACES, (array) $value['apply_to'])),
        ];
    }

    /* ---------------------------------------------------------------- display */

    /** The name every page shows for a place. */
    public function label(Property|Unit|Room|null $place): string
    {
        if (!$place) {
            return 'N/A';
        }

        $name = self::baseName($place);
        if ($name === 'N/A' || !$this->appliesTo($this->configFor($place), self::placeType($place))) {
            return $name;
        }

        $road = self::roadOf($place);

        return filled($road) ? "{$name}({$road})" : $name;
    }

    /** Load managers for many places at once (portal and super admin lists). */
    public function prime(iterable $places): void
    {
        if ($this->viewerConfig() !== null || !$this->anyAccountShowsRoads()) {
            return;
        }

        $pairs = collect($places)->filter(fn ($place) => $place instanceof Property || $place instanceof Unit || $place instanceof Room)
            ->mapWithKeys(function ($place) {
                $pair = $this->resolver->participantsOf($place);

                return [implode('|', $pair) => $pair];
            })->reject(fn ($pair, $key) => array_key_exists($key, $this->managerIds));
        if ($pairs->isEmpty()) {
            return;
        }

        $this->managerIds += $this->resolver->managerIds($pairs);
        $this->loadConfigs(array_values(array_unique(array_filter($this->managerIds))));
    }

    /* ----------------------------------------------------------------- search */

    /**
     * Match a place's name column, plus its road number when the search looks like one
     * and the signed-in account shows road numbers for this place type.
     */
    public function applySearch(Builder $query, string $type, string $search): Builder
    {
        $search = trim($search);
        $model = $query->getModel();
        $column = $model->qualifyColumn(self::nameColumn($type));
        $road = self::parseRoadSearch($search);
        $road = $road && $this->searchesRoad($type) ? $road : null;

        return $query->where(function (Builder $match) use ($column, $search, $road, $type) {
            $match->where($column, 'like', '%'.$search.'%');
            if ($road) {
                $match->orWhere(fn (Builder $onRoad) => $this->whereRoad($onRoad, $type, $road['road'])
                    ->when($road['name'], fn (Builder $named) => $named->where($column, 'like', '%'.$road['name'].'%')));
            }
        });
    }

    /** Places on a road number (exact). Used by search and the lease Jalan filter. */
    public function whereRoad(Builder $query, string $type, string $road): Builder
    {
        $road = strtoupper(trim($road));
        if ($type === 'room') {
            return self::hasRoadColumn('units')
                ? $query->whereHas('unit', fn (Builder $unit) => $unit->where('units.road_no', $road))
                : $query->whereRaw('1 = 0');
        }

        $table = $type === 'unit' ? 'units' : 'properties';

        return self::hasRoadColumn($table) ? $query->where("{$table}.road_no", $road) : $query->whereRaw('1 = 0');
    }

    public function searchesRoad(string $type): bool
    {
        $viewer = $this->viewerConfig();
        if ($viewer !== null) {
            return $this->appliesTo($viewer, $type);
        }

        // Super admin sees every account: road search is always available.
        return auth()->user()?->role === User::ROLE_ADMIN;
    }

    /** Whether the signed-in person's pages show road numbers at all (for the Jalan filter). */
    public function showsRoadNumbers(): bool
    {
        $viewer = $this->viewerConfig();

        return $viewer !== null
            ? $viewer['show_road_no'] && $viewer['apply_to'] !== []
            : auth()->user()?->role === User::ROLE_ADMIN;
    }

    /* -------------------------------------------------------------- settings */

    /**
     * Setting of the account the signed-in person works for (agent/owner admin and
     * their staff). Null for tenants, owners and the super admin: they see many
     * accounts, so each place uses its own account's setting.
     */
    private function viewerConfig(): ?array
    {
        if (!$this->viewerResolved) {
            $this->viewerResolved = true;
            $account = auth()->check() ? get_effective_user() : null;
            if ($account && in_array($account->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true)) {
                $this->loadConfigs([$account->id]);
                $this->viewerConfig = $this->configs[$account->id];
            }
        }

        return $this->viewerConfig;
    }

    /** The place name setting of one management account, for pages and reports about that account. */
    public function settingsOf(User $manager): array
    {
        $this->loadConfigs([$manager->id]);

        return $this->configs[$manager->id];
    }

    private function configFor(Property|Unit|Room $place): array
    {
        if (($viewer = $this->viewerConfig()) !== null) {
            return $viewer;
        }

        if (!$this->anyAccountShowsRoads()) {
            return self::normalize(null);
        }

        $key = implode('|', $this->resolver->participantsOf($place));
        if (!array_key_exists($key, $this->managerIds)) {
            $this->prime([$place]);
        }
        $managerId = $this->managerIds[$key] ?? null;

        return $managerId ? ($this->configs[$managerId] ?? self::normalize(null)) : self::normalize(null);
    }

    /** Skip per-place lookups when no account has road numbers turned on (the default). */
    private function anyAccountShowsRoads(): bool
    {
        if (!array_key_exists('any', $this->schema)) {
            $this->schema['any'] = self::hasSettingsTable() && Setting::where('key', self::SETTING_KEY)->where('is_active', true)->get(['value'])
                ->contains(fn ($setting) => self::normalize($setting->value)['show_road_no']);
        }

        return $this->schema['any'];
    }

    private function appliesTo(array $config, string $type): bool
    {
        return $config['show_road_no'] && in_array($type, $config['apply_to'], true);
    }

    private function loadConfigs(array $managerIds): void
    {
        $missing = array_values(array_diff($managerIds, array_keys($this->configs)));
        if (!$missing) {
            return;
        }

        $stored = self::hasSettingsTable()
            ? Setting::whereIn('user_id', $missing)->where('key', self::SETTING_KEY)->get()->keyBy('user_id')
            : collect();
        foreach ($missing as $id) {
            $setting = $stored->get($id);
            $this->configs[$id] = self::normalize($setting && $setting->is_active ? $setting->value : null);
        }
    }
}
