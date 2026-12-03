<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Log;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Handles CSV import of draft timesheets for the importing user, including
 * the preview/commit workflow (via ImportsViaPreview) alongside the
 * one-shot import() method.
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
        'week_start',
    ];

    /**
     * Column headers that may be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [];

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly DataPreparationService $dataPreparation,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/timesheets';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_TIMESHEET;
    }

    /**
     * Persist a single validated row as a new draft Timesheet.
     *
     * A week that already exists is skipped.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        $weekStart = $this->dataPreparation->normaliseWeekStart($data['week_start']);

        if ($this->activeChecker->weekIsTaken($actorId, $weekStart)) {
            return;
        }

        $this->createTimesheet($weekStart, $actorId);
    }

    /**
     * Import timesheets from an uploaded CSV file.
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

                $error = $this->validateRow($data, $actorId);

                if ($error !== null) {
                    $skipped[] = ['row' => $rowNumber, 'reason' => $error];

                    continue;
                }

                $timesheet = $this->createTimesheet(
                    $this->dataPreparation->normaliseWeekStart($data['week_start']),
                    $actorId
                );

                $this->auditLogService->record(
                    Log::ACTION_IMPORT_TIMESHEET,
                    $actor,
                    $timesheet,
                    ['after' => $this->auditLogService->snapshot($timesheet)],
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
    protected function validateRow(array $data, ?int $actorId = null): ?string
    {
        $weekStart = trim((string) ($data['week_start'] ?? ''));

        if ($weekStart === '') {
            return "Missing value for 'week_start'";
        }

        if (! $this->isValidDate($weekStart)) {
            return 'week_start must be a valid date in Y-m-d format';
        }

        $actorId ??= Auth::id() === null ? null : (int) Auth::id();
        $normalised = $this->dataPreparation->normaliseWeekStart($weekStart);

        if ($actorId !== null && $this->activeChecker->weekIsTaken($actorId, $normalised)) {
            return "A timesheet already exists for the week starting {$normalised}";
        }

        return null;
    }

    /**
     * Create a draft timesheet for the importing user.
     */
    private function createTimesheet(string $weekStart, int $actorId): Timesheet
    {
        $timesheet = new Timesheet([
            'week_start' => $weekStart,
            'created_by' => $actorId,
        ]);

        $timesheet->forceFill([
            'user_id' => $actorId,
            'status_id' => TimesheetStatus::idForKey(TimesheetStatus::KEY_DRAFT),
            'total_minutes' => 0,
        ])->save();

        return $timesheet;
    }

    /**
     * Check a strict Y-m-d date.
     */
    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
