<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Models\Log;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Handles CSV import of timesheet statuses, including the preview/commit
 * workflow (via ImportsViaPreview) alongside the one-shot import() method.
 */
class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const REQUIRED_COLUMNS = [
        'title',
    ];

    /**
     * Column headers that may be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [
        'description',
        'background_colour',
        'text_colour',
    ];

    /**
     * Inject the audit log service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
    ) {}

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/timesheet_statuses';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_TIMESHEET_STATUS;
    }

    /**
     * Persist a single validated row as a new TimesheetStatus.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        TimesheetStatus::create($this->attributesFromRow($data, $actorId));
    }

    /**
     * Import timesheet statuses from an uploaded CSV file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        UploadedFile $file,
        int $actorId
    ): array {
        $handle = fopen($file->getRealPath(), 'r');

        $header = fgetcsv($handle);
        $header = array_map(fn (string $column) => strtolower(trim($column)), $header ?: []);

        $missing = array_diff(self::REQUIRED_COLUMNS, $header);

        if (! empty($missing)) {
            fclose($handle);

            return [
                'imported' => 0,
                'skipped' => [[
                    'row' => 0,
                    'reason' => 'Missing required column(s): '.implode(', ', $missing),
                ]],
            ];
        }

        $imported = 0;
        $skipped = [];
        $rowNumber = 1;
        $actor = User::findOrFail($actorId);

        DB::transaction(function () use ($handle, $header, $actor, $actorId, &$imported, &$skipped, &$rowNumber) {
            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;

                if (count($row) !== count($header)) {
                    $skipped[] = [
                        'row' => $rowNumber,
                        'reason' => sprintf(
                            'Expected %d columns but found %d',
                            count($header),
                            count($row),
                        ),
                    ];

                    continue;
                }

                $data = array_combine($header, $row);

                $error = $this->validateRow($data);

                if ($error !== null) {
                    $skipped[] = ['row' => $rowNumber, 'reason' => $error];

                    continue;
                }

                $timesheetStatus = TimesheetStatus::create($this->attributesFromRow($data, $actorId));

                $this->auditLogService->record(
                    Log::ACTION_IMPORT_TIMESHEET_STATUS,
                    $actor,
                    $timesheetStatus,
                    ['after' => $this->auditLogService->snapshot($timesheetStatus)],
                );

                $imported++;
            }
        });

        fclose($handle);

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /**
     * Validate a single row, returning an error string or null if valid.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data): ?string
    {
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            return "Missing value for 'title'";
        }

        if (mb_strlen($title) > 255) {
            return 'title must be 255 characters or fewer';
        }

        if (TimesheetStatus::withTrashed()->where('title', $title)->exists()) {
            return "title '{$title}' already exists";
        }

        $description = (string) ($data['description'] ?? '');

        if (mb_strlen($description) > 5000) {
            return 'description must be 5000 characters or fewer';
        }

        foreach (['background_colour', 'text_colour'] as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            if ($value !== '' && ! preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                return "{$column} must be a hex colour such as #1a202c";
            }
        }

        return null;
    }

    /**
     * Build the model attributes from a validated row. Values are trimmed,
     * empty strings become null and created_by is set.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFromRow(array $data, int $actorId): array
    {
        $attributes = [
            'title' => trim((string) $data['title']),
            'description' => $this->nullableString($data['description'] ?? null),
            'created_by' => $actorId,
        ];

        foreach (['background_colour', 'text_colour'] as $column) {
            $value = $this->nullableString($data[$column] ?? null);

            if ($value !== null) {
                $attributes[$column] = strtolower($value);
            }
        }

        return $attributes;
    }

    /**
     * Trim a CSV value and convert an empty string to null.
     */
    private function nullableString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
