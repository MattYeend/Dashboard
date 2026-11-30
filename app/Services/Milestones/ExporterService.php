<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Log;
use App\Models\Milestone;
use App\Models\Project;
use App\Services\AuditLogService;
use DateTimeInterface;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExporterService
{
    /**
     * Columns written to the CSV, in order.
     *
     * @var array<int, string>
     */
    public const COLUMNS = [
        'id',
        'project_id',
        'title',
        'description',
        'due_date',
        'completed_at',
        'position',
        'created_at',
    ];

    /**
     * Inject the required services into the exporter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly FilterService $filterService,
    ) {}

    /**
     * Stream all matching milestones of a project as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(Project $project, array $filters): StreamedResponse
    {
        $query = Milestone::query()->where('project_id', $project->id);

        $trashed = $filters['trashed'] ?? null;

        if ($trashed === 'with') {
            $query->withTrashed();
        } elseif ($trashed === 'only') {
            $query->onlyTrashed();
        }

        $query = $this->filterService->applySearch($query, $filters['search'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_MILESTONE,
            Auth::user(),
            null,
            [
                'project_id' => $project->id,
                'filters' => $filters,
                'count' => (clone $query)->count(),
            ],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($milestones) use ($handle): void {
                foreach ($milestones as $milestone) {
                    $row = array_map(
                        fn (string $column): mixed => $this->sanitiseCell($this->cell($milestone->getAttribute($column))),
                        self::COLUMNS,
                    );

                    fputcsv($handle, $row);
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'milestones-'.$project->code.'-'.now()->format('Y-m-d-His').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * Convert date values to plain strings.
     */
    private function cell(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
    }

    /**
     * Neutralise spreadsheet formula injection by prefixing risky cells.
     */
    private function sanitiseCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }
}
