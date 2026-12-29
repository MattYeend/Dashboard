<?php

declare(strict_types=1);

use App\Models\ContractStatus;
use App\Models\Log;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    // The Vue pages arrive with the frontend issue, so do not look for them.
    config(['inertia.testing.ensure_pages_exist' => false]);
});

describe('index', function () {
    test('authenticated user with permission can list contract statuses', function () {
        $superAdmin = $this->superAdminUser();

        ContractStatus::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/contract-statuses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ContractStatuses/Index')
                ->has('contractStatuses')
            );
    });

    test('unauthenticated user cannot list contract statuses', function () {
        $this->get('/contract-statuses')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list contract statuses', function () {
        $user = $this->userWithNoPermissions();

        $this->actingAs($user)
            ->get('/contract-statuses')
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/contract-statuses/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ContractStatuses/Create')
            );
    });

    test('unauthenticated user cannot view create form', function () {
        $this->get('/contract-statuses/create')
            ->assertRedirect('/login');
    });

    test('user without permission cannot view create form', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->get('/contract-statuses/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a contract status', function () {
        $superAdmin = $this->superAdminUser();

        $payload = [
            'title' => 'Active',
            'description' => 'Contract is in force.',
            'background_colour' => '#bee3f8',
            'text_colour' => '#2b6cb0',
        ];

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', $payload)
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Active']);

        $this->assertDatabaseHas('contract_statuses', [
            'title' => 'Active',
            'background_colour' => '#bee3f8',
            'text_colour' => '#2b6cb0',
        ]);
    });

    test('user without permission cannot create a contract status', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->postJson('/contract-statuses', [
                'title' => 'Active',
                'background_colour' => '#bee3f8',
                'text_colour' => '#2b6cb0',
            ])
            ->assertStatus(403);
    });

    test('store fails validation when title is missing', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'background_colour' => '#bee3f8',
                'text_colour' => '#2b6cb0',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('store fails validation when background_colour is not a valid hex', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'title' => 'Active',
                'background_colour' => 'not-a-colour',
                'text_colour' => '#2b6cb0',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour']);
    });

    test('store fails validation when text_colour is not a valid hex', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'title' => 'Active',
                'background_colour' => '#bee3f8',
                'text_colour' => 'not-a-colour',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['text_colour']);
    });

    test('store succeeds with only required fields', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'title' => 'Draft',
                'background_colour' => '#e2e8f0',
                'text_colour' => '#1a202c',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('contract_statuses', [
            'title' => 'Draft',
            'description' => null,
        ]);
    });

    test('store succeeds with meta data', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'title' => 'Expired',
                'background_colour' => '#feebc8',
                'text_colour' => '#7b341e',
                'meta' => ['order' => 3, 'icon' => 'alert'],
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('contract_statuses', [
            'title' => 'Expired',
        ]);
    });
});

describe('show', function () {
    test('authenticated user with permission can view a contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->get("/contract-statuses/{$contractStatus->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ContractStatuses/Show')
                ->has('contractStatus')
            );
    });

    test('unauthenticated user cannot view a contract status', function () {
        $contractStatus = ContractStatus::factory()->create();

        $this->get("/contract-statuses/{$contractStatus->id}")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view a contract status', function () {
        $user = $this->userWithNoPermissions();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($user)
            ->get("/contract-statuses/{$contractStatus->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent contract status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/contract-statuses/99999')
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->get("/contract-statuses/{$contractStatus->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ContractStatuses/Edit')
                ->has('contractStatus')
            );
    });

    test('unauthenticated user cannot view edit form', function () {
        $contractStatus = ContractStatus::factory()->create();

        $this->get("/contract-statuses/{$contractStatus->id}/edit")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view edit form', function () {
        $user = $this->normalUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($user)
            ->get("/contract-statuses/{$contractStatus->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create(['title' => 'Draft']);

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$contractStatus->id}", ['title' => 'Active'])
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'Active']);

        $this->assertDatabaseHas('contract_statuses', [
            'id' => $contractStatus->id,
            'title' => 'Active',
        ]);
    });

    test('patch verb also updates a contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create(['background_colour' => '#ffffff']);

        $this->actingAs($superAdmin)
            ->patchJson("/contract-statuses/{$contractStatus->id}", ['background_colour' => '#bee3f8'])
            ->assertStatus(200)
            ->assertJsonFragment(['background_colour' => '#bee3f8']);
    });

    test('user without permission cannot update a contract status', function () {
        $user = $this->normalUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($user)
            ->putJson("/contract-statuses/{$contractStatus->id}", ['title' => 'Active'])
            ->assertStatus(403);
    });

    test('update fails validation when background_colour is not a valid hex', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$contractStatus->id}", ['background_colour' => 'not-a-colour'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour']);
    });

    test('update fails validation when text_colour is not a valid hex', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$contractStatus->id}", ['text_colour' => 'not-a-colour'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['text_colour']);
    });

    test('description can be cleared by passing null on update', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create([
            'description' => 'Contract is in force.',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$contractStatus->id}", [
                'description' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('contract_statuses', [
            'id' => $contractStatus->id,
            'description' => null,
        ]);
    });

    test('background_colour and text_colour cannot be nulled and fail validation', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create([
            'background_colour' => '#bee3f8',
            'text_colour' => '#2b6cb0',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$contractStatus->id}", [
                'background_colour' => null,
                'text_colour' => null,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour', 'text_colour']);

        $this->assertDatabaseHas('contract_statuses', [
            'id' => $contractStatus->id,
            'background_colour' => '#bee3f8',
            'text_colour' => '#2b6cb0',
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create([
            'description' => 'Original description.',
            'background_colour' => '#bee3f8',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$contractStatus->id}", [
                'title' => 'Updated Title',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('contract_statuses', [
            'id' => $contractStatus->id,
            'title' => 'Updated Title',
            'description' => 'Original description.',
            'background_colour' => '#bee3f8',
        ]);
    });

    test('patch verb can clear nullable fields', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create([
            'description' => 'Some description.',
        ]);

        $this->actingAs($superAdmin)
            ->patchJson("/contract-statuses/{$contractStatus->id}", [
                'description' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('contract_statuses', [
            'id' => $contractStatus->id,
            'description' => null,
        ]);
    });

    test('logs contract status updates with actor id', function () {
        $actor = $this->adminUser();

        $contractStatus = ContractStatus::factory()->create(['title' => 'Old Title']);

        $this->actingAs($actor)
            ->putJson("/contract-statuses/{$contractStatus->id}", ['title' => 'New Title'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_CONTRACT_STATUS)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/contract-statuses/{$contractStatus->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('contract_statuses', ['id' => $contractStatus->id]);
    });

    test('user without permission cannot soft delete a contract status', function () {
        $user = $this->normalUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($user)
            ->deleteJson("/contract-statuses/{$contractStatus->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent contract status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->deleteJson('/contract-statuses/99999')
            ->assertStatus(404);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->postJson("/contract-statuses/{$contractStatus->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('contract_statuses', [
            'id' => $contractStatus->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a contract status', function () {
        $user = $this->normalUser();

        $contractStatus = ContractStatus::factory()->deleted()->create();

        $this->actingAs($user)
            ->postJson("/contract-statuses/{$contractStatus->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a contract status that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson("/contract-statuses/{$contractStatus->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/contract-statuses/{$contractStatus->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('contract_statuses', ['id' => $contractStatus->id]);
    });

    test('user without permission cannot force delete a contract status', function () {
        $user = $this->normalUser();

        $contractStatus = ContractStatus::factory()->deleted()->create();

        $this->actingAs($user)
            ->deleteJson("/contract-statuses/{$contractStatus->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a contract status that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/contract-statuses/{$contractStatus->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete contract statuses', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatuses = ContractStatus::factory()->count(3)->create();
        $ids = $contractStatuses->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('contract_statuses', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk delete contract statuses', function () {
        $user = $this->normalUser();

        $contractStatuses = ContractStatus::factory()->count(2)->create();

        $this->actingAs($user)
            ->postJson('/contract-statuses/bulk/delete', [
                'ids' => $contractStatuses->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore contract statuses', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatuses = ContractStatus::factory()->count(3)->deleted()->create();
        $ids = $contractStatuses->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('contract_statuses', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore contract statuses', function () {
        $user = $this->normalUser();

        $contractStatuses = ContractStatus::factory()->count(2)->deleted()->create();

        $this->actingAs($user)
            ->postJson('/contract-statuses/bulk/restore', [
                'ids' => $contractStatuses->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted contract statuses', function () {
        $superAdmin = $this->superAdminUser();

        ContractStatus::factory()->count(2)->create();
        $trashed = ContractStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->get('/contract-statuses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ContractStatuses/Index')
                ->has('contractStatuses')
            );

        $this->assertSoftDeleted('contract_statuses', ['id' => $trashed->id]);
    });

    test('show returns 404 for a soft-deleted contract status', function () {
        $superAdmin = $this->superAdminUser();

        $contractStatus = ContractStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->get("/contract-statuses/{$contractStatus->id}")
            ->assertStatus(404);
    });
});
