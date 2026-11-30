<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Milestone;
use App\Models\Project;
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

    $this->project = Project::factory()->create([
        'start_date' => '2026-12-01',
        'due_date' => '2027-02-28',
    ]);

    $this->base = "/projects/{$this->project->id}/milestones";
});

describe('index', function () {
    test('authenticated user with permission can list milestones', function () {
        Milestone::factory()->count(3)->for($this->project)->create();

        $this->actingAs($this->superAdminUser())
            ->get($this->base)
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones')
                ->has('project')
            );
    });

    test('the list only contains the milestones of this project', function () {
        $mine = Milestone::factory()->for($this->project)->create(['title' => 'Mine']);
        $other = Project::factory()->create();
        Milestone::factory()->for($other)->create(['title' => 'Not mine']);

        $this->actingAs($this->superAdminUser())
            ->get($this->base)
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones.data', 1)
                ->where('milestones.data.0.id', $mine->id)
            );
    });

    test('the state filter returns only matching milestones', function () {
        Milestone::factory()->for($this->project)->completed()->create();
        $overdue = Milestone::factory()->for($this->project)->overdue()->create();

        $this->actingAs($this->superAdminUser())
            ->get($this->base.'?state=overdue')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones.data', 1)
                ->where('milestones.data.0.id', $overdue->id)
            );
    });

    test('unauthenticated user cannot list milestones', function () {
        $this->get($this->base)
            ->assertRedirect('/login');
    });

    test('user without permission cannot list milestones', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get($this->base)
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get($this->base.'/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Create', false)
                ->where('project.start_date', '2026-12-01')
                ->where('project.due_date', '2027-02-28')
            );
    });

    test('user without permission cannot view create form', function () {
        $this->actingAs($this->normalUser())
            ->get($this->base.'/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a milestone', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson($this->base, [
                'title' => 'Design sign-off',
                'description' => 'New page designs approved.',
                'due_date' => '2026-12-18',
            ])
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Design sign-off']);

        $milestone = Milestone::where('title', 'Design sign-off')->firstOrFail();

        expect($milestone->project_id)->toBe($this->project->id)
            ->and($milestone->created_by)->toBe($admin->id)
            ->and($milestone->completed_at)->toBeNull()
            ->and($milestone->due_date->toDateString())->toBe('2026-12-18');
    });

    test('the position defaults to the end of the project list', function () {
        Milestone::factory()->for($this->project)->create(['position' => 4]);

        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, [
                'title' => 'Last one',
                'due_date' => '2026-12-18',
            ])
            ->assertStatus(201);

        expect(Milestone::where('title', 'Last one')->value('position'))->toBe(5);
    });

    test('a request can never set the project or completed_at', function () {
        $other = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, [
                'title' => 'Sneaky',
                'due_date' => '2026-12-18',
                'project_id' => $other->id,
                'completed_at' => '2026-12-01 10:00:00',
            ])
            ->assertStatus(201);

        $milestone = Milestone::where('title', 'Sneaky')->firstOrFail();

        expect($milestone->project_id)->toBe($this->project->id)
            ->and($milestone->completed_at)->toBeNull();
    });

    test('a due date on the project start date is accepted', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, ['title' => 'Edge start', 'due_date' => '2026-12-01'])
            ->assertStatus(201);
    });

    test('a due date on the project due date is accepted', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, ['title' => 'Edge end', 'due_date' => '2027-02-28'])
            ->assertStatus(201);
    });

    test('validation fails when the due date is before the project start date', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, ['title' => 'Too early', 'due_date' => '2026-11-30'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('validation fails when the due date is after the project due date', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, ['title' => 'Too late', 'due_date' => '2027-03-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('any due date is accepted when the project has no dates', function () {
        $undated = Project::factory()->create(['start_date' => null, 'due_date' => null]);

        $this->actingAs($this->superAdminUser())
            ->postJson("/projects/{$undated->id}/milestones", ['title' => 'Anywhere', 'due_date' => '2031-06-01'])
            ->assertStatus(201);
    });

    test('only the start date limits the due date when the project has no due date', function () {
        $open = Project::factory()->create(['start_date' => '2026-12-01', 'due_date' => null]);
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson("/projects/{$open->id}/milestones", ['title' => 'Before', 'due_date' => '2026-11-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);

        $this->actingAs($admin)
            ->postJson("/projects/{$open->id}/milestones", ['title' => 'After', 'due_date' => '2030-01-01'])
            ->assertStatus(201);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'due_date']);
    });

    test('validation fails for an invalid due date', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, ['title' => 'Bad date', 'due_date' => 'not-a-date'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('validation fails for a negative position', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson($this->base, ['title' => 'Negative', 'due_date' => '2026-12-18', 'position' => -1])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['position']);
    });

    test('user without permission cannot create a milestone', function () {
        $this->actingAs($this->normalUser())
            ->postJson($this->base, ['title' => 'Nope', 'due_date' => '2026-12-18'])
            ->assertStatus(403);
    });

    test('creating under a project that does not exist returns 404', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/projects/99999/milestones', ['title' => 'Nope', 'due_date' => '2026-12-18'])
            ->assertStatus(404);
    });

    test('logs milestone creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson($this->base, ['title' => 'Logged', 'due_date' => '2026-12-18'])
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_MILESTONE)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/{$milestone->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Show', false)
                ->has('milestone')
            );
    });

    test('user without permission cannot view a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("{$this->base}/{$milestone->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent milestone', function () {
        $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/99999")
            ->assertStatus(404);
    });

    test('show returns 404 for a milestone that belongs to another project', function () {
        $other = Project::factory()->create();
        $foreign = Milestone::factory()->for($other)->create();

        $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/{$foreign->id}")
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/{$milestone->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/{$milestone->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Edit', false)
                ->has('milestone')
                ->has('project')
            );
    });

    test('user without permission cannot view edit form', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->normalUser())
            ->get("{$this->base}/{$milestone->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->putJson("{$this->base}/{$milestone->id}", ['description' => 'New'])
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New']);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => 'New',
        ]);
    });

    test('patch verb also updates a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create(['description' => 'Old']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("{$this->base}/{$milestone->id}", ['description' => 'Patched'])
            ->assertStatus(200);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => 'Patched',
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $milestone = Milestone::factory()->for($this->project)->create(['description' => 'Keep me']);

        $this->actingAs($this->superAdminUser())
            ->putJson("{$this->base}/{$milestone->id}", ['title' => 'Renamed'])
            ->assertStatus(200);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'title' => 'Renamed',
            'description' => 'Keep me',
        ]);
    });

    test('nullable fields can be cleared by passing null', function () {
        $milestone = Milestone::factory()->for($this->project)->create(['description' => 'Some notes.']);

        $this->actingAs($this->superAdminUser())
            ->putJson("{$this->base}/{$milestone->id}", ['description' => null])
            ->assertStatus(200);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => null,
        ]);
    });

    test('a request can never change the project or completed_at', function () {
        $milestone = Milestone::factory()->for($this->project)->create();
        $other = Project::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->putJson("{$this->base}/{$milestone->id}", [
                'title' => 'Still here',
                'project_id' => $other->id,
                'completed_at' => '2026-12-01 10:00:00',
            ])
            ->assertStatus(200);

        $milestone->refresh();

        expect($milestone->project_id)->toBe($this->project->id)
            ->and($milestone->completed_at)->toBeNull();
    });

    test('the due date can be moved inside the project dates', function () {
        $milestone = Milestone::factory()->for($this->project)->create(['due_date' => '2026-12-18']);

        $this->actingAs($this->superAdminUser())
            ->putJson("{$this->base}/{$milestone->id}", ['due_date' => '2027-01-15'])
            ->assertStatus(200);

        expect($milestone->refresh()->due_date->toDateString())->toBe('2027-01-15');
    });

    test('update fails validation when the due date moves outside the project dates', function () {
        $milestone = Milestone::factory()->for($this->project)->create(['due_date' => '2026-12-18']);
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->putJson("{$this->base}/{$milestone->id}", ['due_date' => '2026-11-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);

        $this->actingAs($admin)
            ->putJson("{$this->base}/{$milestone->id}", ['due_date' => '2027-06-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('user without permission cannot update a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->normalUser())
            ->putJson("{$this->base}/{$milestone->id}", ['description' => 'Nope'])
            ->assertStatus(403);
    });

    test('a milestone of another project cannot be updated through this project', function () {
        $other = Project::factory()->create();
        $foreign = Milestone::factory()->for($other)->create(['description' => 'Original']);

        $this->actingAs($this->superAdminUser())
            ->putJson("{$this->base}/{$foreign->id}", ['description' => 'Changed'])
            ->assertStatus(404);

        $this->assertDatabaseHas('milestones', [
            'id' => $foreign->id,
            'description' => 'Original',
        ]);
    });

    test('logs milestone updates with actor id', function () {
        $actor = $this->adminUser();
        $milestone = Milestone::factory()->for($this->project)->create(['description' => 'Old']);

        $this->actingAs($actor)
            ->putJson("{$this->base}/{$milestone->id}", ['description' => 'New'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_MILESTONE)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("{$this->base}/{$milestone->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('milestones', ['id' => $milestone->id]);
    });

    test('user without permission cannot soft delete a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("{$this->base}/{$milestone->id}")
            ->assertStatus(403);
    });

    test('a milestone of another project cannot be deleted through this project', function () {
        $other = Project::factory()->create();
        $foreign = Milestone::factory()->for($other)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("{$this->base}/{$foreign->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('milestones', [
            'id' => $foreign->id,
            'deleted_at' => null,
        ]);
    });

    test('destroy returns 404 for a non-existent milestone', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson("{$this->base}/99999")
            ->assertStatus(404);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/{$milestone->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("{$this->base}/{$milestone->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a milestone that is not soft-deleted', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/{$milestone->id}/restore")
            ->assertStatus(404);
    });

    test('restore returns 404 for a soft-deleted milestone of another project', function () {
        $other = Project::factory()->create();
        $foreign = Milestone::factory()->for($other)->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/{$foreign->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("{$this->base}/{$milestone->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('milestones', ['id' => $milestone->id]);
    });

    test('user without permission cannot force delete a milestone', function () {
        $milestone = Milestone::factory()->for($this->project)->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("{$this->base}/{$milestone->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a milestone that is not soft-deleted', function () {
        $milestone = Milestone::factory()->for($this->project)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("{$this->base}/{$milestone->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete milestones', function () {
        $ids = Milestone::factory()->count(3)->for($this->project)->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/delete", ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['deleted' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('milestones', ['id' => $id]);
        }
    });

    test('bulk delete skips milestones of another project', function () {
        $mine = Milestone::factory()->for($this->project)->create();
        $other = Project::factory()->create();
        $foreign = Milestone::factory()->for($other)->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/delete", ['ids' => [$mine->id, $foreign->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$mine->id],
                'skipped' => [$foreign->id],
            ]);

        $this->assertDatabaseHas('milestones', [
            'id' => $foreign->id,
            'deleted_at' => null,
        ]);
    });

    test('bulk delete fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/delete", ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/delete", ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson(['deleted' => [], 'skipped' => [99999]]);
    });

    test('user without permission cannot bulk delete milestones', function () {
        $ids = Milestone::factory()->count(2)->for($this->project)->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson("{$this->base}/bulk/delete", ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore milestones', function () {
        $ids = Milestone::factory()->count(3)->for($this->project)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/restore", ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['restored' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('milestones', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore skips milestones of another project', function () {
        $other = Project::factory()->create();
        $foreign = Milestone::factory()->for($other)->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/restore", ['ids' => [$foreign->id]])
            ->assertStatus(200)
            ->assertJson(['restored' => [], 'skipped' => [$foreign->id]]);

        $this->assertSoftDeleted('milestones', ['id' => $foreign->id]);
    });

    test('bulk restore fails validation with empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson("{$this->base}/bulk/restore", ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk restore milestones', function () {
        $ids = Milestone::factory()->count(2)->for($this->project)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson("{$this->base}/bulk/restore", ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export milestones', function () {
        Milestone::factory()->for($this->project)->create(['title' => 'Exported Milestone']);

        $response = $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/export")
            ->assertStatus(200);

        expect($response->streamedContent())->toContain('Exported Milestone');
    });

    test('the export only contains the milestones of this project', function () {
        Milestone::factory()->for($this->project)->create(['title' => 'In this project']);
        $other = Project::factory()->create();
        Milestone::factory()->for($other)->create(['title' => 'In another project']);

        $content = $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/export")
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('In this project')
            ->and($content)->not->toContain('In another project');
    });

    test('exported cells that start with a formula character are neutralised', function () {
        Milestone::factory()->for($this->project)->create(['title' => '=HYPERLINK("http://example.test")']);

        $response = $this->actingAs($this->superAdminUser())
            ->get("{$this->base}/export")
            ->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export milestones', function () {
        $this->actingAs($this->normalUser())
            ->get("{$this->base}/export")
            ->assertStatus(403);
    });
});

describe('state', function () {
    test('state is derived from completed_at and due_date', function () {
        $undated = Project::factory()->create(['start_date' => null, 'due_date' => null]);

        $completed = Milestone::factory()->for($undated)->completed()->create(['due_date' => now()->subDays(3)->toDateString()]);
        $overdue = Milestone::factory()->for($undated)->overdue()->create();
        $dueToday = Milestone::factory()->for($undated)->create(['due_date' => now()->toDateString()]);
        $upcoming = Milestone::factory()->for($undated)->create(['due_date' => now()->addDays(10)->toDateString()]);

        expect($completed->state())->toBe(Milestone::STATE_COMPLETED)
            ->and($overdue->state())->toBe(Milestone::STATE_OVERDUE)
            ->and($dueToday->state())->toBe(Milestone::STATE_UPCOMING)
            ->and($upcoming->state())->toBe(Milestone::STATE_UPCOMING);
    });

    test('a project exposes its milestones ordered by due date', function () {
        $late = Milestone::factory()->for($this->project)->create(['due_date' => '2027-02-01']);
        $early = Milestone::factory()->for($this->project)->create(['due_date' => '2026-12-05']);

        expect($this->project->milestones->pluck('id')->all())->toBe([$early->id, $late->id]);
    });
});

describe('seeder', function () {
    test('the project seeder creates milestones inside each project and is idempotent', function () {
        $this->superAdminUser();

        $seeder = app(ProjectSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $ids = Milestone::orderBy('id')->pluck('id')->all();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect(Milestone::count())->toBe(6)
            ->and(Milestone::orderBy('id')->pluck('id')->all())->toBe($ids);

        Project::query()->with('milestones')->whereIn('name', ['Website Refresh', 'Customer Onboarding Programme'])->get()
            ->each(function (Project $project): void {
                expect($project->milestones)->toHaveCount(3);

                foreach ($project->milestones as $milestone) {
                    expect($milestone->due_date->toDateString())
                        ->toBeGreaterThanOrEqual($project->start_date->toDateString())
                        ->toBeLessThanOrEqual($project->due_date->toDateString());
                }
            });
    });

    test('re-seeding never un-completes a milestone', function () {
        $this->superAdminUser();

        $seeder = app(ProjectSeeder::class);
        $seeder->seedForOrganisation($this->testOrganisation);

        $milestone = Milestone::where('title', 'Onboarding guide published')->firstOrFail();
        $milestone->forceFill(['completed_at' => now()])->save();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect($milestone->refresh()->completed_at)->not->toBeNull();
    });
});