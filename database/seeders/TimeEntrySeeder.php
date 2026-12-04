<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class TimeEntrySeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Descriptions for Monday to Friday, in order.
     *
     * @var array<int, string>
     */
    private const DESCRIPTIONS = [
        'Weekly planning and backlog review',
        'Customer call and follow-up notes',
        'Implementation and code review',
        'Testing and bug fixing',
        'Documentation and handover notes',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->seedForOrganisation($this->defaultOrganisation());
    }

    /**
     * Seed the sample time entries for the given organisation.
     */
    public function seedForOrganisation(Organisation $organisation): void
    {
        $userIds = User::query()->orderBy('id')->limit(2)->pluck('id')->values();

        if ($userIds->isEmpty()) {
            $this->command?->warn('No users found, skipping time entry seeding...');

            return;
        }

        $timeables = $this->timeables($organisation);

        if ($timeables->isEmpty()) {
            $this->command?->warn('No projects, tasks or tickets found, skipping time entry seeding...');

            return;
        }

        foreach ($this->weeks() as $week) {
            $ownerId = $userIds->get($week['owner']);

            if ($ownerId === null) {
                continue;
            }

            $timesheet = Timesheet::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->where('user_id', $ownerId)
                ->where('week_start', $week['week_start'])
                ->first();

            if ($timesheet === null) {
                continue;
            }

            $created = false;

            foreach (self::DESCRIPTIONS as $offset => $description) {
                $created = $this->seedEntry(
                    $organisation,
                    $timesheet,
                    $ownerId,
                    $timeables->get(($week['owner'] + $offset) % $timeables->count()),
                    CarbonImmutable::parse($week['week_start'])->addDays($offset)->toDateString(),
                    $week['minutes_per_day'],
                    $description,
                    $offset !== 4,
                ) || $created;
            }

            if ($created) {
                $this->recalculateTotal($organisation, $timesheet);
            }
        }
    }

    /**
     * Create one entry unless it already exists. Returns true when it was created.
     */
    private function seedEntry(
        Organisation $organisation,
        Timesheet $timesheet,
        int $ownerId,
        Model $timeable,
        string $date,
        int $minutes,
        string $description,
        bool $billable,
    ): bool {
        $exists = TimeEntry::withoutGlobalScope('organisation')
            ->withTrashed()
            ->where('organisation_id', $organisation->id)
            ->where('user_id', $ownerId)
            ->where('entry_date', $date)
            ->where('timeable_type', $timeable->getMorphClass())
            ->where('timeable_id', $timeable->getKey())
            ->exists();

        if ($exists) {
            return false;
        }

        $entry = new TimeEntry([
            'timeable_type' => $timeable->getMorphClass(),
            'timeable_id' => $timeable->getKey(),
            'entry_date' => $date,
            'duration_minutes' => $minutes,
            'description' => $description,
            'is_billable' => $billable,
            'created_by' => $ownerId,
        ]);

        $entry->forceFill([
            'organisation_id' => $organisation->id,
            'user_id' => $ownerId,
            'timesheet_id' => $timesheet->id,
        ])->save();

        return true;
    }

    /**
     * Set the timesheet total to the sum of its entries.
     */
    private function recalculateTotal(Organisation $organisation, Timesheet $timesheet): void
    {
        $total = (int) TimeEntry::withoutGlobalScope('organisation')
            ->where('organisation_id', $organisation->id)
            ->where('timesheet_id', $timesheet->id)
            ->sum('duration_minutes');

        Timesheet::withoutGlobalScope('organisation')
            ->whereKey($timesheet->id)
            ->update(['total_minutes' => $total]);
    }

    /**
     * The first project, task and ticket of the organisation.
     *
     * @return Collection<int, Model>
     */
    private function timeables(Organisation $organisation): Collection
    {
        /** @var Collection<int, Model|null> $candidates */
        $candidates = collect([
            Project::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->orderBy('id')
                ->first(),
            Task::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->orderBy('id')
                ->first(),
            Ticket::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->orderBy('id')
                ->first(),
        ]);

        /** @var Collection<int, Model> $timeables */
        $timeables = $candidates->filter()->values();

        return $timeables;
    }

    /**
     * The weeks to seed. These match the timesheets in TimesheetSeeder, and
     * five days of minutes_per_day add up to that timesheet's total_minutes.
     * owner is the position of the user in the list of the first two users by id.
     *
     * @return array<int, array{owner: int, week_start: string, minutes_per_day: int}>
     */
    private function weeks(): array
    {
        return [
            ['owner' => 0, 'week_start' => '2026-11-02', 'minutes_per_day' => 450],
            ['owner' => 0, 'week_start' => '2026-11-09', 'minutes_per_day' => 480],
            ['owner' => 0, 'week_start' => '2026-11-16', 'minutes_per_day' => 360],
            ['owner' => 0, 'week_start' => '2026-11-23', 'minutes_per_day' => 465],
            ['owner' => 1, 'week_start' => '2026-11-23', 'minutes_per_day' => 480],
        ];
    }
}
