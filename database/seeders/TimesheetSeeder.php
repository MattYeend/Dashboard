<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

class TimesheetSeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->seedForOrganisation($this->defaultOrganisation());
    }

    /**
     * Seed the sample timesheets for the given organisation.
     */
    public function seedForOrganisation(Organisation $organisation): void
    {
        $userIds = User::query()->orderBy('id')->limit(2)->pluck('id')->values();

        if ($userIds->isEmpty()) {
            $this->command?->warn('No users found, skipping timesheet seeding...');

            return;
        }

        $statuses = TimesheetStatus::withoutGlobalScope('organisation')
            ->where('organisation_id', $organisation->id)
            ->whereNotNull('system_key')
            ->pluck('id', 'system_key');

        if ($statuses->isEmpty()) {
            $this->command?->warn('No timesheet statuses found, skipping timesheet seeding...');

            return;
        }

        $approverId = $userIds->get(1) ?? $userIds->get(0);

        foreach ($this->rows() as $row) {
            $ownerId = $userIds->get($row['owner']);
            $statusId = $statuses->get($row['status_key']);

            if ($ownerId === null || $statusId === null) {
                continue;
            }

            $exists = Timesheet::withoutGlobalScope('organisation')
                ->withTrashed()
                ->where('organisation_id', $organisation->id)
                ->where('user_id', $ownerId)
                ->where('week_start', $row['week_start'])
                ->exists();

            if ($exists) {
                continue;
            }

            $timesheet = new Timesheet([
                'week_start' => $row['week_start'],
                'created_by' => $ownerId,
            ]);

            $timesheet->forceFill([
                'organisation_id' => $organisation->id,
                'user_id' => $ownerId,
                'status_id' => $statusId,
                'total_minutes' => $row['total_minutes'],
                'submitted_at' => $row['submitted_at'] ?? null,
                'approved_at' => $row['approved_at'] ?? null,
                'approved_by' => isset($row['approved_at']) ? $approverId : null,
                'rejected_at' => $row['rejected_at'] ?? null,
                'rejection_reason' => $row['rejection_reason'] ?? null,
            ])->save();
        }
    }

    /**
     * The timesheets to seed. Every week_start is a Monday. owner is the
     * position of the user in the list of the first two users by id.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return [
            [
                'owner' => 0,
                'week_start' => '2026-11-02',
                'status_key' => TimesheetStatus::KEY_APPROVED,
                'total_minutes' => 2250,
                'submitted_at' => '2026-11-06 16:45:00',
                'approved_at' => '2026-11-09 09:10:00',
            ],
            [
                'owner' => 0,
                'week_start' => '2026-11-09',
                'status_key' => TimesheetStatus::KEY_APPROVED,
                'total_minutes' => 2400,
                'submitted_at' => '2026-11-13 17:05:00',
                'approved_at' => '2026-11-16 09:20:00',
            ],
            [
                'owner' => 0,
                'week_start' => '2026-11-16',
                'status_key' => TimesheetStatus::KEY_REJECTED,
                'total_minutes' => 1800,
                'submitted_at' => '2026-11-20 16:30:00',
                'rejected_at' => '2026-11-23 10:00:00',
                'rejection_reason' => 'Wednesday and Thursday do not match the project records. Please correct them and resubmit.',
            ],
            [
                'owner' => 0,
                'week_start' => '2026-11-23',
                'status_key' => TimesheetStatus::KEY_SUBMITTED,
                'total_minutes' => 2325,
                'submitted_at' => '2026-11-27 17:15:00',
            ],
            [
                'owner' => 0,
                'week_start' => '2026-11-30',
                'status_key' => TimesheetStatus::KEY_DRAFT,
                'total_minutes' => 0,
            ],
            [
                'owner' => 1,
                'week_start' => '2026-11-23',
                'status_key' => TimesheetStatus::KEY_SUBMITTED,
                'total_minutes' => 2400,
                'submitted_at' => '2026-11-27 16:50:00',
            ],
            [
                'owner' => 1,
                'week_start' => '2026-11-30',
                'status_key' => TimesheetStatus::KEY_DRAFT,
                'total_minutes' => 0,
            ],
        ];
    }
}
