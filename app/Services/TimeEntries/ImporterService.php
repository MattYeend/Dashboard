<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\Log;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Handles CSV import of time entries for the importing user, including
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
        'timeable_type',
        'timeable_id',
        'entry_date',
        'duration_minutes',
    ];

    /**
     * Column headers that may be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [
        'description',
        'is_billable',
    ];

    /**
     * Values accepted in the is_billable column.
     *
     * @var array<int, string>
     */
    private const BOOLEAN_VALUES = ['0', '1', 'true', 'false', 'yes', 'no'];

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly DataPreparationService $dataPreparation,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimeableTypeRegistryService $timeableRegistry,
        protected readonly TimeEntryLimitService $limitService,
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/time_entries';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_TIME_ENTRY;
    }

    /**
     * Persist a single validated row as a new time entry.
     *
     * A row that no longer fits (full day, locked timesheet) is skipped.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        $this->createTimeEntry($data, User::findOrFail($actorId));
    }

    /**
     * Import time entries from an uploaded CSV file.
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

                $timeEntry = $this->createTimeEntry($data, $actor);

                if ($timeEntry === null) {
                    $skipped[] = [
                        'row' => $rowNumber,
                        'reason' => 'The row could not be saved because the day or timesheet changed during the import',
                    ];

                    continue;
                }

                $this->auditLogService->record(
                    Log::ACTION_IMPORT_TIME_ENTRY,
                    $actor,
                    $timeEntry,
                    ['after' => $this->auditLogService->snapshot($timeEntry)],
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
        $row = $this->normaliseRow($data);

        foreach (self::REQUIRED_COLUMNS as $column) {
            if ($row[$column] === null) {
                return "Missing value for '{$column}'";
            }
        }

        if ($this->timeableRegistry->classFor($row['timeable_type']) === null) {
            return 'timeable_type must be one of: '.implode(', ', $this->timeableRegistry->keys());
        }

        if (! $this->isPositiveInteger($row['timeable_id'])) {
            return 'timeable_id must be a positive whole number';
        }

        if (! $this->isValidDate($row['entry_date'])) {
            return 'entry_date must be a valid date in Y-m-d format';
        }

        if (! $this->isPositiveInteger($row['duration_minutes'])) {
            return 'duration_minutes must be a whole number of minutes';
        }

        $minutes = (int) $row['duration_minutes'];

        if ($minutes < TimeEntryLimitService::MIN_MINUTES || $minutes > TimeEntryLimitService::MAX_MINUTES) {
            return sprintf(
                'duration_minutes must be between %d and %d',
                TimeEntryLimitService::MIN_MINUTES,
                TimeEntryLimitService::MAX_MINUTES,
            );
        }

        if ($row['description'] !== null && mb_strlen($row['description']) > 2000) {
            return 'description must not be longer than 2000 characters';
        }

        if ($row['is_billable'] !== null && ! in_array(strtolower($row['is_billable']), self::BOOLEAN_VALUES, true)) {
            return 'is_billable must be one of: '.implode(', ', self::BOOLEAN_VALUES);
        }

        $actor = $actorId !== null ? User::find($actorId) : Auth::user();

        if (! $actor instanceof User) {
            return 'No authenticated user to import time for';
        }

        if (! $this->timeableRegistry->canUse($row['timeable_type'], (int) $row['timeable_id'], $actor)) {
            return 'The work item does not exist or you cannot log time against it';
        }

        $date = $this->dataPreparation->normaliseDate($row['entry_date']);

        if ($this->limitService->exceedsDailyLimit($actor->id, $date, $minutes)) {
            return $this->limitService->limitMessage($actor->id, $date);
        }

        if ($this->activeChecker->timesheetIsLocked($this->timesheetLink->forUserAndDate($actor->id, $date))) {
            return 'The timesheet for the week of '.$date.' has been submitted or approved';
        }

        return null;
    }

    /**
     * Create a time entry for the importing user, or return null when the
     * row no longer fits.
     *
     * @param  array<string, mixed>  $data
     */
    private function createTimeEntry(array $data, User $actor): ?TimeEntry
    {
        return DB::transaction(function () use ($data, $actor): ?TimeEntry {
            $row = $this->normaliseRow($data);

            $this->limitService->lockUser($actor->id);

            if (! $this->timeableRegistry->canUse($row['timeable_type'], (int) $row['timeable_id'], $actor)) {
                return null;
            }

            $timeable = $this->timeableRegistry->resolveVisible($row['timeable_type'], (int) $row['timeable_id'], $actor);
            $date = $this->dataPreparation->normaliseDate($row['entry_date']);
            $minutes = (int) $row['duration_minutes'];

            if ($this->limitService->exceedsDailyLimit($actor->id, $date, $minutes)) {
                return null;
            }

            $timesheet = $this->timesheetLink->forUserAndDate($actor->id, $date);

            if ($this->activeChecker->timesheetIsLocked($timesheet)) {
                return null;
            }

            $timeEntry = new TimeEntry([
                'timeable_type' => $timeable->getMorphClass(),
                'timeable_id' => $timeable->getKey(),
                'entry_date' => $date,
                'duration_minutes' => $minutes,
                'description' => $row['description'],
                'is_billable' => $row['is_billable'] === null
                    ? true
                    : $this->dataPreparation->normaliseBoolean($row['is_billable']),
                'created_by' => $actor->id,
            ]);

            $timeEntry->forceFill([
                'user_id' => $actor->id,
                'timesheet_id' => $timesheet?->id,
            ])->save();

            $this->timesheetLink->recalculate($timeEntry->timesheet_id);

            return $timeEntry;
        });
    }

    /**
     * Trim every value and turn empty strings into null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function normaliseRow(array $data): array
    {
        $row = [];

        foreach ([...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS] as $column) {
            $value = $this->dataPreparation->normaliseText($data[$column] ?? null);

            $row[$column] = $column === 'timeable_type' && $value !== null
                ? strtolower($value)
                : $value;
        }

        return $row;
    }

    /**
     * Check a positive whole number that fits comfortably in an integer.
     */
    private function isPositiveInteger(?string $value): bool
    {
        return $value !== null
            && ctype_digit($value)
            && strlen($value) <= 9
            && (int) $value >= 1;
    }

    /**
     * Check a strict Y-m-d date.
     */
    private function isValidDate(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
