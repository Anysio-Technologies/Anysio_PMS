<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Reports\Topics\{InvoicesTopic, LeasesTopic, MaintenanceTopic, PaymentsTopic, Topic, UnitsTopic};

/** Every topic a report can be about. Add a class here to offer a new one. */
class Topics
{
    private const CLASSES = [InvoicesTopic::class, PaymentsTopic::class, LeasesTopic::class, UnitsTopic::class, MaintenanceTopic::class];

    /** @var array<string, Topic>|null */
    private ?array $topics = null;

    /** @return array<string, Topic> */
    public function all(): array
    {
        return $this->topics ??= collect(self::CLASSES)->map(fn (string $class) => app($class))->keyBy(fn (Topic $topic) => $topic->code())->all();
    }

    public function find(?string $code): ?Topic
    {
        return $this->all()[$code] ?? null;
    }

    /** @return array<string, Topic> the topics the signed-in person may use */
    public function allowed(): array
    {
        return array_filter($this->all(), fn (Topic $topic) => $topic->allowed());
    }

    /** What the Create and Edit page needs: codes and labels, nothing about where the data is kept. */
    public function forForm(User $manager): array
    {
        return array_values(array_map(fn (Topic $topic) => [
            'code' => $topic->code(),
            'name' => $topic->name(),
            'rowLabel' => $topic->rowLabel(),
            'countLabel' => 'Number of '.$topic->rowsName(),
            'start' => $topic->start(),
            'fields' => array_values(array_map(fn (Field $field) => [
                'code' => $field->code, 'label' => $field->label, 'short' => $field->shortLabel(), 'type' => $field->type,
                'section' => $field->section, 'groups' => $field->canGroup(),
            ], $topic->allowedFields($manager))),
        ], $this->allowed()));
    }
}
