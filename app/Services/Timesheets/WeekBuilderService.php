<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\TimeEntry;
use App\Services\TimeEntries\TimeableTypeRegistryService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class WeekBuilderService
{
    /**
     * Inject the required services into the week builder service.
     */
    public function __construct(
        protected readonly TimeableTypeRegistryService $timeableRegistry,
    ) {}

    /**
     * The Monday of the week for a "Y-m-d" date, or of the current week when
     * no date is given. An impossible or out of range date is a 404.
     */
    public function weekStart(?string $date = null): CarbonImmutable
    {
        if ($date === null) {
            return CarbonImmutable::today()->startOfWeek(CarbonInterface::MONDAY);
        }

        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);

        abort_if(
            $parsed === false
                || $parsed->format('Y-m-d') !== $date
                || $date < '2000-01-01'
                || $date > '2100-12-31',
            404
        );

        return CarbonImmutable::parse($date)->startOfWeek(CarbonInterface::MONDAY);
    }

    /**
     * The seven dates of the week, Monday first.
     *
     * @return array<int, string>
     */
    public function days(CarbonImmutable $weekStart): array
    {
        return array_map(
            fn (int $offset): string => $weekStart->addDays($offset)->toDateString(),
            range(0, 6)
        );
    }

    /**
     * The user's active entries dated within the week.
     *
     * Selected by user and date rather than timesheet_id, so time logged
     * before the timesheet existed is still shown.
     *
     * @return Collection<int, TimeEntry>
     */
    public function entries(int $userId, CarbonImmutable $weekStart): Collection
    {
        return TimeEntry::query()
            ->with('timeable')
            ->where('user_id', $userId)
            ->where('entry_date', '>=', $weekStart->toDateString())
            ->where('entry_date', '<', $weekStart->addDays(7)->toDateString())
            ->orderBy('id')
            ->get();
    }

    /**
     * Group the week's entries into one row per work item. All totals are
     * calculated here, on the server.
     *
     * @return array{
     *     days: array<int, string>,
     *     rows: array<int, array{type: string|null, id: int, label: string, cells: array<string, int>, multiple_entry_dates: array<int, string>}>,
     *     day_totals: array<string, int>,
     *     total_minutes: int
     * }
     */
    public function build(?int $userId, CarbonImmutable $weekStart): array
    {
        $days = $this->days($weekStart);
        $dayTotals = array_fill_keys($days, 0);
        $entries = $userId === null ? [] : $this->entries($userId, $weekStart);
        $rows = [];
        $counts = [];

        foreach ($entries as $entry) {
            $key = $entry->timeable_type.':'.$entry->timeable_id;
            $date = $entry->entry_date->toDateString();

            $rows[$key] ??= [
                'type' => $this->timeableRegistry->keyFor($entry->timeable_type),
                'id' => $entry->timeable_id,
                'label' => $this->label($entry->timeable),
                'cells' => array_fill_keys($days, 0),
                'multiple_entry_dates' => [],
            ];

            $rows[$key]['cells'][$date] += $entry->duration_minutes;
            $dayTotals[$date] += $entry->duration_minutes;
            $counts[$key][$date] = ($counts[$key][$date] ?? 0) + 1;

            if ($counts[$key][$date] === 2) {
                $rows[$key]['multiple_entry_dates'][] = $date;
            }
        }

        return [
            'days' => $days,
            'rows' => array_values($rows),
            'day_totals' => $dayTotals,
            'total_minutes' => array_sum($dayTotals),
        ];
    }

    /**
     * Read a label from attributes that exist, never from missing ones.
     */
    private function label(?Model $timeable): string
    {
        $attributes = $timeable?->getAttributes() ?? [];

        return (string) ($attributes['title'] ?? $attributes['name'] ?? 'Removed item');
    }
}
