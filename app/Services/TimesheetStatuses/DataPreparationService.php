<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

class DataPreparationService
{
    private const DEFAULT_BACKGROUND_COLOUR = '#e2e8f0';

    private const DEFAULT_TEXT_COLOUR = '#1a202c';

    /**
     * Whitelist of attributes a request may change. System managed fields
     * (system_key, organisation_id, audit columns and workflow timestamps)
     * are never accepted here.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'title',
        'description',
        'background_colour',
        'text_colour',
        'meta',
    ];

    /**
     * Prepare timesheet status data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        return [
            'title' => trim((string) $data['title']),
            'description' => $this->nullableString($data['description'] ?? null),
            'background_colour' => $this->colour($data['background_colour'] ?? null, self::DEFAULT_BACKGROUND_COLOUR),
            'text_colour' => $this->colour($data['text_colour'] ?? null, self::DEFAULT_TEXT_COLOUR),
            'meta' => $data['meta'] ?? null,
        ];
    }

    /**
     * Prepare timesheet status data for update.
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
                'background_colour' => $this->colour($data['background_colour'], self::DEFAULT_BACKGROUND_COLOUR),
                'text_colour' => $this->colour($data['text_colour'], self::DEFAULT_TEXT_COLOUR),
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
     * Normalise a hex colour to lower case, falling back to a default.
     */
    private function colour(mixed $value, string $default): string
    {
        $value = $value === null ? '' : strtolower(trim((string) $value));

        return $value === '' ? $default : $value;
    }
}
