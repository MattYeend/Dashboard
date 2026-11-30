<?php

declare(strict_types=1);

namespace App\Services\Projects;

use Illuminate\Support\Carbon;

class DataPreparationService
{
    /**
     * Whitelist of attributes a request may change. System managed fields
     * (code, status, workflow timestamps, audit columns) are never accepted here.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'name',
        'description',
        'owner_id',
        'company_id',
        'start_date',
        'due_date',
        'budget_hours',
        'meta',
    ];

    /**
     * Prepare project data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        return [
            'name' => trim((string) $data['name']),
            'description' => $this->nullableString($data['description'] ?? null),
            'owner_id' => $this->nullableInt($data['owner_id'] ?? null),
            'company_id' => $this->nullableInt($data['company_id'] ?? null),
            'start_date' => $this->date($data['start_date'] ?? null),
            'due_date' => $this->date($data['due_date'] ?? null),
            'budget_hours' => $this->budget($data['budget_hours'] ?? null),
            'meta' => $data['meta'] ?? null,
        ];
    }

    /**
     * Prepare project data for update.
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
                'name' => trim((string) $data['name']),
                'description' => $this->nullableString($data['description']),
                'owner_id' => $this->nullableInt($data['owner_id']),
                'company_id' => $this->nullableInt($data['company_id']),
                'start_date' => $this->date($data['start_date']),
                'due_date' => $this->date($data['due_date']),
                'budget_hours' => $this->budget($data['budget_hours']),
                default => $data[$field],
            };
        }

        return $payload;
    }

    /**
     * Trim a string and convert an empty value to null.
     */
    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Cast a value to a nullable integer.
     */
    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Normalise a date to Y-m-d, or null when empty.
     */
    private function date(mixed $value): ?string
    {
        return $value === null || $value === ''
            ? null
            : Carbon::parse((string) $value)->toDateString();
    }

    /**
     * Normalise an hours budget, defaulting to zero.
     */
    private function budget(mixed $value): string
    {
        return $value === null || $value === '' ? '0' : (string) $value;
    }
}
