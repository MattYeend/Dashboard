<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\ProjectStatus;
use Database\Seeders\ProjectStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

describe('index', function () {
    test('authenticated user with permission can list project statuses', function () {
        $superAdmin = $this->superAdminUser();

        ProjectStatus::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/project-statuses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ProjectStatuses/Index', false)
                ->has('projectStatuses')
            );
    });

    test('unauthenticated user cannot list project statuses', function () {
        $this->get('/project-statuses')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list project statuses', function () {
        $user = $this->userWithNoPermissions();

        $this->actingAs($user)
            ->get('/project-statuses')
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/project-statuses/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ProjectStatuses/Create', false)
            );
    });

    test('user without permission cannot view create form', function () {
        $this->actingAs($this->normalUser())
            ->get('/project-statuses/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a project status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/project-statuses', [
                'title' => 'Awaiting Approval',
                'description' => 'Waiting for sign off.',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Awaiting Approval']);

        $this->assertDatabaseHas('project_statuses', [
            'title' => 'Awaiting Approval',
            'system_key' => null,
            'created_by' => $superAdmin->id,
        ]);
    });

    test('a request can never set the system key', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses', [
                'title' => 'Sneaky',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
                'system_key' => 'planning',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('project_statuses', [
            'title' => 'Sneaky',
            'system_key' => null,
        ]);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('colours fall back to defaults when omitted', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses', ['title' => 'Defaults'])
            ->assertStatus(201);

        $this->assertDatabaseHas('project_statuses', [
            'title' => 'Defaults',
            'background_colour' => '#e2e8f0',
            'text_colour' => '#1a202c',
        ]);
    });

    test('validation fails for an invalid colour', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses', [
                'title' => 'Bad Colour',
                'background_colour' => 'red',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour']);
    });

    test('validation fails for a duplicate title', function () {
        ProjectStatus::factory()->create(['title' => 'Duplicate']);

        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses', [
                'title' => 'Duplicate',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('user without permission cannot create a project status', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/project-statuses', [
                'title' => 'Awaiting Approval',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(403);
    });

    test('logs project status creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/project-statuses', [
                'title' => 'Logged',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_PROJECT_STATUS)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a project status', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/project-statuses/{$projectStatus->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ProjectStatuses/Show', false)
                ->has('projectStatus')
            );
    });

    test('user without permission cannot view a project status', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/project-statuses/{$projectStatus->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent project status', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/project-statuses/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted project status', function () {
        $projectStatus = ProjectStatus::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/project-statuses/{$projectStatus->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/project-statuses/{$projectStatus->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ProjectStatuses/Edit', false)
                ->has('projectStatus')
            );
    });

    test('user without permission cannot view edit form', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/project-statuses/{$projectStatus->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a project status', function () {
        $projectStatus = ProjectStatus::factory()->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/project-statuses/{$projectStatus->id}", ['description' => 'New'])
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New']);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $projectStatus->id,
            'description' => 'New',
        ]);
    });

    test('patch verb also updates a project status', function () {
        $projectStatus = ProjectStatus::factory()->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/project-statuses/{$projectStatus->id}", ['description' => 'Patched'])
            ->assertStatus(200);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $projectStatus->id,
            'description' => 'Patched',
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $projectStatus = ProjectStatus::factory()->create(['description' => 'Keep me']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/project-statuses/{$projectStatus->id}", ['title' => 'Renamed'])
            ->assertStatus(200);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $projectStatus->id,
            'title' => 'Renamed',
            'description' => 'Keep me',
        ]);
    });

    test('a project status can keep its own title', function () {
        $projectStatus = ProjectStatus::factory()->create(['title' => 'Same Title']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/project-statuses/{$projectStatus->id}", ['title' => 'Same Title'])
            ->assertStatus(200);
    });

    test('update fails validation when the title belongs to another status', function () {
        ProjectStatus::factory()->create(['title' => 'Taken']);
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->putJson("/project-statuses/{$projectStatus->id}", ['title' => 'Taken'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('a system status can change colours but not its title', function () {
        $projectStatus = ProjectStatus::factory()->system(ProjectStatus::KEY_ACTIVE)->create([
            'title' => 'Active',
            'background_colour' => '#16a34a',
        ]);

        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->putJson("/project-statuses/{$projectStatus->id}", ['background_colour' => '#000000'])
            ->assertStatus(200);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $projectStatus->id,
            'background_colour' => '#000000',
        ]);

        $this->actingAs($admin)
            ->putJson("/project-statuses/{$projectStatus->id}", ['title' => 'Renamed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('user without permission cannot update a project status', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson("/project-statuses/{$projectStatus->id}", ['description' => 'Nope'])
            ->assertStatus(403);
    });

    test('logs project status updates with actor id', function () {
        $actor = $this->adminUser();
        $projectStatus = ProjectStatus::factory()->create(['description' => 'Old']);

        $this->actingAs($actor)
            ->putJson("/project-statuses/{$projectStatus->id}", ['description' => 'New'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_PROJECT_STATUS)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a project status', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/project-statuses/{$projectStatus->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('project_statuses', ['id' => $projectStatus->id]);
    });

    test('a system status cannot be deleted', function () {
        $projectStatus = ProjectStatus::factory()->system(ProjectStatus::KEY_COMPLETED)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/project-statuses/{$projectStatus->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $projectStatus->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot soft delete a project status', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/project-statuses/{$projectStatus->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent project status', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/project-statuses/99999')
            ->assertStatus(404);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted project status', function () {
        $projectStatus = ProjectStatus::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/project-statuses/{$projectStatus->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $projectStatus->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a project status', function () {
        $projectStatus = ProjectStatus::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/project-statuses/{$projectStatus->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a project status that is not soft-deleted', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/project-statuses/{$projectStatus->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a project status', function () {
        $projectStatus = ProjectStatus::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/project-statuses/{$projectStatus->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('project_statuses', ['id' => $projectStatus->id]);
    });

    test('user without permission cannot force delete a project status', function () {
        $projectStatus = ProjectStatus::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/project-statuses/{$projectStatus->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a project status that is not soft-deleted', function () {
        $projectStatus = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/project-statuses/{$projectStatus->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete project statuses', function () {
        $ids = ProjectStatus::factory()->count(3)->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['deleted' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('project_statuses', ['id' => $id]);
        }
    });

    test('bulk delete skips system statuses', function () {
        $system = ProjectStatus::factory()->system(ProjectStatus::KEY_CANCELLED)->create();
        $custom = ProjectStatus::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses/bulk/delete', ['ids' => [$system->id, $custom->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$custom->id],
                'skipped' => [$system->id],
            ]);

        $this->assertDatabaseHas('project_statuses', [
            'id' => $system->id,
            'deleted_at' => null,
        ]);
    });

    test('bulk delete fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson(['deleted' => [], 'skipped' => [99999]]);
    });

    test('user without permission cannot bulk delete project statuses', function () {
        $ids = ProjectStatus::factory()->count(2)->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/project-statuses/bulk/delete', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore project statuses', function () {
        $ids = ProjectStatus::factory()->count(3)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['restored' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('project_statuses', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/project-statuses/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk restore project statuses', function () {
        $ids = ProjectStatus::factory()->count(2)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/project-statuses/bulk/restore', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export project statuses', function () {
        ProjectStatus::factory()->create(['title' => 'Exported']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/project-statuses/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain('Exported');
    });

    test('exported cells that start with a formula character are neutralised', function () {
        ProjectStatus::factory()->create(['title' => '=HYPERLINK("http://example.test")']);

        $response = $this->actingAs($this->superAdminUser())
            ->get('/project-statuses/export')
            ->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export project statuses', function () {
        $this->actingAs($this->normalUser())
            ->get('/project-statuses/export')
            ->assertStatus(403);
    });
});

describe('seeder', function () {
    test('the seeder is idempotent and creates all system statuses', function () {
        $seeder = app(ProjectStatusSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $seeder->seedForOrganisation($this->testOrganisation);

        expect(ProjectStatus::count())->toBe(count(ProjectStatus::SYSTEM_KEYS));

        foreach (ProjectStatus::SYSTEM_KEYS as $key) {
            expect(ProjectStatus::idForKey($key))->toBeInt();
        }
    });

    test('idForKey fails loudly when the status is missing', function () {
        expect(fn () => ProjectStatus::idForKey(ProjectStatus::KEY_ACTIVE))
            ->toThrow(RuntimeException::class);
    });
});
