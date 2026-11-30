<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use Illuminate\Support\Carbon;

class DataPreparationService
{
    /**
     * Whitelist of attributes a request may change. System managed fields
     * (project_id, completed_at, workflow timestamps, audit columns) are
     * never accepted here.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'title',
        'description',
        'due_date',
        'position',
        'meta',
    ];

    /**
     * Prepare milestone data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        return [
            'title' => trim((string) $data['title']),
            'description' => $this->nullableString($data['description'] ?? null),
            'due_date' => Carbon::parse((string) $data['due_date'])->toDateString(),
            'position' => $this->nullableInt($data['position'] ?? null),
            'meta' => $data['meta'] ?? null,
        ];
    }

    /**
     * Prepare milestone data for update.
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
                'title' => trim((string) $data['title']),
                'description' => $this->nullableString($data['description']),
                'due_date' => Carbon::parse((string) $data['due_date'])->toDateString(),
                'position' => $this->nullableInt($data['position']),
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
}
