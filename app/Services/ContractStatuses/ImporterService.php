<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
use App\Models\Log;
use App\Services\Concerns\ImportsViaPreview;

/**
 * Handles the CSV preview and commit workflow for contract statuses.
 * Imported statuses are always custom statuses, never system statuses.
 */
class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    public const REQUIRED_COLUMNS = ['title'];

    /**
     * Column headers that are read when present. Anything else is ignored.
     *
     * @var array<int, string>
     */
    public const OPTIONAL_COLUMNS = [
        'description', 
        'background_colour', 
        'text_colour'
        ];

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/contract-statuses';
    }

    /**
     * The audit action for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_CONTRACT_STATUS;
    }

    /**
     * Validate a single row, returning an error string or null if valid.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data): ?string
    {
        $attributes = $this->attributesFromRow($data);
        $title = (string) $attributes['title'];

        if ($title === '') {
            return "Missing value for 'title'";
        }

        if (mb_strlen($title) > 255) {
            return 'title may not exceed 255 characters';
        }

        if (ContractStatus::withTrashed()->where('title', $title)->exists()) {
            return "A contract status titled '{$title}' already exists";
        }

        if (mb_strlen((string) $attributes['description']) > 5000) {
            return 'description may not exceed 5000 characters';
        }

        foreach (['background_colour', 'text_colour'] as $column) {
            if (preg_match('/^#[0-9a-f]{6}\z/D', (string) $attributes[$column]) !== 1) {
                return "{$column} must be a hex value such as #e2e8f0";
            }
        }

        return null;
    }

    /**
     * Persist a single validated row. The trait writes the audit log entry.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(
        array $data, 
        int $actorId, 
        array $context = []
        ): void
    {
        (new ContractStatus)->forceFill([
            ...$this->attributesFromRow($data),
            'created_by' => $actorId,
        ])->save();
    }

    /**
     * Trim the allowed columns and apply the defaults.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFromRow(array $data): array
    {
        $values = [];

        foreach ([...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS] as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            // Undo the exporter's formula guard so values round trip.
            if (preg_match("/^'[=+\\-@]/", $value) === 1) {
                $value = substr($value, 1);
            }

            $values[$column] = $value;
        }

        return [
            'title' => $values['title'],
            'description' => $values['description'] === '' ? null : $values['description'],
            'background_colour' => strtolower($values['background_colour'] ?: '#e2e8f0'),
            'text_colour' => strtolower($values['text_colour'] ?: '#1a202c'),
        ];
    }
}