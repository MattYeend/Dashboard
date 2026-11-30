<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Project;
use App\Models\ProjectStatus;
use Database\Seeders\ProjectSeeder;
use Database\Seeders\ProjectStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    // A project always has a status. TestCase::setUp() has already made the
    // test organisation current, so the BelongsToOrganisation check passes.
    app(ProjectStatusSeeder::class)->seedForOrganisation($this->testOrganisation);
});

describe('index', function () {
    test('authenticated user with permission can list projects', function () {
        $superAdmin = $this->superAdminUser();

        Project::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/projects')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Projects/Index', false)
                ->has('projects')
            );
    });

    test('unauthenticated user cannot list projects', function () {
        $this->get('/projects')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list projects', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/projects')
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/projects/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Projects/Create', false)
            );
    });

    test('user without permission cannot view create form', function () {
        $this->actingAs($this->normalUser())
            ->get('/projects/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a project', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/projects', [
                'name' => 'Website Refresh',
                'description' => 'Refresh the public website.',
                'owner_id' => $admin->id,
                'start_date' => '2026-12-01',
                'due_date' => '2027-02-28',
                'budget_hours' => 120,
            ])
            ->assertStatus(201)
            ->assertJsonFragment(['name' => 'Website Refresh']);

        $project = Project::where('name', 'Website Refresh')->firstOrFail();

        expect($project->code)->toStartWith('PRJ-')
            ->and($project->status_id)->toBe(ProjectStatus::idForKey(ProjectStatus::KEY_PLANNING))
            ->and($project->owner_id)->toBe($admin->id)
            ->and($project->created_by)->toBe($admin->id);
    });

    test('a request can never set the code or the status', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/projects', [
                'name' => 'Sneaky',
                'owner_id' => $admin->id,
                'code' => 'HACKED',
                'status_id' => ProjectStatus::idForKey(ProjectStatus::KEY_COMPLETED),
            ])
            ->assertStatus(201);

        $project = Project::where('name', 'Sneaky')->firstOrFail();

        expect($project->code)->toStartWith('PRJ-')
            ->and($project->code)->not->toBe('HACKED')
            ->and($project->status_id)->toBe(ProjectStatus::idForKey(ProjectStatus::KEY_PLANNING));
    });

    test('generated codes are unique', function () {
        $admin = $this->superAdminUser();

        Project::factory()->count(5)->create();

        expect(Project::pluck('code')->unique()->count())->toBe(5);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/projects', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'owner_id']);
    });

    test('validation fails when the due date is before the start date', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/projects', [
                'name' => 'Backwards',
                'owner_id' => $admin->id,
                'start_date' => '2026-12-10',
                'due_date' => '2026-12-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('a due date equal to the start date is accepted', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/projects', [
                'name' => 'Same Day',
                'owner_id' => $admin->id,
                'start_date' => '2026-12-10',
                'due_date' => '2026-12-10',
            ])
            ->assertStatus(201);
    });

    test('validation fails for negative budget hours', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/projects', [
                'name' => 'Negative',
                'owner_id' => $admin->id,
                'budget_hours' => -5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['budget_hours']);
    });

    test('validation fails when the owner does not exist', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/projects', [
                'name' => 'No Owner',
                'owner_id' => 99999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['owner_id']);
    });

    test('validation fails when the company does not exist', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/projects', [
                'name' => 'No Company',
                'owner_id' => $admin->id,
                'company_id' => 99999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company_id']);
    });

    test('user without permission cannot create a project', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($this->normalUser())
            ->postJson('/projects', [
                'name' => 'Website Refresh',
                'owner_id' => $admin->id,
            ])
            ->assertStatus(403);
    });

    test('logs project creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/projects', [
                'name' => 'Logged',
                'owner_id' => $actor->id,
            ])
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_PROJECT)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a project', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/projects/{$project->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Projects/Show', false)
                ->has('project')
            );
    });

    test('user without permission cannot view a project', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/projects/{$project->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent project', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/projects/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted project', function () {
        $project = Project::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/projects/{$project->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/projects/{$project->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Projects/Edit', false)
                ->has('project')
            );
    });

    test('a completed project cannot be edited', function () {
        $project = Project::factory()->completed()->create();

        $this->actingAs($this->adminUser())
            ->get("/projects/{$project->id}/edit")
            ->assertStatus(403);
    });

    test('user without permission cannot view edit form', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/projects/{$project->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a project', function () {
        $project = Project::factory()->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", ['description' => 'New'])
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New']);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'description' => 'New',
        ]);
    });

    test('patch verb also updates a project', function () {
        $project = Project::factory()->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/projects/{$project->id}", ['description' => 'Patched'])
            ->assertStatus(200);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'description' => 'Patched',
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $project = Project::factory()->create(['description' => 'Keep me']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", ['name' => 'Renamed'])
            ->assertStatus(200);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => 'Renamed',
            'description' => 'Keep me',
        ]);
    });

    test('nullable fields can be cleared by passing null', function () {
        $project = Project::factory()->create(['description' => 'Some notes.']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", ['description' => null])
            ->assertStatus(200);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'description' => null,
        ]);
    });

    test('a request can never change the code or the status', function () {
        $project = Project::factory()->create();
        $originalCode = $project->code;
        $originalStatus = $project->status_id;

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", [
                'name' => 'Still Planning',
                'code' => 'HACKED',
                'status_id' => ProjectStatus::idForKey(ProjectStatus::KEY_COMPLETED),
            ])
            ->assertStatus(200);

        $project->refresh();

        expect($project->code)->toBe($originalCode)
            ->and($project->status_id)->toBe($originalStatus);
    });

    test('update fails validation when the due date is before the submitted start date', function () {
        $project = Project::factory()->create([
            'start_date' => '2026-12-01',
            'due_date' => '2026-12-31',
        ]);

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", [
                'start_date' => '2027-01-10',
                'due_date' => '2027-01-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('update fails validation when the due date is before the stored start date', function () {
        $project = Project::factory()->create([
            'start_date' => '2026-12-10',
            'due_date' => '2026-12-31',
        ]);

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", ['due_date' => '2026-12-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('update fails validation when a later start date passes the stored due date', function () {
        $project = Project::factory()->create([
            'start_date' => '2026-12-01',
            'due_date' => '2026-12-10',
        ]);

        $this->actingAs($this->superAdminUser())
            ->putJson("/projects/{$project->id}", ['start_date' => '2026-12-20'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('active and on hold projects can be edited', function () {
        $active = Project::factory()->active()->create();
        $onHold = Project::factory()->onHold()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->putJson("/projects/{$active->id}", ['name' => 'Active Renamed'])
            ->assertStatus(200);

        $this->actingAs($admin)
            ->putJson("/projects/{$onHold->id}", ['name' => 'On Hold Renamed'])
            ->assertStatus(200);
    });

    test('completed and cancelled projects cannot be edited', function () {
        $completed = Project::factory()->completed()->create();
        $cancelled = Project::factory()->cancelled()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->putJson("/projects/{$completed->id}", ['name' => 'Nope'])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->putJson("/projects/{$cancelled->id}", ['name' => 'Nope'])
            ->assertStatus(403);
    });

    test('user without permission cannot update a project', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson("/projects/{$project->id}", ['description' => 'Nope'])
            ->assertStatus(403);
    });

    test('logs project updates with actor id', function () {
        $actor = $this->adminUser();
        $project = Project::factory()->create(['description' => 'Old']);

        $this->actingAs($actor)
            ->putJson("/projects/{$project->id}", ['description' => 'New'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_PROJECT)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('a planning project can be soft deleted', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/projects/{$project->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('projects', ['id' => $project->id]);
    });

    test('a cancelled project can be soft deleted', function () {
        $project = Project::factory()->cancelled()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/projects/{$project->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('projects', ['id' => $project->id]);
    });

    test('active, on hold and completed projects cannot be deleted', function () {
        $admin = $this->superAdminUser();

        foreach ([
            Project::factory()->active()->create(),
            Project::factory()->onHold()->create(),
            Project::factory()->completed()->create(),
        ] as $project) {
            $this->actingAs($admin)
                ->deleteJson("/projects/{$project->id}")
                ->assertStatus(403);

            $this->assertDatabaseHas('projects', [
                'id' => $project->id,
                'deleted_at' => null,
            ]);
        }
    });

    test('user without permission cannot soft delete a project', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/projects/{$project->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent project', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/projects/99999')
            ->assertStatus(404);
    });

    test('the policy hides delete for an admin when the status does not allow it', function () {
        $project = Project::factory()->active()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/projects/{$project->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'deleted_at' => null,
        ]);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted project', function () {
        $project = Project::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/projects/{$project->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a project', function () {
        $project = Project::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/projects/{$project->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a project that is not soft-deleted', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/projects/{$project->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a project', function () {
        $project = Project::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/projects/{$project->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    });

    test('user without permission cannot force delete a project', function () {
        $project = Project::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/projects/{$project->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a project that is not soft-deleted', function () {
        $project = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/projects/{$project->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete projects', function () {
        $ids = Project::factory()->count(3)->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['deleted' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('projects', ['id' => $id]);
        }
    });

    test('bulk delete skips projects whose status does not allow deletion', function () {
        $active = Project::factory()->active()->create();
        $planning = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/bulk/delete', ['ids' => [$active->id, $planning->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$planning->id],
                'skipped' => [$active->id],
            ]);

        $this->assertDatabaseHas('projects', [
            'id' => $active->id,
            'deleted_at' => null,
        ]);
    });

    test('bulk delete fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson(['deleted' => [], 'skipped' => [99999]]);
    });

    test('user without permission cannot bulk delete projects', function () {
        $ids = Project::factory()->count(2)->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/projects/bulk/delete', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore projects', function () {
        $ids = Project::factory()->count(3)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['restored' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('projects', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk restore projects', function () {
        $ids = Project::factory()->count(2)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/projects/bulk/restore', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export projects', function () {
        $project = Project::factory()->create(['name' => 'Exported Project']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/projects/export')
            ->assertStatus(200);

        $content = $response->streamedContent();

        expect($content)->toContain('Exported Project')
            ->and($content)->toContain($project->code);
    });

    test('exported cells that start with a formula character are neutralised', function () {
        Project::factory()->create(['name' => '=HYPERLINK("http://example.test")']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/projects/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export projects', function () {
        $this->actingAs($this->normalUser())
            ->get('/projects/export')
            ->assertStatus(403);
    });
});

describe('seeder', function () {
    test('the seeder is idempotent and keeps project codes stable', function () {
        $this->superAdminUser();

        $seeder = app(ProjectSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $codes = Project::orderBy('id')->pluck('code')->all();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect(Project::count())->toBe(2)
            ->and(Project::orderBy('id')->pluck('code')->all())->toBe($codes);
    });
});
