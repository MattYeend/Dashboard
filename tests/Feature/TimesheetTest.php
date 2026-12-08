<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Organisation;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use Database\Seeders\TimesheetSeeder;
use Database\Seeders\TimesheetStatusSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

/**
 * Seed the system timesheet statuses for the given organisation.
 *
 * Call this after a user helper so the test organisation exists.
 */
function seedTimesheetStatuses(Organisation $organisation): void
{
    app(TimesheetStatusSeeder::class)->seedForOrganisation($organisation);
}

/**
 * Find the id of a seeded system status for the given organisation.
 */
function seededStatusId(Organisation $organisation, string $key): int
{
    return (int) TimesheetStatus::withoutGlobalScope('organisation')
        ->where('organisation_id', $organisation->id)
        ->where('system_key', $key)
        ->value('id');
}

describe('index', function () {
    test('authenticated user with permission can list timesheets', function () {
        $superAdmin = $this->superAdminUser();

        Timesheet::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/timesheets')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets')
            );
    });

    test('a user who can view any timesheet sees everyone\'s timesheets', function () {
        $admin = $this->adminUser();

        Timesheet::factory()->count(3)->create();

        $this->actingAs($admin)
            ->get('/timesheets')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets.data', 3)
                ->where('permissions_meta.can_view_all', true)
            );
    });

    test('a user who can only view their own timesheets sees only those', function () {
        $user = $this->userWithNoPermissions();
        $user->givePermissionTo('view timesheet');

        $mine = Timesheet::factory()->create(['user_id' => $user->id]);
        Timesheet::factory()->count(2)->create();

        $this->actingAs($user)
            ->get('/timesheets')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets.data', 1)
                ->where('timesheets.data.0.id', $mine->id)
                ->where('permissions_meta.can_view_all', false)
            );
    });

    test('filtering by another user cannot widen what an own-only user sees', function () {
        $user = $this->userWithNoPermissions();
        $user->givePermissionTo('view timesheet');

        $other = Timesheet::factory()->create();

        $this->actingAs($user)
            ->get("/timesheets?user_id={$other->user_id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets.data', 0)
            );
    });

    test('the status filter returns only matching timesheets', function () {
        $admin = $this->adminUser();

        Timesheet::factory()->create();
        $submitted = Timesheet::factory()->submitted()->create();

        $this->actingAs($admin)
            ->get("/timesheets?status_id={$submitted->status_id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets.data', 1)
                ->where('timesheets.data.0.id', $submitted->id)
            );
    });

    test('search matches the owner\'s name', function () {
        $admin = $this->adminUser();

        $owner = User::factory()->create(['name' => 'Zebulon Quillfeather']);
        $match = Timesheet::factory()->create(['user_id' => $owner->id]);
        Timesheet::factory()->create();

        $this->actingAs($admin)
            ->get('/timesheets?search=Quillfeather')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets.data', 1)
                ->where('timesheets.data.0.id', $match->id)
            );
    });

    test('the week range filter returns only timesheets inside the range', function () {
        $admin = $this->adminUser();

        Timesheet::factory()->create(['week_start' => '2026-09-07']);
        $inside = Timesheet::factory()->create(['week_start' => '2026-11-16']);
        Timesheet::factory()->create(['week_start' => '2027-01-04']);

        $this->actingAs($admin)
            ->get('/timesheets?week_from=2026-11-01&week_to=2026-11-30')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Index')
                ->has('timesheets.data', 1)
                ->where('timesheets.data.0.id', $inside->id)
            );
    });

    test('unauthenticated user cannot list timesheets', function () {
        $this->get('/timesheets')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list timesheets', function () {
        $user = $this->userWithNoPermissions();

        $this->actingAs($user)
            ->get('/timesheets')
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/timesheets/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Create')
            );
    });

    test('user without permission cannot view create form', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/timesheets/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a timesheet', function () {
        $superAdmin = $this->superAdminUser();
        seedTimesheetStatuses($this->testOrganisation);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(201);

        $timesheet = Timesheet::firstOrFail();

        expect($timesheet->user_id)->toBe($superAdmin->id)
            ->and($timesheet->created_by)->toBe($superAdmin->id)
            ->and($timesheet->week_start->toDateString())->toBe('2026-11-16')
            ->and($timesheet->total_minutes)->toBe(0)
            ->and($timesheet->isStatus(TimesheetStatus::KEY_DRAFT))->toBeTrue();
    });

    test('any date in the week is normalised to that week\'s Monday', function () {
        $superAdmin = $this->superAdminUser();
        seedTimesheetStatuses($this->testOrganisation);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-18'])
            ->assertStatus(201);

        expect(Timesheet::firstOrFail()->week_start->toDateString())->toBe('2026-11-16');
    });

    test('a Sunday belongs to the week that started the Monday before', function () {
        $superAdmin = $this->superAdminUser();
        seedTimesheetStatuses($this->testOrganisation);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-22'])
            ->assertStatus(201);

        expect(Timesheet::firstOrFail()->week_start->toDateString())->toBe('2026-11-16');
    });

    test('the owner is always the authenticated user and a request value is ignored', function () {
        $superAdmin = $this->superAdminUser();
        seedTimesheetStatuses($this->testOrganisation);
        $someoneElse = User::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', [
                'week_start' => '2026-11-16',
                'user_id' => $someoneElse->id,
            ])
            ->assertStatus(201);

        expect(Timesheet::firstOrFail()->user_id)->toBe($superAdmin->id);
    });

    test('a request can never set the status, totals or approval columns', function () {
        $superAdmin = $this->superAdminUser();
        seedTimesheetStatuses($this->testOrganisation);
        $approvedId = seededStatusId($this->testOrganisation, TimesheetStatus::KEY_APPROVED);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', [
                'week_start' => '2026-11-16',
                'status_id' => $approvedId,
                'total_minutes' => 9999,
                'approved_at' => '2026-11-20 10:00:00',
                'approved_by' => $superAdmin->id,
                'submitted_at' => '2026-11-20 09:00:00',
            ])
            ->assertStatus(201);

        $timesheet = Timesheet::firstOrFail();

        expect($timesheet->isStatus(TimesheetStatus::KEY_DRAFT))->toBeTrue()
            ->and($timesheet->total_minutes)->toBe(0)
            ->and($timesheet->approved_at)->toBeNull()
            ->and($timesheet->approved_by)->toBeNull()
            ->and($timesheet->submitted_at)->toBeNull();
    });

    test('validation fails when the user already has a timesheet for the week', function () {
        $superAdmin = $this->superAdminUser();

        Timesheet::factory()->create([
            'user_id' => $superAdmin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-19'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['week_start']);
    });

    test('validation fails when a deleted timesheet already holds the week', function () {
        $superAdmin = $this->superAdminUser();

        Timesheet::factory()->deleted()->create([
            'user_id' => $superAdmin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['week_start']);
    });

    test('two users can have a timesheet for the same week', function () {
        $superAdmin = $this->superAdminUser();

        Timesheet::factory()->create(['week_start' => '2026-11-16']);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(201);
    });

    test('the same user can have timesheets for different weeks', function () {
        $superAdmin = $this->superAdminUser();

        Timesheet::factory()->create([
            'user_id' => $superAdmin->id,
            'week_start' => '2026-11-09',
        ]);

        $this->actingAs($superAdmin)
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(201);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['week_start']);
    });

    test('validation fails for an invalid week start', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets', ['week_start' => 'not-a-date'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['week_start']);
    });

    test('validation fails for an unreasonable week start', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets', ['week_start' => '1850-01-05'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['week_start']);
    });

    test('user without permission cannot create a timesheet', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(403);
    });

    test('logs timesheet creation with actor id', function () {
        $actor = $this->adminUser();
        seedTimesheetStatuses($this->testOrganisation);

        $this->actingAs($actor)
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_TIMESHEET)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });

    test('a normal user can create their own timesheet', function () {
        $user = $this->normalUser();
        seedTimesheetStatuses($this->testOrganisation);

        $this->actingAs($user)
            ->postJson('/timesheets', ['week_start' => '2026-11-16'])
            ->assertStatus(201);

        expect(Timesheet::firstOrFail()->user_id)->toBe($user->id);
    });
});

describe('show', function () {
    test('authenticated user with permission can view a timesheet', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Show')
                ->has('timesheet')
                ->where('timesheet.week_start', $timesheet->week_start->toDateString())
            );
    });

    test('the week end is the Sunday after the week start', function () {
        $timesheet = Timesheet::factory()->create(['week_start' => '2026-11-16']);

        $this->actingAs($this->superAdminUser())
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Show')
                ->where('timesheet.week_end', '2026-11-22')
            );
    });

    test('a user can view their own timesheet with only the view permission', function () {
        $user = $this->userWithNoPermissions();
        $user->givePermissionTo('view timesheet');
        $timesheet = Timesheet::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(200);
    });

    test('a user with only the view permission cannot view another user\'s timesheet', function () {
        $user = $this->userWithNoPermissions();
        $user->givePermissionTo('view timesheet');
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($user)
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(403);
    });

    test('a user who can view any timesheet can view another user\'s timesheet', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->adminUser())
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(200);
    });

    test('user without permission cannot view a timesheet', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent timesheet', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/timesheets/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted timesheet', function () {
        $timesheet = Timesheet::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/timesheets/{$timesheet->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('the owner can view the edit form of a draft timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)
            ->get("/timesheets/{$timesheet->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Timesheets/Edit')
                ->has('timesheet')
            );
    });

    test('the owner can view the edit form of a rejected timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->rejected()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)
            ->get("/timesheets/{$timesheet->id}/edit")
            ->assertStatus(200);
    });

    test('a submitted or approved timesheet cannot be edited', function () {
        $admin = $this->adminUser();
        $submitted = Timesheet::factory()->submitted()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-02',
        ]);
        $approved = Timesheet::factory()->approved()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-09',
        ]);

        $this->actingAs($admin)
            ->get("/timesheets/{$submitted->id}/edit")
            ->assertStatus(403);

        $this->actingAs($admin)
            ->get("/timesheets/{$approved->id}/edit")
            ->assertStatus(403);
    });

    test('another user\'s timesheet cannot be edited, even by an admin', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->adminUser())
            ->get("/timesheets/{$timesheet->id}/edit")
            ->assertStatus(403);
    });

    test('user without permission cannot view edit form', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/timesheets/{$timesheet->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('the owner can update a draft timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-25'])
            ->assertStatus(200);

        expect($timesheet->refresh()->week_start->toDateString())->toBe('2026-11-23');
    });

    test('patch verb also updates a timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($admin)
            ->patchJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-30'])
            ->assertStatus(200);

        expect($timesheet->refresh()->week_start->toDateString())->toBe('2026-11-30');
    });

    test('the owner can update a rejected timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->rejected()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(200);
    });

    test('omitted fields are not cleared on update', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-16',
            'meta' => ['note' => 'keep me'],
        ]);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(200);

        expect($timesheet->refresh()->meta)->toBe(['note' => 'keep me']);
    });

    test('a timesheet can keep its own week', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-18'])
            ->assertStatus(200);

        expect($timesheet->refresh()->week_start->toDateString())->toBe('2026-11-16');
    });

    test('update fails validation when the week already has a timesheet', function () {
        $admin = $this->adminUser();

        Timesheet::factory()->create(['user_id' => $admin->id, 'week_start' => '2026-11-23']);
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-24'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['week_start']);
    });

    test('a request can never change the owner, status, totals or approval columns', function () {
        $admin = $this->adminUser();
        $someoneElse = User::factory()->create();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id]);
        $approvedId = TimesheetStatus::factory()->system(TimesheetStatus::KEY_APPROVED)->create()->id;
        $originalStatus = $timesheet->status_id;

        $this->actingAs($admin)
            ->putJson("/timesheets/{$timesheet->id}", [
                'week_start' => $timesheet->week_start->toDateString(),
                'user_id' => $someoneElse->id,
                'status_id' => $approvedId,
                'total_minutes' => 9999,
                'approved_by' => $admin->id,
                'approved_at' => '2026-11-20 10:00:00',
                'rejection_reason' => 'injected',
            ])
            ->assertStatus(200);

        $timesheet->refresh();

        expect($timesheet->user_id)->toBe($admin->id)
            ->and($timesheet->status_id)->toBe($originalStatus)
            ->and($timesheet->total_minutes)->toBe(0)
            ->and($timesheet->approved_by)->toBeNull()
            ->and($timesheet->approved_at)->toBeNull()
            ->and($timesheet->rejection_reason)->toBeNull();
    });

    test('a submitted or approved timesheet cannot be updated', function () {
        $admin = $this->adminUser();
        $submitted = Timesheet::factory()->submitted()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-02',
        ]);
        $approved = Timesheet::factory()->approved()->create([
            'user_id' => $admin->id,
            'week_start' => '2026-11-09',
        ]);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$submitted->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->putJson("/timesheets/{$approved->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(403);
    });

    test('a super admin cannot update a submitted timesheet either, because the service refuses', function () {
        $superAdmin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->submitted()->create([
            'user_id' => $superAdmin->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(403);

        expect($timesheet->refresh()->week_start->toDateString())->toBe('2026-11-16');
    });

    test('another user\'s timesheet cannot be updated, even by an admin', function () {
        $timesheet = Timesheet::factory()->create(['week_start' => '2026-11-16']);

        $this->actingAs($this->adminUser())
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(403);

        expect($timesheet->refresh()->week_start->toDateString())->toBe('2026-11-16');
    });

    test('user without permission cannot update a timesheet', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-23'])
            ->assertStatus(403);
    });

    test('logs timesheet updates with actor id', function () {
        $actor = $this->adminUser();
        $timesheet = Timesheet::factory()->create([
            'user_id' => $actor->id,
            'week_start' => '2026-11-16',
        ]);

        $this->actingAs($actor)
            ->putJson("/timesheets/{$timesheet->id}", ['week_start' => '2026-11-23'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_TIMESHEET)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('the owner can soft delete a draft timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)
            ->deleteJson("/timesheets/{$timesheet->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('timesheets', ['id' => $timesheet->id]);
    });

    test('submitted, approved and rejected timesheets cannot be deleted', function () {
        $admin = $this->adminUser();

        foreach ([
            Timesheet::factory()->submitted()->create(['user_id' => $admin->id, 'week_start' => '2026-11-02']),
            Timesheet::factory()->approved()->create(['user_id' => $admin->id, 'week_start' => '2026-11-09']),
            Timesheet::factory()->rejected()->create(['user_id' => $admin->id, 'week_start' => '2026-11-16']),
        ] as $timesheet) {
            $this->actingAs($admin)
                ->deleteJson("/timesheets/{$timesheet->id}")
                ->assertStatus(403);

            $this->assertDatabaseHas('timesheets', [
                'id' => $timesheet->id,
                'deleted_at' => null,
            ]);
        }
    });

    test('a super admin cannot delete a submitted timesheet either, because the service refuses', function () {
        $superAdmin = $this->superAdminUser();
        $timesheet = Timesheet::factory()->submitted()->create(['user_id' => $superAdmin->id]);

        $this->actingAs($superAdmin)
            ->deleteJson("/timesheets/{$timesheet->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('timesheets', [
            'id' => $timesheet->id,
            'deleted_at' => null,
        ]);
    });

    test('another user\'s timesheet cannot be deleted, even by an admin', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/timesheets/{$timesheet->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('timesheets', [
            'id' => $timesheet->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot soft delete a timesheet', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/timesheets/{$timesheet->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent timesheet', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/timesheets/99999')
            ->assertStatus(404);
    });

    test('logs timesheet deletion with actor id', function () {
        $actor = $this->adminUser();
        $timesheet = Timesheet::factory()->create(['user_id' => $actor->id]);

        $this->actingAs($actor)
            ->deleteJson("/timesheets/{$timesheet->id}")
            ->assertStatus(204);

        $log = Log::query()
            ->where('action_id', Log::ACTION_DELETE_TIMESHEET)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('before');
    });
});

describe('restore', function () {
    test('the owner can restore their soft-deleted timesheet', function () {
        $admin = $this->adminUser();
        $timesheet = Timesheet::factory()->deleted()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)
            ->postJson("/timesheets/{$timesheet->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('timesheets', [
            'id' => $timesheet->id,
            'deleted_at' => null,
        ]);
    });

    test('an admin cannot restore another user\'s timesheet', function () {
        $timesheet = Timesheet::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->postJson("/timesheets/{$timesheet->id}/restore")
            ->assertStatus(403);

        $this->assertSoftDeleted('timesheets', ['id' => $timesheet->id]);
    });

    test('user without permission cannot restore a timesheet', function () {
        $timesheet = Timesheet::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/timesheets/{$timesheet->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a timesheet that is not soft-deleted', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/timesheets/{$timesheet->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('an admin can force delete a soft-deleted timesheet', function () {
        $timesheet = Timesheet::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/timesheets/{$timesheet->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('timesheets', ['id' => $timesheet->id]);
    });

    test('user without permission cannot force delete a timesheet', function () {
        $timesheet = Timesheet::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/timesheets/{$timesheet->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a timesheet that is not soft-deleted', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/timesheets/{$timesheet->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete timesheets', function () {
        $ids = Timesheet::factory()->count(3)->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['deleted' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('timesheets', ['id' => $id]);
        }
    });

    test('bulk delete skips timesheets whose status does not allow deletion', function () {
        $submitted = Timesheet::factory()->submitted()->create();
        $draft = Timesheet::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets/bulk/delete', ['ids' => [$submitted->id, $draft->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$draft->id],
                'skipped' => [$submitted->id],
            ]);

        $this->assertDatabaseHas('timesheets', [
            'id' => $submitted->id,
            'deleted_at' => null,
        ]);
    });

    test('an admin cannot bulk delete another user\'s timesheets', function () {
        $timesheet = Timesheet::factory()->create();

        $this->actingAs($this->adminUser())
            ->postJson('/timesheets/bulk/delete', ['ids' => [$timesheet->id]])
            ->assertStatus(403);

        $this->assertDatabaseHas('timesheets', [
            'id' => $timesheet->id,
            'deleted_at' => null,
        ]);
    });

    test('bulk delete fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson(['deleted' => [], 'skipped' => [99999]]);
    });

    test('user without permission cannot bulk delete timesheets', function () {
        $ids = Timesheet::factory()->count(2)->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/timesheets/bulk/delete', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore timesheets', function () {
        $ids = Timesheet::factory()->count(3)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['restored' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('timesheets', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheets/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk restore timesheets', function () {
        $ids = Timesheet::factory()->count(2)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/timesheets/bulk/restore', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export timesheets', function () {
        Timesheet::factory()->create(['week_start' => '2026-11-16']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/timesheets/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain('2026-11-16');
    });

    test('the export only contains the timesheets the user can see', function () {
        $user = $this->userWithNoPermissions();
        $user->givePermissionTo(['view timesheet', 'export timesheet']);

        Timesheet::factory()->create(['user_id' => $user->id, 'week_start' => '2026-11-16']);
        Timesheet::factory()->create(['week_start' => '2026-10-05']);

        $content = $this->actingAs($user)
            ->get('/timesheets/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('2026-11-16')
            ->and($content)->not->toContain('2026-10-05');
    });

    test('exported cells that start with a formula character are neutralised', function () {
        Timesheet::factory()->rejected()->create([
            'rejection_reason' => '=HYPERLINK("http://example.test")',
        ]);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/timesheets/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export timesheets', function () {
        $this->actingAs($this->normalUser())
            ->get('/timesheets/export')
            ->assertStatus(403);
    });

    test('logs the export with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->get('/timesheets/export')
            ->assertStatus(200)
            ->streamedContent();

        $log = Log::query()
            ->where('action_id', Log::ACTION_EXPORT_TIMESHEET)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull();
    });
});

describe('model', function () {
    test('the week end is six days after the week start', function () {
        $timesheet = Timesheet::factory()->create(['week_start' => '2026-11-16']);

        expect($timesheet->weekEnd()->toDateString())->toBe('2026-11-22');
    });

    test('isStatus reports the system status key', function () {
        $draft = Timesheet::factory()->create();
        $submitted = Timesheet::factory()->submitted()->create();

        expect($draft->isStatus(TimesheetStatus::KEY_DRAFT))->toBeTrue()
            ->and($draft->isStatus(TimesheetStatus::KEY_SUBMITTED))->toBeFalse()
            ->and($submitted->isStatus(TimesheetStatus::KEY_SUBMITTED))->toBeTrue();
    });

    test('the database allows one timesheet per user per week', function () {
        $user = User::factory()->create();

        Timesheet::factory()->create(['user_id' => $user->id, 'week_start' => '2026-11-16']);

        expect(fn () => Timesheet::factory()->create(['user_id' => $user->id, 'week_start' => '2026-11-16']))
            ->toThrow(UniqueConstraintViolationException::class);
    });
});

describe('seeder', function () {
    test('the seeder creates sample timesheets for the first two users and is idempotent', function () {
        $this->superAdminUser();
        $this->adminUser();

        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        $seeder = app(TimesheetSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $ids = Timesheet::orderBy('id')->pluck('id')->all();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect(Timesheet::count())->toBe(7)
            ->and(Timesheet::orderBy('id')->pluck('id')->all())->toBe($ids);
    });

    test('only the first user receives timesheets when there is one user', function () {
        $this->superAdminUser();

        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        app(TimesheetSeeder::class)->seedForOrganisation($this->testOrganisation);

        expect(Timesheet::count())->toBe(5);
    });

    test('every seeded week starts on a Monday and matches its status', function () {
        $this->superAdminUser();
        $this->adminUser();

        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);
        app(TimesheetSeeder::class)->seedForOrganisation($this->testOrganisation);

        Timesheet::with('status')->get()->each(function (Timesheet $timesheet): void {
            expect($timesheet->week_start->dayOfWeekIso)->toBe(1);

            match ($timesheet->status->system_key) {
                TimesheetStatus::KEY_APPROVED => expect($timesheet->approved_at)->not->toBeNull()
                    ->and($timesheet->approved_by)->not->toBeNull()
                    ->and($timesheet->submitted_at)->not->toBeNull(),
                TimesheetStatus::KEY_REJECTED => expect($timesheet->rejected_at)->not->toBeNull()
                    ->and($timesheet->rejection_reason)->not->toBeNull()
                    ->and($timesheet->approved_at)->toBeNull(),
                TimesheetStatus::KEY_SUBMITTED => expect($timesheet->submitted_at)->not->toBeNull()
                    ->and($timesheet->approved_at)->toBeNull(),
                TimesheetStatus::KEY_DRAFT => expect($timesheet->submitted_at)->toBeNull(),
            };
        });
    });

    test('the seeded workflow covers every status', function () {
        $this->superAdminUser();

        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);
        app(TimesheetSeeder::class)->seedForOrganisation($this->testOrganisation);

        $keys = Timesheet::with('status')->get()->map(fn (Timesheet $t) => $t->status->system_key)->unique()->sort()->values()->all();

        expect($keys)->toBe([
            TimesheetStatus::KEY_APPROVED,
            TimesheetStatus::KEY_DRAFT,
            TimesheetStatus::KEY_REJECTED,
            TimesheetStatus::KEY_SUBMITTED,
        ]);
    });

    test('re-seeding never overwrites a timesheet that has moved on', function () {
        $this->superAdminUser();

        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        $seeder = app(TimesheetSeeder::class);
        $seeder->seedForOrganisation($this->testOrganisation);

        $draft = Timesheet::whereDate('week_start', '2026-11-30')->firstOrFail();
        $draft->forceFill(['total_minutes' => 600])->save();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect($draft->refresh()->total_minutes)->toBe(600);
    });

    test('a soft-deleted seeded timesheet is not recreated', function () {
        $this->superAdminUser();

        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        $seeder = app(TimesheetSeeder::class);
        $seeder->seedForOrganisation($this->testOrganisation);

        Timesheet::whereDate('week_start', '2026-11-30')->firstOrFail()->delete();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect(Timesheet::withTrashed()->count())->toBe(5)
            ->and(Timesheet::count())->toBe(4);
    });

    test('nothing is seeded without the timesheet statuses', function () {
        $this->superAdminUser();

        app(TimesheetSeeder::class)->seedForOrganisation($this->testOrganisation);

        expect(Timesheet::count())->toBe(0);
    });
});
