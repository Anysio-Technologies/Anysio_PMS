<?php

namespace App\Services;

use App\Models\{DocumentTemplate, Room, Unit, User};
use App\Traits\RoleBasedDataTrait;

/**
 * "Use of Premises" (Settings > Lease > Agreement Fields).
 * The account picks the unit floors and unit types that use it, for example floor G for shop lots.
 * A place uses it when its unit matches every list that has a choice (an empty list means any).
 * Nothing chosen in either list = turned off for every place.
 * Agreement templates that print the premises_use variable are offered, and the field is shown,
 * only for places that use it. Rooms follow their unit; whole properties never use it.
 */
class PremisesUseService
{
    use RoleBasedDataTrait;

    public const KEY = 'lease_agreement_config';
    public const VARIABLE = 'premises_use';

    public function __construct(
        private SettingService $settings,
        private DocumentTemplateService $templates,
    ) {}

    /** @return array{floors: string[], unit_types: string[], template_id: ?string} */
    public function rule(User|string|null $user = null): array
    {
        return self::normalize(data_get($this->settings->getEffectiveSettings($user), self::KEY.'.value'));
    }

    /** @return array{floors: string[], unit_types: string[], template_id: ?string} */
    public static function normalize(mixed $value): array
    {
        $clean = fn ($list, bool $upper) => collect(is_array($list) ? $list : [])
            ->filter(fn ($item) => is_scalar($item))
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->map(fn ($item) => $upper ? mb_strtoupper($item) : $item)
            ->unique()->values()->all();

        return [
            'floors' => $clean(data_get($value, 'premises_use_floors'), true),
            'unit_types' => $clean(data_get($value, 'premises_use_unit_types'), false),
            // First version id of the agreement template family to pick for matching places (null = staff choose).
            'template_id' => filled(data_get($value, 'premises_use_template_id')) ? (string) data_get($value, 'premises_use_template_id') : null,
        ];
    }

    public static function enabled(array $rule): bool
    {
        return !empty($rule['floors']) || !empty($rule['unit_types']);
    }

    public static function placeMatches(mixed $place, array $rule): bool
    {
        $unit = match (true) {
            $place instanceof Unit => $place,
            $place instanceof Room => $place->unit,
            default => null,
        };
        if (!$unit || !self::enabled($rule)) {
            return false;
        }

        $floorMatches = empty($rule['floors']) || in_array(mb_strtoupper(trim((string) $unit->floor)), $rule['floors'], true);
        $typeMatches = empty($rule['unit_types']) || in_array(trim((string) $unit->type), $rule['unit_types'], true);

        return $floorMatches && $typeMatches;
    }

    public function templateUsesIt(?DocumentTemplate $template): bool
    {
        return $template !== null
            && in_array(self::VARIABLE, $this->templates->extractVariableNames((string) $template->html_template), true);
    }

    /** The template family id saved in the setting: the first version's id. */
    public static function familyId(DocumentTemplate $template): string
    {
        return (string) ($template->parent_id ?: $template->id);
    }

    /** The active version, among the given templates, of the template chosen in the setting. */
    public static function defaultTemplateId(array $rule, iterable $templates): ?string
    {
        if (!$rule['template_id'] || !self::enabled($rule)) {
            return null;
        }
        foreach ($templates as $template) {
            if (self::familyId($template) === $rule['template_id']) {
                return (string) $template->id;
            }
        }

        return null;
    }

    /** Active agreement templates the account may use (its own and, for an agent, its owners'). */
    public function agreementTemplates()
    {
        return $this->applyOwnershipFilter(
            DocumentTemplate::query()->where('category', 'agreement')->where('status', 'active'),
            auth()->user(),
            'user_id'
        )->with('user:id,name')->orderBy('title')->get();
    }

    /** Floors and unit types of the account's units, for the setting's select boxes. */
    public function options(): array
    {
        $units = $this->getAuthorizedUnits();
        $distinct = fn (string $column) => (clone $units)->whereNotNull($column)->distinct()->pluck($column)
            ->map(fn ($value) => trim((string) $value))->filter(fn ($value) => $value !== '');

        return [
            'floors' => $distinct('floor')->map(fn ($floor) => mb_strtoupper($floor))->unique()->sort(SORT_NATURAL)->values()->all(),
            'unit_types' => $distinct('type')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'templates' => $this->agreementTemplates()->map(fn (DocumentTemplate $template) => [
                'value' => self::familyId($template),
                'label' => $template->title.' (v'.$template->version.')'.($template->user ? ' - '.$template->user->name : ''),
            ])->values()->all(),
        ];
    }
}
