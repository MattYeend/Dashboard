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

/**
 * A project with a fixed date window, so due dates in the tests below can be
 * written as literals.
 */
function milestoneProject(): Project
{
    return Project::factory()->create([
        'start_date' => '2026-12-01',
        'due_date' => '2027-02-28',
    ]);
}

describe('index', function () {
    test('authenticated user with permission can list milestones', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        Milestone::factory()->count(3)->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones')
                ->has('project')
            );
    });

    test('the list only contains the milestones of this project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();

        $mine = Milestone::factory()->create(['project_id' => $project->id, 'title' => 'Mine']);
        Milestone::factory()->create(['project_id' => $otherProject->id, 'title' => 'Not mine']);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones.data', 1)
                ->where('milestones.data.0.id', $mine->id)
            );
    });

    test('the state filter returns only matching milestones', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        Milestone::factory()->completed()->create(['project_id' => $project->id]);
        $overdue = Milestone::factory()->overdue()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones?state=overdue")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones.data', 1)
                ->where('milestones.data.0.id', $overdue->id)
            );
    });

    test('unauthenticated user cannot list milestones', function () {
        $project = milestoneProject();

        $this->get("/projects/{$project->id}/milestones")
            ->assertRedirect('/login');
    });

    test('user without permission cannot list milestones', function () {
        $user = $this->userWithNoPermissions();
        $project = milestoneProject();

        $this->actingAs($user)
            ->get("/projects/{$project->id}/milestones")
            ->assertStatus(403);
    });

    test('index returns 404 for a non-existent project', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/projects/99999/milestones')
            ->assertStatus(404);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/create")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Create', false)
                ->where('project.start_date', '2026-12-01')
                ->where('project.due_date', '2027-02-28')
            );
    });

    test('unauthenticated user cannot view create form', function () {
        $project = milestoneProject();

        $this->get("/projects/{$project->id}/milestones/create")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view create form', function () {
        $user = $this->normalUser();
        $project = milestoneProject();

        $this->actingAs($user)
            ->get("/projects/{$project->id}/milestones/create")
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Design sign-off',
                'description' => 'New page designs approved.',
                'due_date' => '2026-12-18',
            ])
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Design sign-off']);

        $milestone = Milestone::where('title', 'Design sign-off')->firstOrFail();

        expect($milestone->project_id)->toBe($project->id)
            ->and($milestone->created_by)->toBe($superAdmin->id)
            ->and($milestone->completed_at)->toBeNull()
            ->and($milestone->due_date->toDateString())->toBe('2026-12-18');
    });

    test('the position defaults to the end of the project list', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        Milestone::factory()->create(['project_id' => $project->id, 'position' => 4]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Last one',
                'due_date' => '2026-12-18',
            ])
            ->assertStatus(201);

        expect(Milestone::where('title', 'Last one')->value('position'))->toBe(5);
    });

    test('a request can never set the project or completed_at', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Sneaky',
                'due_date' => '2026-12-18',
                'project_id' => $otherProject->id,
                'completed_at' => '2026-12-01 10:00:00',
            ])
            ->assertStatus(201);

        $milestone = Milestone::where('title', 'Sneaky')->firstOrFail();

        expect($milestone->project_id)->toBe($project->id)
            ->and($milestone->completed_at)->toBeNull();
    });

    test('a due date on the project start date is accepted', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Edge start',
                'due_date' => '2026-12-01',
            ])
            ->assertStatus(201);
    });

    test('a due date on the project due date is accepted', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Edge end',
                'due_date' => '2027-02-28',
            ])
            ->assertStatus(201);
    });

    test('store fails validation when the due date is before the project start date', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Too early',
                'due_date' => '2026-11-30',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('store fails validation when the due date is after the project due date', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Too late',
                'due_date' => '2027-03-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('any due date is accepted when the project has no dates', function () {
        $superAdmin = $this->superAdminUser();
        $project = Project::factory()->create(['start_date' => null, 'due_date' => null]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Anywhere',
                'due_date' => '2031-06-01',
            ])
            ->assertStatus(201);
    });

    test('only the start date limits the due date when the project has no due date', function () {
        $superAdmin = $this->superAdminUser();
        $project = Project::factory()->create(['start_date' => '2026-12-01', 'due_date' => null]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Before',
                'due_date' => '2026-11-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'After',
                'due_date' => '2030-01-01',
            ])
            ->assertStatus(201);
    });

    test('store fails validation for an empty payload', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'due_date']);
    });

    test('store fails validation for an invalid due date', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Bad date',
                'due_date' => 'not-a-date',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('store fails validation for a negative position', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Negative',
                'due_date' => '2026-12-18',
                'position' => -1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['position']);
    });

    test('user without permission cannot create a milestone', function () {
        $user = $this->normalUser();
        $project = milestoneProject();

        $this->actingAs($user)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Blocked milestone',
                'due_date' => '2026-12-18',
            ])
            ->assertStatus(403);
    });

    test('store returns 404 when the project does not exist', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/projects/99999/milestones', [
                'title' => 'Orphaned milestone',
                'due_date' => '2026-12-18',
            ])
            ->assertStatus(404);
    });

    test('logs milestone creation with actor id', function () {
        $actor = $this->adminUser();
        $project = milestoneProject();

        $this->actingAs($actor)
            ->postJson("/projects/{$project->id}/milestones", [
                'title' => 'Logged',
                'due_date' => '2026-12-18',
            ])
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
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Show', false)
                ->has('milestone')
            );
    });

    test('unauthenticated user cannot view a milestone', function () {
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->get("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view a milestone', function () {
        $user = $this->userWithNoPermissions();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->get("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/99999")
            ->assertStatus(404);
    });

    test('show returns 404 when the milestone belongs to a different project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $milestone = Milestone::factory()->create(['project_id' => $otherProject->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/{$milestone->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Edit', false)
                ->has('milestone')
                ->has('project')
            );
    });

    test('unauthenticated user cannot view edit form', function () {
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->get("/projects/{$project->id}/milestones/{$milestone->id}/edit")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view edit form', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->get("/projects/{$project->id}/milestones/{$milestone->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'description' => 'Old description',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['description' => 'New description'])
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New description']);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => 'New description',
        ]);
    });

    test('patch verb also updates a milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'description' => 'Old description',
        ]);

        $this->actingAs($superAdmin)
            ->patchJson("/projects/{$project->id}/milestones/{$milestone->id}", ['description' => 'Patched description'])
            ->assertStatus(200);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => 'Patched description',
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'description' => 'Keep me',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['title' => 'Renamed'])
            ->assertStatus(200);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'title' => 'Renamed',
            'description' => 'Keep me',
        ]);
    });

    test('nullable fields can be cleared by passing null', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'description' => 'Some notes.',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['description' => null])
            ->assertStatus(200);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => null,
        ]);
    });

    test('a request can never change the project or completed_at', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", [
                'title' => 'Still here',
                'project_id' => $otherProject->id,
                'completed_at' => '2026-12-01 10:00:00',
            ])
            ->assertStatus(200);

        $milestone->refresh();

        expect($milestone->project_id)->toBe($project->id)
            ->and($milestone->completed_at)->toBeNull();
    });

    test('the due date can be moved inside the project dates', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'due_date' => '2026-12-18',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['due_date' => '2027-01-15'])
            ->assertStatus(200);

        expect($milestone->refresh()->due_date->toDateString())->toBe('2027-01-15');
    });

    test('update fails validation when the due date moves outside the project dates', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'due_date' => '2026-12-18',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['due_date' => '2026-11-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['due_date' => '2027-06-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date']);
    });

    test('user without permission cannot update a milestone', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['description' => 'Blocked update'])
            ->assertStatus(403);
    });

    test('update returns 404 when the milestone belongs to a different project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $milestone = Milestone::factory()->create([
            'project_id' => $otherProject->id,
            'description' => 'Original',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['description' => 'Should not apply'])
            ->assertStatus(404);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'description' => 'Original',
        ]);
    });

    test('logs milestone updates with actor id', function () {
        $actor = $this->adminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create([
            'project_id' => $project->id,
            'description' => 'Old description',
        ]);

        $this->actingAs($actor)
            ->putJson("/projects/{$project->id}/milestones/{$milestone->id}", ['description' => 'New description'])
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
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->deleteJson("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('milestones', ['id' => $milestone->id]);
    });

    test('user without permission cannot soft delete a milestone', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->deleteJson("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->deleteJson("/projects/{$project->id}/milestones/99999")
            ->assertStatus(404);
    });

    test('destroy returns 404 when the milestone belongs to a different project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $milestone = Milestone::factory()->create(['project_id' => $otherProject->id]);

        $this->actingAs($superAdmin)
            ->deleteJson("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'deleted_at' => null,
        ]);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/{$milestone->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('milestones', [
            'id' => $milestone->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a milestone', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->postJson("/projects/{$project->id}/milestones/{$milestone->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a milestone that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/{$milestone->id}/restore")
            ->assertStatus(404);
    });

    test('restore returns 404 for a soft-deleted milestone of a different project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $milestone = Milestone::factory()->deleted()->create(['project_id' => $otherProject->id]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/{$milestone->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->deleteJson("/projects/{$project->id}/milestones/{$milestone->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('milestones', ['id' => $milestone->id]);
    });

    test('user without permission cannot force delete a milestone', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->deleteJson("/projects/{$project->id}/milestones/{$milestone->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a milestone that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->deleteJson("/projects/{$project->id}/milestones/{$milestone->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete milestones', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestones = Milestone::factory()->count(3)->create(['project_id' => $project->id]);
        $ids = $milestones->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/delete", ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('milestones', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/delete", ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/delete", ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('bulk delete skips ids belonging to a different project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $mine = Milestone::factory()->create(['project_id' => $project->id]);
        $foreignMilestone = Milestone::factory()->create(['project_id' => $otherProject->id]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/delete", [
                'ids' => [$mine->id, $foreignMilestone->id],
            ])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$mine->id],
                'skipped' => [$foreignMilestone->id],
            ]);

        $this->assertDatabaseHas('milestones', [
            'id' => $foreignMilestone->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot bulk delete milestones', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestones = Milestone::factory()->count(2)->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->postJson("/projects/{$project->id}/milestones/bulk/delete", [
                'ids' => $milestones->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore milestones', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestones = Milestone::factory()->count(3)->deleted()->create(['project_id' => $project->id]);
        $ids = $milestones->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/restore", ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('milestones', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/restore", ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/restore", ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('bulk restore skips ids belonging to a different project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();
        $foreignMilestone = Milestone::factory()->deleted()->create(['project_id' => $otherProject->id]);

        $this->actingAs($superAdmin)
            ->postJson("/projects/{$project->id}/milestones/bulk/restore", ['ids' => [$foreignMilestone->id]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [$foreignMilestone->id],
            ]);

        $this->assertSoftDeleted('milestones', ['id' => $foreignMilestone->id]);
    });

    test('user without permission cannot bulk restore milestones', function () {
        $user = $this->normalUser();
        $project = milestoneProject();
        $milestones = Milestone::factory()->count(2)->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($user)
            ->postJson("/projects/{$project->id}/milestones/bulk/restore", [
                'ids' => $milestones->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export milestones', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        Milestone::factory()->create([
            'project_id' => $project->id,
            'title' => 'Exported Milestone',
        ]);

        $response = $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/export")
            ->assertStatus(200);

        expect($response->streamedContent())->toContain('Exported Milestone');
    });

    test('the export only contains the milestones of this project', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $otherProject = Project::factory()->create();

        Milestone::factory()->create(['project_id' => $project->id, 'title' => 'In this project']);
        Milestone::factory()->create(['project_id' => $otherProject->id, 'title' => 'In another project']);

        $content = $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/export")
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('In this project')
            ->and($content)->not->toContain('In another project');
    });

    test('exported cells that start with a formula character are neutralised', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        Milestone::factory()->create([
            'project_id' => $project->id,
            'title' => '=HYPERLINK("http://example.test")',
        ]);

        $response = $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/export")
            ->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export milestones', function () {
        $user = $this->normalUser();
        $project = milestoneProject();

        $this->actingAs($user)
            ->get("/projects/{$project->id}/milestones/export")
            ->assertStatus(403);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted milestones', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();

        Milestone::factory()->count(2)->create(['project_id' => $project->id]);
        $trashed = Milestone::factory()->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Milestones/Index', false)
                ->has('milestones.data', 2)
            );

        $this->assertSoftDeleted('milestones', ['id' => $trashed->id]);
    });

    test('show returns 404 for a soft-deleted milestone', function () {
        $superAdmin = $this->superAdminUser();
        $project = milestoneProject();
        $milestone = Milestone::factory()->deleted()->create(['project_id' => $project->id]);

        $this->actingAs($superAdmin)
            ->get("/projects/{$project->id}/milestones/{$milestone->id}")
            ->assertStatus(404);
    });
});

describe('state', function () {
    test('state is derived from completed_at and due_date', function () {
        $project = Project::factory()->create(['start_date' => null, 'due_date' => null]);

        $completed = Milestone::factory()->completed()->create([
            'project_id' => $project->id,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);
        $overdue = Milestone::factory()->overdue()->create(['project_id' => $project->id]);
        $dueToday = Milestone::factory()->create([
            'project_id' => $project->id,
            'due_date' => now()->toDateString(),
        ]);
        $upcoming = Milestone::factory()->create([
            'project_id' => $project->id,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        expect($completed->state())->toBe(Milestone::STATE_COMPLETED)
            ->and($overdue->state())->toBe(Milestone::STATE_OVERDUE)
            ->and($dueToday->state())->toBe(Milestone::STATE_UPCOMING)
            ->and($upcoming->state())->toBe(Milestone::STATE_UPCOMING);
    });

    test('a project exposes its milestones ordered by due date', function () {
        $project = milestoneProject();

        $late = Milestone::factory()->create(['project_id' => $project->id, 'due_date' => '2027-02-01']);
        $early = Milestone::factory()->create(['project_id' => $project->id, 'due_date' => '2026-12-05']);

        expect($project->milestones->pluck('id')->all())->toBe([$early->id, $late->id]);
    });
});

describe('seeder', function () {
    test('the project seeder creates milestones inside each project and is idempotent', function () {
        $this->superAdminUser();
        app(ProjectStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        $seeder = app(ProjectSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $ids = Milestone::orderBy('id')->pluck('id')->all();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect(Milestone::count())->toBe(6)
            ->and(Milestone::orderBy('id')->pluck('id')->all())->toBe($ids);

        Project::query()
            ->with('milestones')
            ->whereIn('name', ['Website Refresh', 'Customer Onboarding Programme'])
            ->get()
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
        app(ProjectStatusSeeder::class)->seedForOrganisation($this->testOrganisation);

        $seeder = app(ProjectSeeder::class);
        $seeder->seedForOrganisation($this->testOrganisation);

        $milestone = Milestone::where('title', 'Onboarding guide published')->firstOrFail();
        $milestone->forceFill(['completed_at' => now()])->save();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect($milestone->refresh()->completed_at)->not->toBeNull();
    });
});
