<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Reports\Topics\Topic;

/** The answers a choice filter offers: a fixed list, or the values the company itself uses. */
class ChoiceLists
{
    private const LIMIT = 500;

    /** @var array<string, array<int, string>> */
    private array $lists = [];

    /** @return array<int, string> */
    public function of(Field $field, User $manager, Topic $topic): array
    {
        return $field->choices ?? $this->lists["{$manager->id}|{$topic->code()}|{$field->code}"] ??= $topic->query($manager)
            ->selectRaw("{$field->sql} as v")->distinct()->orderBy('v')->limit(self::LIMIT)->pluck('v')
            ->filter(fn ($value) => filled($value))->map(fn ($value) => (string) $value)->unique(fn ($value) => mb_strtolower($value))->values()->all();
    }

    /** @return array<string, array<int, string>> field code => answers, for the fields the signed-in person may see */
    public function forTopic(Topic $topic, User $manager): array
    {
        return collect($topic->allowedFields($manager))->filter(fn (Field $field) => $field->type === Field::CHOICE)
            ->map(fn (Field $field) => $this->of($field, $manager, $topic))->all();
    }
}
