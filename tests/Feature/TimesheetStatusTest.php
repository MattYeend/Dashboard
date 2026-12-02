<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\TimesheetStatus;
use Database\Seeders\TimesheetStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

describe('index', function () {
    test('authenticated user with permission can list timesheet statuses', function () {
        $superAdmin = $this->superAdminUser();

        TimesheetStatus::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/timesheet-statuses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimesheetStatuses/Index', false)
                ->has('timesheetStatuses')
            );
    });

    test('unauthenticated user cannot list timesheet statuses', function () {
        $this->get('/timesheet-statuses')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list timesheet statuses', function () {
        $user = $this->userWithNoPermissions();

        $this->actingAs($user)
            ->get('/timesheet-statuses')
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/timesheet-statuses/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimesheetStatuses/Create', false)
            );
    });

    test('user without permission cannot view create form', function () {
        $this->actingAs($this->normalUser())
            ->get('/timesheet-statuses/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a timesheet status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/timesheet-statuses', [
                'title' => 'Awaiting Approval',
                'description' => 'Waiting for sign off.',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Awaiting Approval']);

        $this->assertDatabaseHas('timesheet_statuses', [
            'title' => 'Awaiting Approval',
            'system_key' => null,
            'created_by' => $superAdmin->id,
        ]);
    });

    test('a request can never set the system key', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses', [
                'title' => 'Sneaky',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
                'system_key' => 'draft',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('timesheet_statuses', [
            'title' => 'Sneaky',
            'system_key' => null,
        ]);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('colours fall back to defaults when omitted', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses', ['title' => 'Defaults'])
            ->assertStatus(201);

        $this->assertDatabaseHas('timesheet_statuses', [
            'title' => 'Defaults',
            'background_colour' => '#e2e8f0',
            'text_colour' => '#1a202c',
        ]);
    });

    test('validation fails for an invalid colour', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses', [
                'title' => 'Bad Colour',
                'background_colour' => 'red',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour']);
    });

    test('validation fails for a duplicate title', function () {
        TimesheetStatus::factory()->create(['title' => 'Duplicate']);

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses', [
                'title' => 'Duplicate',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('a soft-deleted title can be reused', function () {
        TimesheetStatus::factory()->deleted()->create(['title' => 'Reusable']);

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses', [
                'title' => 'Reusable',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(201);
    });

    test('user without permission cannot create a timesheet status', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/timesheet-statuses', [
                'title' => 'Awaiting Approval',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(403);
    });

    test('logs timesheet status creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/timesheet-statuses', [
                'title' => 'Logged',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_TIMESHEET_STATUS)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimesheetStatuses/Show', false)
                ->has('timesheetStatus')
            );
    });

    test('user without permission cannot view a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent timesheet status', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/timesheet-statuses/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/timesheet-statuses/{$timesheetStatus->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimesheetStatuses/Edit', false)
                ->has('timesheetStatus')
            );
    });

    test('user without permission cannot view edit form', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/timesheet-statuses/{$timesheetStatus->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['description' => 'New'])
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New']);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'description' => 'New',
        ]);
    });

    test('patch verb also updates a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/timesheet-statuses/{$timesheetStatus->id}", ['description' => 'Patched'])
            ->assertStatus(200);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'description' => 'Patched',
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $timesheetStatus = TimesheetStatus::factory()->create(['description' => 'Keep me']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['title' => 'Renamed'])
            ->assertStatus(200);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'title' => 'Renamed',
            'description' => 'Keep me',
        ]);
    });

    test('a timesheet status can keep its own title', function () {
        $timesheetStatus = TimesheetStatus::factory()->create(['title' => 'Same Title']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['title' => 'Same Title'])
            ->assertStatus(200);
    });

    test('update fails validation when the title belongs to another status', function () {
        TimesheetStatus::factory()->create(['title' => 'Taken']);
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['title' => 'Taken'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('a system status can change colours but not its title', function () {
        $timesheetStatus = TimesheetStatus::factory()->system(TimesheetStatus::KEY_SUBMITTED)->create([
            'title' => 'Submitted',
            'background_colour' => '#2563eb',
        ]);

        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['background_colour' => '#000000'])
            ->assertStatus(200);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'background_colour' => '#000000',
        ]);

        $this->actingAs($admin)
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['title' => 'Renamed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('user without permission cannot update a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['description' => 'Nope'])
            ->assertStatus(403);
    });

    test('logs timesheet status updates with actor id', function () {
        $actor = $this->adminUser();
        $timesheetStatus = TimesheetStatus::factory()->create(['description' => 'Old']);

        $this->actingAs($actor)
            ->putJson("/timesheet-statuses/{$timesheetStatus->id}", ['description' => 'New'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_TIMESHEET_STATUS)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('timesheet_statuses', ['id' => $timesheetStatus->id]);
    });

    test('a system status cannot be deleted', function () {
        $timesheetStatus = TimesheetStatus::factory()->system(TimesheetStatus::KEY_APPROVED)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'deleted_at' => null,
        ]);
    });

    test('the policy hides delete for an admin when the status is a system status', function () {
        $timesheetStatus = TimesheetStatus::factory()->system(TimesheetStatus::KEY_REJECTED)->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot soft delete a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent timesheet status', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/timesheet-statuses/99999')
            ->assertStatus(404);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/timesheet-statuses/{$timesheetStatus->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $timesheetStatus->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/timesheet-statuses/{$timesheetStatus->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a timesheet status that is not soft-deleted', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/timesheet-statuses/{$timesheetStatus->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('timesheet_statuses', ['id' => $timesheetStatus->id]);
    });

    test('user without permission cannot force delete a timesheet status', function () {
        $timesheetStatus = TimesheetStatus::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a timesheet status that is not soft-deleted', function () {
        $timesheetStatus = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/timesheet-statuses/{$timesheetStatus->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete timesheet statuses', function () {
        $ids = TimesheetStatus::factory()->count(3)->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['deleted' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('timesheet_statuses', ['id' => $id]);
        }
    });

    test('bulk delete skips system statuses', function () {
        $system = TimesheetStatus::factory()->system(TimesheetStatus::KEY_REJECTED)->create();
        $custom = TimesheetStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses/bulk/delete', ['ids' => [$system->id, $custom->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$custom->id],
                'skipped' => [$system->id],
            ]);

        $this->assertDatabaseHas('timesheet_statuses', [
            'id' => $system->id,
            'deleted_at' => null,
        ]);
    });

    test('bulk delete fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson(['deleted' => [], 'skipped' => [99999]]);
    });

    test('user without permission cannot bulk delete timesheet statuses', function () {
        $ids = TimesheetStatus::factory()->count(2)->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/timesheet-statuses/bulk/delete', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore timesheet statuses', function () {
        $ids = TimesheetStatus::factory()->count(3)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['restored' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('timesheet_statuses', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/timesheet-statuses/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk restore timesheet statuses', function () {
        $ids = TimesheetStatus::factory()->count(2)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/timesheet-statuses/bulk/restore', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export timesheet statuses', function () {
        TimesheetStatus::factory()->create(['title' => 'Exported']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/timesheet-statuses/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain('Exported');
    });

    test('exported cells that start with a formula character are neutralised', function () {
        TimesheetStatus::factory()->create(['title' => '=HYPERLINK("http://example.test")']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/timesheet-statuses/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export timesheet statuses', function () {
        $this->actingAs($this->normalUser())
            ->get('/timesheet-statuses/export')
            ->assertStatus(403);
    });
});

describe('seeder', function () {
    test('the seeder is idempotent and creates all system statuses', function () {
        $seeder = app(TimesheetStatusSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $seeder->seedForOrganisation($this->testOrganisation);

        expect(TimesheetStatus::count())->toBe(count(TimesheetStatus::SYSTEM_KEYS));

        foreach (TimesheetStatus::SYSTEM_KEYS as $key) {
            expect(TimesheetStatus::idForKey($key))->toBeInt();
        }
    });

    test('seeded statuses have readable colours', function () {
        app(TimesheetStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        TimesheetStatus::all()->each(function (TimesheetStatus $status): void {
            expect($status->text_colour)->not->toBe($status->background_colour);
        });
    });

    test('idForKey fails loudly when the status is missing', function () {
        expect(fn () => TimesheetStatus::idForKey(TimesheetStatus::KEY_DRAFT))
            ->toThrow(RuntimeException::class);
    });
});
