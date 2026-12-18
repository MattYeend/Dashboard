<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(LazilyRefreshDatabase::class, CreatesUsers::class);

if (! function_exists('timeEntryPayload')) {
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
}

describe('index', function () {
    test('permitted user can list time entries', function () {
        TimeEntry::factory()->count(3)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 3)
                ->has('permissions_meta')
                ->has('sort_fields')
                ->has('trash_filters')
                ->has('timeable_types')
            );
    });

    test('guest is redirected to login', function () {
        $this->get('/time-entries')->assertRedirect('/login');
    });

    test('user without permission is forbidden', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/time-entries')
            ->assertStatus(403);
    });

    test('index can be searched by description', function () {
        TimeEntry::factory()->create(['description' => 'Fixing the invoice export']);
        TimeEntry::factory()->create(['description' => 'Weekly planning meeting']);

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries?search=invoice')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 1)
            );
    });

    test('index can be filtered by user', function () {
        $admin = $this->superAdminUser();

        TimeEntry::factory()->count(2)->forUser($admin)->create();
        TimeEntry::factory()->create();

        $this->actingAs($admin)
            ->get("/time-entries?user_id={$admin->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 2)
            );
    });

    test('a user who can only view their own entries sees only their own', function () {
        $user = $this->userWithPermissions(['view time entry']);

        TimeEntry::factory()->count(2)->forUser($user)->create();
        TimeEntry::factory()->count(3)->create();

        $this->actingAs($user)
            ->get('/time-entries')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 2)
            );
    });

    test('index never returns another organisation\'s time entries', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => TimeEntry::factory()->create(['description' => 'Foreign entry']));

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries?search=Foreign')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 0)
            );
    });

    test('array valued query parameters do not cause a server error', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/time-entries?search[]=x&sort_by[]=entry_date&per_page[]=5')
            ->assertStatus(200);
    });

    test('unknown sort column falls back safely', function () {
        TimeEntry::factory()->count(2)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries?sort_by=password;DROP TABLE users&sort_direction=sideways')
            ->assertStatus(200);
    });

    test('index returns billable and non-billable entries when no filter is given', function () {
        TimeEntry::factory()->create(['is_billable' => true]);
        TimeEntry::factory()->create(['is_billable' => false]);

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 2)
            );
    });
});

describe('create', function () {
    test('permitted user can view the create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/time-entries/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Create')
                ->has('timeable_types')
            );
    });

    test('guest cannot view the create form', function () {
        $this->get('/time-entries/create')->assertRedirect('/login');
    });

    test('user without permission cannot view the create form', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/time-entries/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('permitted user can create a time entry', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertStatus(201)
            ->assertJsonStructure(['id']);

        expect(TimeEntry::count())->toBe(1);
        expect(TimeEntry::first()->user_id)->toBe($admin->id);
    });

    test('store succeeds with only required fields', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', [
                'timeable_type' => 'task',
                'timeable_id' => $task->id,
                'entry_date' => '2026-11-18',
                'duration_minutes' => 30,
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('time_entries', [
            'duration_minutes' => 30,
            'description' => null,
        ]);
    });

    test('store redirects to the show page for non-JSON requests', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->post('/time-entries', timeEntryPayload($task))
            ->assertRedirect();

        expect(TimeEntry::count())->toBe(1);
    });

    test('the owner is always the authenticated user', function () {
        $admin = $this->superAdminUser();
        $other = $this->normalUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['user_id' => $other->id]))
            ->assertStatus(201);

        expect(TimeEntry::first()->user_id)->toBe($admin->id);
    });

    test('system managed fields in the request are ignored', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, [
                'organisation_id' => 999999,
                'timesheet_id' => 999999,
                'created_by' => 999999,
            ]))
            ->assertStatus(201);

        $timeEntry = TimeEntry::first();

        expect($timeEntry->organisation_id)->toBe($this->testOrganisation->id)
            ->and($timeEntry->timesheet_id)->not->toBe(999999)
            ->and($timeEntry->created_by)->toBe($admin->id);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['timeable_type', 'timeable_id', 'entry_date', 'duration_minutes']);
    });

    test('a raw class name is rejected as the work item type', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($task, ['timeable_type' => 'App\\Models\\User']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeable_type');
    });

    test('a work item that does not exist is rejected', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($task, ['timeable_id' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeable_id');
    });

    test('a work item from another organisation is rejected', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Task::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($foreign))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeable_id');

        expect(TimeEntry::count())->toBe(0);
    });

    test('duration must be between 1 and 1440 minutes', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_minutes');

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 1441]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_minutes');
    });

    test('duration must be a whole number of minutes', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 'ninety']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_minutes');
    });

    test('entry date must be a valid date within range', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['entry_date' => 'not-a-date']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('entry_date');

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['entry_date' => '1999-12-31']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('entry_date');

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['entry_date' => '2101-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('entry_date');
    });

    test('description, billable flag and meta are validated', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries', timeEntryPayload($task, [
                'description' => str_repeat('a', 2001),
                'is_billable' => 'maybe',
                'meta' => 'not-an-array',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description', 'is_billable', 'meta']);
    });

    test('a user cannot log more than 24 hours in a day', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 1380]);

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 90]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_minutes');

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task, ['duration_minutes' => 60]))
            ->assertStatus(201);
    });

    test('creating an entry links the timesheet and updates its total', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertStatus(201);

        expect(TimeEntry::first()->timesheet_id)->toBe($timesheet->id);
        expect($timesheet->fresh()->total_minutes)->toBe(90);
    });

    test('time cannot be added to a submitted timesheet', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();
        Timesheet::factory()->submitted()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertStatus(422)
            ->assertJsonValidationErrors('entry_date');

        expect(TimeEntry::count())->toBe(0);
    });

    test('user without permission cannot create', function () {
        $task = Task::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertStatus(403);
    });

    test('unauthenticated user cannot create', function () {
        $task = Task::factory()->create();

        $this->postJson('/time-entries', timeEntryPayload($task))
            ->assertStatus(401);
    });

    test('logs time entry creation with actor id', function () {
        $actor = $this->superAdminUser();
        $task = Task::factory()->create();

        $this->actingAs($actor)
            ->postJson('/time-entries', timeEntryPayload($task))
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_TIME_ENTRY)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('permitted user can view a time entry', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/time-entries/{$timeEntry->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Show')
                ->has('timeEntry')
                ->has('canEdit')
                ->has('canDelete')
            );
    });

    test('guest cannot view a time entry', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->get("/time-entries/{$timeEntry->id}")->assertRedirect('/login');
    });

    test('user without permission cannot view a time entry', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/time-entries/{$timeEntry->id}")
            ->assertStatus(403);
    });

    test('a user can view their own entry but not someone else\'s', function () {
        $user = $this->userWithPermissions(['view time entry']);
        $own = TimeEntry::factory()->forUser($user)->create();
        $theirs = TimeEntry::factory()->create();

        $this->actingAs($user)->get("/time-entries/{$own->id}")->assertStatus(200);
        $this->actingAs($user)->get("/time-entries/{$theirs->id}")->assertStatus(403);
    });

    test('show returns 404 for a non-existent time entry', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/time-entries/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted time entry', function () {
        $timeEntry = TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/time-entries/{$timeEntry->id}")
            ->assertStatus(404);
    });

    test('show returns 404 for another organisation\'s time entry', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => TimeEntry::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->get("/time-entries/{$foreign->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('permitted user can view the edit form', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/time-entries/{$timeEntry->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Edit')
                ->has('timeEntry')
            );
    });

    test('guest cannot view the edit form', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->get("/time-entries/{$timeEntry->id}/edit")->assertRedirect('/login');
    });

    test('user without permission cannot view the edit form', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/time-entries/{$timeEntry->id}/edit")
            ->assertStatus(403);
    });

    test('an entry in a submitted timesheet has no edit form', function () {
        $admin = $this->userWithPermissions(['view time entry', 'edit time entry']);
        $timesheet = Timesheet::factory()->submitted()->create(['user_id' => $admin->id]);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create();

        $this->actingAs($admin)
            ->get("/time-entries/{$timeEntry->id}/edit")
            ->assertStatus(403);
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

    test('patch verb also updates a time entry', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create(['description' => 'Old description']);

        $this->actingAs($admin)
            ->patchJson("/time-entries/{$timeEntry->id}", ['description' => 'New description'])
            ->assertSuccessful();

        expect($timeEntry->fresh()->description)->toBe('New description');
    });

    test('an owner with permission can update their own entry', function () {
        $user = $this->userWithPermissions(['view time entry', 'edit time entry']);
        $timeEntry = TimeEntry::factory()->forUser($user)->create(['duration_minutes' => 60]);

        $this->actingAs($user)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 75])
            ->assertSuccessful();

        expect($timeEntry->fresh()->duration_minutes)->toBe(75);
    });

    test('a user cannot update someone else\'s entry', function () {
        $user = $this->userWithPermissions(['view any time entry', 'view time entry', 'edit time entry']);
        $timeEntry = TimeEntry::factory()->create(['duration_minutes' => 60]);

        $this->actingAs($user)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 120])
            ->assertStatus(403);

        expect($timeEntry->fresh()->duration_minutes)->toBe(60);
    });

    test('user without permission cannot update a time entry', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 120])
            ->assertStatus(403);
    });

    test('an entry in a submitted timesheet is read only', function () {
        $admin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->submitted()->create(['user_id' => $admin->id]);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create(['duration_minutes' => 60]);

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 120])
            ->assertStatus(403);

        expect($timeEntry->fresh()->duration_minutes)->toBe(60);
    });

    test('update fails validation for an invalid duration or date', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create();

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", [
                'duration_minutes' => 0,
                'entry_date' => 'not-a-date',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duration_minutes', 'entry_date']);
    });

    test('an update cannot take the user over 24 hours in a day', function () {
        $admin = $this->superAdminUser();

        TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 1380]);
        $timeEntry = TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 30]);

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 90])
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_minutes');

        $this->actingAs($admin)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 60])
            ->assertSuccessful();
    });

    test('omitted fields are not cleared on update', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create([
            'description' => 'Keep me',
            'duration_minutes' => 60,
        ]);

        $this->actingAs($admin)
            ->patchJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 90])
            ->assertSuccessful();

        $fresh = $timeEntry->fresh();

        expect($fresh->duration_minutes)->toBe(90)
            ->and($fresh->description)->toBe('Keep me');
    });

    test('the description can be cleared by passing null', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create(['description' => 'Some description']);

        $this->actingAs($admin)
            ->patchJson("/time-entries/{$timeEntry->id}", ['description' => null])
            ->assertSuccessful();

        expect($timeEntry->fresh()->description)->toBeNull();
    });

    test('the owner cannot be changed through update', function () {
        $admin = $this->superAdminUser();
        $other = $this->normalUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create();

        $this->actingAs($admin)
            ->patchJson("/time-entries/{$timeEntry->id}", [
                'user_id' => $other->id,
                'duration_minutes' => 45,
            ])
            ->assertSuccessful();

        expect($timeEntry->fresh()->user_id)->toBe($admin->id);
    });

    test('update returns 404 for a soft-deleted time entry', function () {
        $timeEntry = TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 30])
            ->assertStatus(404);
    });

    test('logs time entry updates with actor id', function () {
        $actor = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($actor)->create(['duration_minutes' => 60]);

        $this->actingAs($actor)
            ->putJson("/time-entries/{$timeEntry->id}", ['duration_minutes' => 90])
            ->assertSuccessful();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_TIME_ENTRY)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('permitted user can soft delete a time entry', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create();

        $this->actingAs($admin)
            ->deleteJson("/time-entries/{$timeEntry->id}")
            ->assertSuccessful()
            ->assertJson(['deleted' => true]);

        $this->assertSoftDeleted('time_entries', ['id' => $timeEntry->id]);
    });

    test('an owner with permission can delete their own entry', function () {
        $user = $this->userWithPermissions(['view time entry', 'delete time entry']);
        $timeEntry = TimeEntry::factory()->forUser($user)->create();

        $this->actingAs($user)
            ->deleteJson("/time-entries/{$timeEntry->id}")
            ->assertSuccessful();

        $this->assertSoftDeleted('time_entries', ['id' => $timeEntry->id]);
    });

    test('a user cannot delete someone else\'s entry', function () {
        $user = $this->userWithPermissions(['view any time entry', 'view time entry', 'delete time entry']);
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($user)
            ->deleteJson("/time-entries/{$timeEntry->id}")
            ->assertStatus(403);

        $this->assertNotSoftDeleted('time_entries', ['id' => $timeEntry->id]);
    });

    test('user without permission cannot delete a time entry', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->deleteJson("/time-entries/{$timeEntry->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent time entry', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/time-entries/99999')
            ->assertStatus(404);
    });

    test('an entry in an approved timesheet cannot be deleted', function () {
        $admin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->approved()->create(['user_id' => $admin->id]);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create();

        $this->actingAs($admin)
            ->deleteJson("/time-entries/{$timeEntry->id}")
            ->assertStatus(403);

        expect(TimeEntry::find($timeEntry->id))->not->toBeNull();
    });

    test('deleting an entry takes its minutes off the timesheet total', function () {
        $admin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);
        $timeEntry = TimeEntry::factory()->forTimesheet($timesheet)->create(['duration_minutes' => 60]);

        $this->actingAs($admin)
            ->deleteJson("/time-entries/{$timeEntry->id}")
            ->assertSuccessful();

        expect($timesheet->fresh()->total_minutes)->toBe(0);
    });
});

describe('restore', function () {
    test('deleting soft deletes and restoring brings it back', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create();

        $this->actingAs($admin)->deleteJson("/time-entries/{$timeEntry->id}")->assertSuccessful();
        expect(TimeEntry::withTrashed()->find($timeEntry->id)->trashed())->toBeTrue();

        $this->actingAs($admin)->postJson("/time-entries/{$timeEntry->id}/restore")->assertSuccessful();
        expect(TimeEntry::find($timeEntry->id))->not->toBeNull();
    });

    test('user without permission cannot restore a time entry', function () {
        $timeEntry = TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->postJson("/time-entries/{$timeEntry->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a time entry that is not soft-deleted', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/time-entries/{$timeEntry->id}/restore")
            ->assertStatus(404);
    });

    test('an entry cannot be restored into a submitted timesheet', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18']);

        $this->actingAs($admin)->deleteJson("/time-entries/{$timeEntry->id}")->assertSuccessful();

        Timesheet::factory()->submitted()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)->postJson("/time-entries/{$timeEntry->id}/restore")->assertStatus(403);

        expect(TimeEntry::find($timeEntry->id))->toBeNull();
    });

    test('an entry cannot be restored if it would take the user over 24 hours in a day', function () {
        $admin = $this->superAdminUser();

        $deleted = TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 60]);
        $deleted->delete();

        TimeEntry::factory()->forUser($admin)->create(['entry_date' => '2026-11-18', 'duration_minutes' => 1400]);

        $this->actingAs($admin)
            ->postJson("/time-entries/{$deleted->id}/restore")
            ->assertStatus(422)
            ->assertJsonValidationErrors('duration_minutes');

        expect(TimeEntry::find($deleted->id))->toBeNull();
    });
});

describe('force delete', function () {
    test('permitted user can force delete a trashed time entry', function () {
        $timeEntry = TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/time-entries/{$timeEntry->id}/force")
            ->assertSuccessful()
            ->assertJson(['deleted' => true]);

        $this->assertDatabaseMissing('time_entries', ['id' => $timeEntry->id]);
    });

    test('user without permission cannot force delete a time entry', function () {
        $timeEntry = TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->deleteJson("/time-entries/{$timeEntry->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a time entry that is not soft-deleted', function () {
        $timeEntry = TimeEntry::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/time-entries/{$timeEntry->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('permitted user can bulk soft delete time entries', function () {
        $admin = $this->superAdminUser();
        $ids = TimeEntry::factory()->count(3)->forUser($admin)->create()->pluck('id')->all();

        $this->actingAs($admin)
            ->postJson('/time-entries/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('time_entries', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('bulk delete never touches another organisation\'s time entry', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => TimeEntry::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/bulk/delete', ['ids' => [$foreign->id]])
            ->assertStatus(200)
            ->assertJson(['deleted' => []]);

        expect(TimeEntry::withoutGlobalScopes()->find($foreign->id)->trashed())->toBeFalse();
    });

    test('user without permission cannot bulk delete time entries', function () {
        $ids = TimeEntry::factory()->count(2)->create()->pluck('id')->all();

        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/time-entries/bulk/delete', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('permitted user can bulk restore time entries', function () {
        $admin = $this->superAdminUser();
        $ids = TimeEntry::factory()->count(3)->forUser($admin)->deleted()->create()->pluck('id')->all();

        $this->actingAs($admin)
            ->postJson('/time-entries/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('time_entries', ['id' => $id, 'deleted_at' => null]);
        }
    });

    test('bulk restore fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore time entries', function () {
        $ids = TimeEntry::factory()->count(2)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/time-entries/bulk/restore', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('permitted user can export time entries as csv', function () {
        TimeEntry::factory()->count(2)->create();

        $response = $this->actingAs($this->superAdminUser())
            ->get('/time-entries/export')
            ->assertStatus(200);

        expect($response->headers->get('content-type'))->toContain('text/csv');
    });

    test('export contains the entry description', function () {
        TimeEntry::factory()->create(['description' => 'Exported entry description']);

        $content = $this->actingAs($this->superAdminUser())
            ->get('/time-entries/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('Exported entry description');
    });

    test('export never includes another organisation\'s time entries', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => TimeEntry::factory()->create(['description' => 'Foreign entry description']));

        $content = $this->actingAs($this->superAdminUser())
            ->get('/time-entries/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->not->toContain('Foreign entry description');
    });

    test('export neutralises spreadsheet formula injection', function () {
        TimeEntry::factory()->create(['description' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->superAdminUser())
            ->get('/time-entries/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
    });

    test('export writes a single audit log entry', function () {
        $actor = $this->superAdminUser();
        TimeEntry::factory()->count(5)->create();

        $this->actingAs($actor)
            ->get('/time-entries/export')
            ->streamedContent();

        $count = Log::query()
            ->where('action_id', Log::ACTION_EXPORT_TIME_ENTRY)
            ->where('logged_in_user_id', $actor->id)
            ->count();

        expect($count)->toBe(1);
    });

    test('guest cannot export time entries', function () {
        $this->get('/time-entries/export')->assertRedirect('/login');
    });

    test('user without permission cannot export time entries', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/time-entries/export')
            ->assertStatus(403);
    });
});

describe('import', function () {
    test('user without permission cannot preview an import', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'time-entries.csv',
                    "timeable_type,timeable_id,entry_date,duration_minutes\ntask,1,2026-11-18,60\n"
                ),
            ])
            ->assertStatus(403);
    });

    test('preview fails validation when file is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview fails validation when file is not a csv', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->create('time-entries.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview returns a token without persisting any time entries', function () {
        Storage::fake('local');
        $task = Task::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'time-entries.csv',
                    "timeable_type,timeable_id,entry_date,duration_minutes\ntask,{$task->id},2026-11-18,60\n"
                ),
            ])
            ->assertStatus(200)
            ->assertJsonStructure(['token', 'valid_count', 'skipped_count'])
            ->assertJsonPath('valid_count', 1);

        expect(TimeEntry::count())->toBe(0);
    });

    test('preview skips rows with an unknown type, a bad date or an invalid duration', function () {
        Storage::fake('local');
        $task = Task::factory()->create();

        $csv = "timeable_type,timeable_id,entry_date,duration_minutes\n"
            ."App\\Models\\User,1,2026-11-18,60\n"
            ."task,{$task->id},not-a-date,60\n"
            ."task,{$task->id},2026-11-18,1441\n";

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('time-entries.csv', $csv),
            ])
            ->assertStatus(200)
            ->assertJsonPath('valid_count', 0)
            ->assertJsonPath('skipped_count', 3);
    });

    test('previews and commits only the valid rows', function () {
        Storage::fake('local');
        $admin = $this->superAdminUser();
        $task = Task::factory()->create();

        $csv = "timeable_type,timeable_id,entry_date,duration_minutes,description\n"
            ."task,{$task->id},2026-11-18,60,Imported entry\n"
            ."task,{$task->id},2026-11-18,0,Zero minutes\n";

        $token = $this->actingAs($admin)
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('time-entries.csv', $csv),
            ])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 1, 'skipped_count' => 1])
            ->json('token');

        $this->actingAs($admin)
            ->postJson('/time-entries/import/commit', ['token' => $token])
            ->assertStatus(200)
            ->assertJson(['imported' => 1]);

        $timeEntry = TimeEntry::query()->sole();

        expect($timeEntry->description)->toBe('Imported entry')
            ->and($timeEntry->duration_minutes)->toBe(60)
            ->and($timeEntry->user_id)->toBe($admin->id)
            ->and($timeEntry->organisation_id)->toBe($this->testOrganisation->id);
    });

    test('an import cannot log time against another organisation\'s work item', function () {
        Storage::fake('local');
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Task::factory()->create());

        $token = $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'time-entries.csv',
                    "timeable_type,timeable_id,entry_date,duration_minutes\ntask,{$foreign->id},2026-11-18,60\n"
                ),
            ])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 0, 'skipped_count' => 1])
            ->json('token');

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/commit', ['token' => $token]);

        expect(TimeEntry::count())->toBe(0);
    });

    test('a token cannot be committed by a different user', function () {
        Storage::fake('local');
        $task = Task::factory()->create();

        $token = $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'time-entries.csv',
                    "timeable_type,timeable_id,entry_date,duration_minutes\ntask,{$task->id},2026-11-18,60\n"
                ),
            ])
            ->json('token');

        $this->actingAs($this->adminUser())
            ->postJson('/time-entries/import/commit', ['token' => $token])
            ->assertStatus(422);

        expect(TimeEntry::count())->toBe(0);
    });

    test('commit fails validation when token is not a uuid', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/commit', ['token' => 'not-a-uuid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('commit fails validation when token is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/commit', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('user without permission cannot commit an import', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/time-entries/import/commit', ['token' => Str::uuid()->toString()])
            ->assertStatus(403);
    });
});

describe('timeable options', function () {
    test('permitted user can search work items', function () {
        Task::factory()->create(['title' => 'Quarterly report']);

        $this->actingAs($this->superAdminUser())
            ->getJson('/time-entries/timeable-options?type=task&search=Quarterly')
            ->assertStatus(200);
    });

    test('guest cannot search work items', function () {
        $this->getJson('/time-entries/timeable-options?type=task')
            ->assertStatus(401);
    });

    test('user without permission cannot search work items', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->getJson('/time-entries/timeable-options?type=task')
            ->assertStatus(403);
    });

    test('type is required and must be recognised', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->getJson('/time-entries/timeable-options')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type']);

        $this->actingAs($admin)
            ->getJson('/time-entries/timeable-options?type=App\\Models\\User')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type']);
    });

    test('search must not be longer than 100 characters', function () {
        $this->actingAs($this->superAdminUser())
            ->getJson('/time-entries/timeable-options?type=task&search='.str_repeat('a', 101))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted time entries', function () {
        TimeEntry::factory()->count(2)->create();
        $trashed = TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 2)
            );

        $this->assertSoftDeleted('time_entries', ['id' => $trashed->id]);
    });

    test('index can include trashed time entries when requested', function () {
        TimeEntry::factory()->count(2)->create();
        TimeEntry::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/time-entries?trashed=with')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Index')
                ->has('timeEntries.data', 3)
            );
    });
});
