<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\TimesheetStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

const WEEK = '2026-11-30';

beforeEach(function () {
    app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation());
});

/**
 * Build one grid row for a task.
 *
 * @param  array<string, int>  $cells
 * @return array<string, mixed>
 */
function weekRow(Task $task, array $cells): array
{
    return ['type' => 'task', 'id' => $task->id, 'cells' => $cells];
}

/**
 * Log time for a user against a task without a timesheet.
 */
function loggedTime(User $user, Task $task, int $minutes, string $date = WEEK): TimeEntry
{
    return TimeEntry::factory()->forUser($user)->forTimeable($task)->create([
        'entry_date' => $date,
        'duration_minutes' => $minutes,
    ]);
}

/**
 * A timesheet in the given state with one hour on it.
 */
function sheetWithTime(User $owner, string $state = TimesheetStatus::KEY_DRAFT): Timesheet
{
    $timesheet = Timesheet::factory()->withStatus($state)->create([
        'user_id' => $owner->id,
        'week_start' => WEEK,
        'total_minutes' => 60,
    ]);

    TimeEntry::factory()->forTimesheet($timesheet)->create(['duration_minutes' => 60]);

    return $timesheet;
}

/**
 * Create a user with the Manager role.
 */
function managerUser(User $user): User
{
    $user->assignRole('Manager');

    return $user;
}

describe('week page', function () {
    test('shows the user\'s own entries without creating a timesheet', function () {
        $user = $this->normalUser();
        $task = Task::factory()->create();
        loggedTime($user, $task, 90);
        loggedTime(User::factory()->create(), $task, 45);

        $this->actingAs($user)
            ->get('/timesheets/week/2026-12-02')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Week', false)
                ->where('week_start', WEEK)
                ->where('timesheet', null)
                ->where('grid.total_minutes', 90)
                ->has('grid.rows', 1)
            );

        expect(Timesheet::count())->toBe(0);
    });

    test('defaults to the current week', function () {
        $this->actingAs($this->normalUser())
            ->get('/timesheets/week')
            ->assertInertia(fn (Assert $page) => $page
                ->where('week_start', CarbonImmutable::today()->startOfWeek()->toDateString())
            );
    });

    test('returns 404 for an impossible date', function () {
        $this->actingAs($this->normalUser())->get('/timesheets/week/2026-13-45')->assertNotFound();
    });

    test('is forbidden without any timesheet permission', function () {
        $this->actingAs($this->userWithNoPermissions())->get('/timesheets/week')->assertForbidden();
    });
});

describe('saving the grid', function () {
    test('creates the timesheet and entries and totals them server side', function () {
        $user = $this->normalUser();
        $task = Task::factory()->create();

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [weekRow($task, [WEEK => 120, '2026-12-01' => 30])]])
            ->assertOk()
            ->assertJsonPath('total_minutes', 150);

        expect(Timesheet::sole()->user_id)->toBe($user->id)
            ->and(TimeEntry::where('timesheet_id', Timesheet::sole()->id)->count())->toBe(2);
    });

    test('adopts time logged before the timesheet existed', function () {
        $user = $this->normalUser();
        $task = Task::factory()->create();
        $earlier = loggedTime($user, $task, 60);

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => []])
            ->assertOk()
            ->assertJsonPath('total_minutes', 60);

        expect($earlier->fresh()->timesheet_id)->toBe(Timesheet::sole()->id);
    });

    test('updates and removes changed cells', function () {
        $user = $this->normalUser();
        $task = Task::factory()->create();
        $monday = loggedTime($user, $task, 60);
        $tuesday = loggedTime($user, $task, 60, '2026-12-01');

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [weekRow($task, [WEEK => 75, '2026-12-01' => 0])]])
            ->assertOk()
            ->assertJsonPath('total_minutes', 75);

        expect($monday->fresh()->duration_minutes)->toBe(75);
        $this->assertSoftDeleted($tuesday);
    });

    test('can move time between rows on a full day', function () {
        $user = $this->normalUser();
        [$first, $second] = Task::factory()->count(2)->create();
        loggedTime($user, $first, 720);
        loggedTime($user, $second, 720);

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [
                weekRow($first, [WEEK => 900]),
                weekRow($second, [WEEK => 540]),
            ]])
            ->assertOk();
    });

    test('rolls everything back when a day would exceed 24 hours', function () {
        $user = $this->normalUser();
        [$first, $second] = Task::factory()->count(2)->create();

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [
                weekRow($first, [WEEK => 1000]),
                weekRow($second, [WEEK => 500]),
            ]])
            ->assertUnprocessable();

        expect(TimeEntry::count())->toBe(0)->and(Timesheet::count())->toBe(0);
    });

    test('will not overwrite a cell made of several entries', function () {
        $user = $this->normalUser();
        $task = Task::factory()->create();
        loggedTime($user, $task, 30);
        loggedTime($user, $task, 30);

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [weekRow($task, [WEEK => 90])]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rows');

        // Sending the unchanged sum is fine.
        $this->putJson('/timesheets/week/'.WEEK, ['rows' => [weekRow($task, [WEEK => 60])]])->assertOk();

        expect(TimeEntry::count())->toBe(2);
    });

    test('rejects a date outside the week', function () {
        $task = Task::factory();

        $user = $this->normalUser();

        $this->actingAs($user)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [weekRow($task->create(), ['2026-12-07' => 60])]])
            ->assertJsonValidationErrors('rows');
    });

    test('rejects a work item that does not exist', function () {
        $this->actingAs($this->normalUser())
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [['type' => 'task', 'id' => 999999, 'cells' => [WEEK => 60]]]])
            ->assertJsonValidationErrors('timeable_id');
    });

    test('rejects an unknown work item type', function () {
        $this->actingAs($this->normalUser())
            ->putJson('/timesheets/week/'.WEEK, ['rows' => [['type' => 'user', 'id' => 1, 'cells' => [WEEK => 60]]]])
            ->assertJsonValidationErrors('rows.0.type');
    });

    test('is forbidden once the timesheet is submitted', function () {
        $user = $this->normalUser();
        sheetWithTime($user, TimesheetStatus::KEY_SUBMITTED);

        $this->actingAs($user)->putJson('/timesheets/week/'.WEEK, ['rows' => []])->assertForbidden();
    });

    test('is refused for a locked timesheet even for a super admin', function () {
        $superAdmin = $this->superAdminUser();
        sheetWithTime($superAdmin, TimesheetStatus::KEY_APPROVED);

        $this->actingAs($superAdmin)
            ->putJson('/timesheets/week/'.WEEK, ['rows' => []])
            ->assertJsonValidationErrors('rows');
    });
});

describe('submit', function () {
    test('the owner can submit and the week is then locked', function () {
        $user = $this->normalUser();
        $timesheet = sheetWithTime($user);
        $entry = TimeEntry::sole();

        $this->actingAs($user)->postJson("/timesheets/{$timesheet->id}/submit")->assertOk();

        expect($timesheet->fresh()->isStatus(TimesheetStatus::KEY_SUBMITTED))->toBeTrue()
            ->and($timesheet->fresh()->submitted_at)->not->toBeNull();
        $this->assertDatabaseHas('logs', ['action_id' => Log::ACTION_SUBMIT_TIMESHEET]);

        $this->deleteJson("/time-entries/{$entry->id}")->assertForbidden();
    });

    test('an empty timesheet cannot be submitted', function () {
        $user = $this->normalUser();
        $timesheet = Timesheet::factory()->create(['user_id' => $user->id, 'week_start' => WEEK]);

        $this->actingAs($user)
            ->postJson("/timesheets/{$timesheet->id}/submit")
            ->assertJsonValidationErrors('timesheet');
    });

    test('nobody can submit another user\'s timesheet', function () {
        $user = $this->normalUser();
        $timesheet = sheetWithTime(User::factory()->create());

        $this->actingAs($user)->postJson("/timesheets/{$timesheet->id}/submit")->assertForbidden();
        $this->actingAs($this->superAdminUser())
            ->postJson("/timesheets/{$timesheet->id}/submit")
            ->assertJsonValidationErrors('timesheet');
    });
});

describe('approve and reject', function () {
    test('a manager can approve a submitted timesheet', function () {
        $manager = managerUser($this->userWithNoPermissions());
        $timesheet = sheetWithTime(User::factory()->create(), TimesheetStatus::KEY_SUBMITTED);

        $this->actingAs($manager)->postJson("/timesheets/{$timesheet->id}/approve")->assertOk();

        expect($timesheet->fresh()->isStatus(TimesheetStatus::KEY_APPROVED))->toBeTrue()
            ->and($timesheet->fresh()->approved_by)->toBe($manager->id);
        $this->assertDatabaseHas('logs', ['action_id' => Log::ACTION_APPROVE_TIMESHEET]);
    });

    test('an approver cannot approve or reject their own timesheet', function (string $role) {
        $approver = $this->userWithNoPermissions();
        $approver->assignRole($role);
        $timesheet = sheetWithTime($approver, TimesheetStatus::KEY_SUBMITTED);

        $this->actingAs($approver)
            ->postJson("/timesheets/{$timesheet->id}/approve")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timesheet');
        $this->postJson("/timesheets/{$timesheet->id}/reject", ['rejection_reason' => 'Mine'])
            ->assertUnprocessable();

        expect($timesheet->fresh()->isStatus(TimesheetStatus::KEY_SUBMITTED))->toBeTrue();
    })->with(['Manager', 'Admin', 'Super Admin']);

    test('a normal user cannot approve', function () {
        $user = $this->normalUser();
        $timesheet = sheetWithTime(User::factory()->create(), TimesheetStatus::KEY_SUBMITTED);

        $this->actingAs($user)->postJson("/timesheets/{$timesheet->id}/approve")->assertForbidden();
        $this->get("/timesheets/{$timesheet->id}")->assertForbidden();
    });

    test('only a submitted timesheet can be approved', function () {
        $admin = $this->adminUser();
        $timesheet = sheetWithTime(User::factory()->create());

        $this->actingAs($admin)
            ->postJson("/timesheets/{$timesheet->id}/approve")
            ->assertJsonValidationErrors('timesheet');
    });

    test('rejecting requires a reason and reopens the week', function () {
        $admin = $this->adminUser();
        $owner = User::factory()->create();
        $timesheet = sheetWithTime($owner, TimesheetStatus::KEY_SUBMITTED);

        $this->actingAs($admin)
            ->postJson("/timesheets/{$timesheet->id}/reject", [])
            ->assertJsonValidationErrors('rejection_reason');
        $this->postJson("/timesheets/{$timesheet->id}/reject", ['rejection_reason' => 'Wednesday is missing.'])
            ->assertOk();

        expect($timesheet->fresh()->isStatus(TimesheetStatus::KEY_REJECTED))->toBeTrue()
            ->and($timesheet->fresh()->rejection_reason)->toBe('Wednesday is missing.');
    });

    test('the show page gives an approver the grid', function () {
        $admin = $this->adminUser();
        $timesheet = sheetWithTime(User::factory()->create(), TimesheetStatus::KEY_SUBMITTED);

        $this->actingAs($admin)
            ->get("/timesheets/{$timesheet->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('canApprove', true)
                ->where('grid.total_minutes', 60)
            );
    });

    test('approvers see submitted timesheets first', function () {
        $admin = $this->adminUser();
        $submitted = Timesheet::factory()->submitted()->create(['week_start' => '2026-10-05']);
        Timesheet::factory()->create(['week_start' => WEEK]);

        $this->actingAs($admin)
            ->get('/timesheets')
            ->assertInertia(fn (Assert $page) => $page->where('timesheets.data.0.id', $submitted->id));
    });
});
