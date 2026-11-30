<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Log;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Handles CSV import of projects, including the preview/commit workflow
 * (via ImportsViaPreview) alongside the one-shot import() method.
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
        'name',
    ];

    /**
     * Column headers that may be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [
        'description',
        'start_date',
        'due_date',
        'budget_hours',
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
        return 'imports/projects';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_PROJECT;
    }

    /**
     * Persist a single validated row as a new Project.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        $this->createProject($data, $actorId);
    }

    /**
     * Import projects from an uploaded CSV file.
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

                $project = $this->createProject($data, $actorId);

                $this->auditLogService->record(
                    Log::ACTION_IMPORT_PROJECT,
                    $actor,
                    $project,
                    ['after' => $this->auditLogService->snapshot($project)],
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
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            return "Missing value for 'name'";
        }

        if (mb_strlen($name) > 255) {
            return 'name must be 255 characters or fewer';
        }

        if (mb_strlen((string) ($data['description'] ?? '')) > 10000) {
            return 'description must be 10000 characters or fewer';
        }

        $dates = [];

        foreach (['start_date', 'due_date'] as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            if ($value === '') {
                continue;
            }

            if (! $this->isValidDate($value)) {
                return "{$column} must be a valid date in Y-m-d format";
            }

            $dates[$column] = $value;
        }

        if (isset($dates['start_date'], $dates['due_date']) && $dates['due_date'] < $dates['start_date']) {
            return 'due_date must be on or after start_date';
        }

        $hours = trim((string) ($data['budget_hours'] ?? ''));

        if ($hours !== '') {
            if (! is_numeric($hours) || (float) $hours < 0) {
                return 'budget_hours must be a non-negative number';
            }

            if ((float) $hours > 999999.99) {
                return 'budget_hours must be 999999.99 or fewer';
            }
        }

        return null;
    }

    /**
     * Create a project from a validated row. The code is generated by the
     * model, the owner is the importing user and the status is planning.
     *
     * @param  array<string, mixed>  $data
     */
    private function createProject(array $data, int $actorId): Project
    {
        $project = new Project([
            'name' => trim((string) $data['name']),
            'description' => $this->nullableString($data['description'] ?? null),
            'start_date' => $this->nullableString($data['start_date'] ?? null),
            'due_date' => $this->nullableString($data['due_date'] ?? null),
            'budget_hours' => $this->nullableString($data['budget_hours'] ?? null) ?? '0',
            'owner_id' => $actorId,
            'created_by' => $actorId,
        ]);

        $project->forceFill([
            'status_id' => ProjectStatus::idForKey(ProjectStatus::KEY_PLANNING),
        ])->save();

        return $project;
    }

    /**
     * Check a strict Y-m-d date.
     */
    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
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
