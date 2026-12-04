<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Model;

class FormatterService
{
    /**
     * Attributes tried, in order, when labelling a work item.
     *
     * @var array<int, string>
     */
    private const LABEL_ATTRIBUTES = ['title', 'name', 'subject'];

    /**
     * Inject the required services into the formatter service.
     */
    public function __construct(
        protected readonly TimeableTypeRegistryService $timeableRegistry,
    ) {}

    /**
     * Shape a time entry for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(TimeEntry $timeEntry): array
    {
        return [
            'id' => $timeEntry->id,
            'user_id' => $timeEntry->user_id,
            'timesheet_id' => $timeEntry->timesheet_id,
            'timeable_type' => $this->timeableRegistry->keyFor($timeEntry->timeable_type),
            'timeable_id' => $timeEntry->timeable_id,
            'entry_date' => $timeEntry->entry_date->format('Y-m-d'),
            'duration_minutes' => $timeEntry->duration_minutes,
            'duration_hours' => round($timeEntry->duration_minutes / 60, 2),
            'description' => $timeEntry->description,
            'is_billable' => $timeEntry->is_billable,
            'started_at' => $timeEntry->started_at?->format('Y-m-d\TH:i'),
            'ended_at' => $timeEntry->ended_at?->format('Y-m-d\TH:i'),
            'meta' => $timeEntry->meta,
            'created_at' => $timeEntry->created_at,
            'updated_at' => $timeEntry->updated_at,
            'deleted_at' => $timeEntry->deleted_at,
            'restored_at' => $timeEntry->restored_at,
            'user' => $timeEntry->user ? ['id' => $timeEntry->user->id, 'name' => $timeEntry->user->name] : null,
            'timesheet' => $timeEntry->timesheet ? [
                'id' => $timeEntry->timesheet->id,
                'week_start' => $timeEntry->timesheet->week_start->format('Y-m-d'),
            ] : null,
            'timeable' => $this->timeable($timeEntry),
            'creator' => $timeEntry->creator ? ['id' => $timeEntry->creator->id, 'name' => $timeEntry->creator->name] : null,
            'updater' => $timeEntry->updater ? ['id' => $timeEntry->updater->id, 'name' => $timeEntry->updater->name] : null,
            'deleter' => $timeEntry->deleter ? ['id' => $timeEntry->deleter->id, 'name' => $timeEntry->deleter->name] : null,
            'restorer' => $timeEntry->restorer ? ['id' => $timeEntry->restorer->id, 'name' => $timeEntry->restorer->name] : null,
        ];
    }

    /**
     * The work item's id and label.
     *
     * @return array{id: int|string, label: string|null}|null
     */
    private function timeable(TimeEntry $timeEntry): ?array
    {
        $timeable = $timeEntry->timeable;

        if (! $timeable instanceof Model) {
            return null;
        }

        return [
            'id' => $timeable->getKey(),
            'label' => $this->label($timeable),
        ];
    }

    /**
     * Read a label from attributes that exist, never from missing ones.
     */
    private function label(Model $timeable): ?string
    {
        $attributes = $timeable->getAttributes();

        foreach (self::LABEL_ATTRIBUTES as $attribute) {
            $value = $attributes[$attribute] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
