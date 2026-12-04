<?php

declare(strict_types=1);

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(LazilyRefreshDatabase::class, CreatesUsers::class);

/**
 * A valid store payload for the given task.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function timeEntryPayload(Task $task, array $overrides = []): array
{
    return array_merge([
        'timeable_type' => 'task',
        'timeable_id' => $task->id,
        'entry_date' => '2026-11-18',
        'duration_minutes' => 90,
        'is_billable' => true,
    ], $overrides);
}

describe('index', function () {
    test('permitted user can list time entries', function () {
        TimeEntry::factory()->count(3)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TimeEntries/Index', false)->has('timeEntries'));
    });

    test('guest is redirected to login', function () {
        $this->get('/time-entries')->assertRedirect('/login');
    });

    test('user without permission is forbidden', function () {
        $this->actingAs($this->userWithNoPermissions())->get('/time-entries')->assertForbidden();
    });
});

describe('store', function () {
    test('permitted user can create a time entry', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertCreated()
            ->assertJsonStructure(['id']);

        expect(TimeEntry::count())->toBe(1);
        expect(TimeEntry::first()->user_id)->toBe($admin->id);
    });

    test('the owner is always the authenticated user', function () {
        $admin = $this->superAdminUser();
        $other = $this->normalUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['user_id' => $other->id]))
            ->assertCreated();

        expect(TimeEntry::first()->user_id)->toBe($admin->id);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', [])
            ->assertUnprocessable();
    });

    test('a raw class name is rejected as the work item type', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($task, ['timeable_type' => 'App\\Models\\User']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timeable_type');
    });

    test('a work item that does not exist is rejected', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($task, ['timeable_id' => 999999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timeable_id');
    });

    test('duration must be between 1 and 1440 minutes', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 0]))
            ->assertJsonValidationErrors('duration_minutes');

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 1441]))
            ->assertJsonValidationErrors('duration_minutes');
    });

    test('a user cannot log more than 24 hours in a day', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 1380]);

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 90]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_minutes');

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 60]))
            ->assertCreated();
    });

    test('creating an entry links the timesheet and updates its total', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertCreated();

        expect(TimeEntry::first()->timesheet_id)->toBe($timesheet->id);
        expect($timesheet->fresh()->total_minutes)->toBe(90);
    });

    test('time cannot be added to a submitted timesheet', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();
        Timesheet::factory()->submitted()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('entry_date');

        expect(TimeEntry::count())->toBe(0);
    });

    test('user without permission cannot create', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertForbidden();
    });
});

describe('update', function () {
    test('an entry can be updated while its timesheet is a draft', function () {
        $admin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create(['duration_minutes' => 60]);

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 120])
            ->assertSuccessful();

        expect($timeEntry->fresh()->duration_minutes)->toBe(120);
        expect($timesheet->fresh()->total_minutes)->toBe(120);
    });

    test('an entry in a submitted timesheet is read only', function () {
        $admin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->submitted()->create(['user_id' => $admin->id]);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create(['duration_minutes' => 60]);

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 120])
            ->assertForbidden();

        expect($timeEntry->fresh()->duration_minutes)->toBe(60);
    });

    test('an update cannot take the user over 24 hours in a day', function () {
        $admin = $this->superAdminUser();

        TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 1380]);
        $timeEntry = TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 30]);

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 90])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_minutes');

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 60])
            ->assertSuccessful();
    });
});

describe('delete and restore', function () {
    test('deleting soft deletes and restoring brings it back', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create();

        $this->actingAs($admin)->deleteJson("/time-entries/{$timeEntry->id}")->assertSuccessful();
        expect(TimeEntry::withTrashed()->find($timeEntry->id)->trashed())->toBeTrue();

        $this->actingAs($admin)->postJson("/time-entries/{$timeEntry->id}/restore")->assertSuccessful();
        expect(TimeEntry::find($timeEntry->id))->not->toBeNull();
    });

    test('an entry in an approved timesheet cannot be deleted', function () {
        $admin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->approved()->create(['user_id' => $admin->id]);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create();

        $this->actingAs($admin)->deleteJson("/time-entries/{$timeEntry->id}")->assertForbidden();

        expect(TimeEntry::find($timeEntry->id))->not->toBeNull();
    });

    test('an entry cannot be restored into a submitted timesheet', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18']);

        $this->actingAs($admin)->deleteJson("/time-entries/{$timeEntry->id}")->assertSuccessful();

        Timesheet::factory()->submitted()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)->postJson("/time-entries/{$timeEntry->id}/restore")->assertForbidden();

        expect(TimeEntry::find($timeEntry->id))->toBeNull();
    });

    test('an entry cannot be restored if it would take the user over 24 hours in a day', function () {
        $admin = $this->superAdminUser();

        $deleted = TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 60]);
        $deleted->delete();

        TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 1400]);

        $this->actingAs($admin)
            ->postJson("/time-entries/{$deleted->id}/restore")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_minutes');

        expect(TimeEntry::find($deleted->id))->toBeNull();
    });
});
