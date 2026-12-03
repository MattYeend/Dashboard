<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class DataPreparationService
{
    /**
     * Whitelist of attributes a request may change. System managed fields
     * (user, status, totals, workflow timestamps, audit columns) are never
     * accepted here.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'week_start',
        'meta',
    ];

    /**
     * Prepare timesheet data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        return [
            'week_start' => $this->normaliseWeekStart($data['week_start']),
            'meta' => $data['meta'] ?? null,
        ];
    }

    /**
     * Prepare timesheet data for update.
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
                'week_start' => $this->normaliseWeekStart($data['week_start']),
                default => $data[$field],
            };
        }

        return $payload;
    }

    /**
     * Normalise any date to the Monday of its week, as a Y-m-d string.
     */
    public function normaliseWeekStart(mixed $value): string
    {
        return CarbonImmutable::parse((string) $value)
            ->startOfWeek(CarbonInterface::MONDAY)
            ->toDateString();
    }
}
