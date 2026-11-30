<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Log;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Handles CSV import of milestones into one project, including the
 * preview/commit workflow (via ImportsViaPreview) alongside the one-shot
 * import() method.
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
        'due_date',
    ];

    /**
     * Column headers that may be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [
        'description',
        'position',
    ];

    /**
     * The project the import targets.
     */
    private ?Project $project = null;

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Bind the importer to the project the milestones are imported into.
     *
     * Returns a copy, so the shared instance is never mutated.
     */
    public function forProject(Project $project): static
    {
        $clone = clone $this;
        $clone->project = $project;

        return $clone;
    }

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/milestones';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_MILESTONE;
    }

    /**
     * Persist a single validated row as a new Milestone.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        $this->createMilestone($data, $actorId);
    }

    /**
     * Import milestones from an uploaded CSV file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        UploadedFile $file,
        int $actorId
    ): array {
        $this->project();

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

                $milestone = $this->createMilestone($data, $actorId);

                $this->auditLogService->record(
                    Log::ACTION_IMPORT_MILESTONE,
                    $actor,
                    $milestone,
                    ['after' => $this->auditLogService->snapshot($milestone)],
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
        $project = $this->project();

        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            return "Missing value for 'title'";
        }

        if (mb_strlen($title) > 255) {
            return 'title must be 255 characters or fewer';
        }

        if (mb_strlen((string) ($data['description'] ?? '')) > 5000) {
            return 'description must be 5000 characters or fewer';
        }

        $dueDate = trim((string) ($data['due_date'] ?? ''));

        if ($dueDate === '') {
            return "Missing value for 'due_date'";
        }

        if (! $this->isValidDate($dueDate)) {
            return 'due_date must be a valid date in Y-m-d format';
        }

        if (! $this->activeChecker->dueDateIsWithinProject($project, $dueDate)) {
            return $this->activeChecker->projectWindowMessage($project);
        }

        $position = trim((string) ($data['position'] ?? ''));

        if ($position !== '' && (! ctype_digit($position) || (int) $position > 65535)) {
            return 'position must be a whole number between 0 and 65535';
        }

        return null;
    }

    /**
     * Create a milestone from a validated row. The position defaults to the
     * end of the project's list.
     *
     * @param  array<string, mixed>  $data
     */
    private function createMilestone(array $data, int $actorId): Milestone
    {
        $project = $this->project();
        $position = trim((string) ($data['position'] ?? ''));

        $milestone = new Milestone([
            'title' => trim((string) $data['title']),
            'description' => $this->nullableString($data['description'] ?? null),
            'due_date' => trim((string) $data['due_date']),
            'position' => $position === ''
                ? (int) Milestone::query()->where('project_id', $project->id)->max('position') + 1
                : (int) $position,
            'created_by' => $actorId,
        ]);

        $milestone->forceFill(['project_id' => $project->id])->save();

        return $milestone;
    }

    /**
     * The project the import targets.
     *
     * @throws LogicException
     */
    private function project(): Project
    {
        if ($this->project === null) {
            throw new LogicException('Bind the importer to a project with forProject() first.');
        }

        return $this->project;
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
