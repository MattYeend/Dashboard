<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use Carbon\CarbonImmutable;

class DataPreparationService
{
    /**
     * Whitelist of attributes a request may change. System managed fields
     * (user, timesheet, organisation, audit columns) are never accepted here.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'timeable_type',
        'timeable_id',
        'entry_date',
        'duration_minutes',
        'description',
        'is_billable',
        'meta',
    ];

    /**
     * Prepare time entry data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        return [
            'timeable_type' => strtolower(trim((string) $data['timeable_type'])),
            'timeable_id' => (int) $data['timeable_id'],
            'entry_date' => $this->normaliseDate($data['entry_date']),
            'duration_minutes' => (int) $data['duration_minutes'],
            'description' => $this->normaliseText($data['description'] ?? null),
            'is_billable' => $this->normaliseBoolean($data['is_billable'] ?? true),
            'meta' => $data['meta'] ?? null,
        ];
    }

    /**
     * Prepare time entry data for update.
     *
     * Only whitelisted keys that are present in the request are returned,
     * so omitted fields are never cleared.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForUpdate(array $data): array
    {
        $payload = [];

        foreach (self::UPDATABLE as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $payload[$field] = match ($field) {
                'timeable_type' => strtolower(trim((string) $data['timeable_type'])),
                'timeable_id' => (int) $data['timeable_id'],
                'entry_date' => $this->normaliseDate($data['entry_date']),
                'duration_minutes' => (int) $data['duration_minutes'],
                'description' => $this->normaliseText($data['description']),
                'is_billable' => $this->normaliseBoolean($data['is_billable']),
                default => $data[$field],
            };
        }

        return $payload;
    }

    /**
     * Normalise any date to a Y-m-d string.
     */
    public function normaliseDate(mixed $value): string
    {
        return CarbonImmutable::parse((string) $value)->toDateString();
    }

    /**
     * Trim text and turn an empty string into null.
     */
    public function normaliseText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * Read a boolean from a request or CSV value (true, 1, yes and on are true).
     */
    public function normaliseBoolean(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
