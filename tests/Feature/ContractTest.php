<?php

declare(strict_types=1);

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractStatus;
use App\Models\Log;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\ContractStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    // The Vue pages arrive with the frontend issue, so do not look for them.
    config(['inertia.testing.ensure_pages_exist' => false]);

    // The system statuses, for the organisation the tests run in.
    app(ContractStatusSeeder::class)
        ->seedForOrganisation((int) $this->testOrganisation->id);
});

if (! function_exists('contractPayload')) {
    /**
     * A valid create payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function contractPayload(int $ownerId, array $overrides = []): array
    {
        return array_merge([
            'contractable_type' => 'supplier',
            'contractable_id' => Supplier::factory()->create()->id,
            'title' => 'Office printing service',
            'owner_id' => $ownerId,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'renewal_date' => '2026-12-31',
        ], $overrides);
    }
}

describe('index', function () {
    test('authenticated user with permission can list contracts', function () {
        $superAdmin = $this->superAdminUser();

        Contract::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/contracts')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contracts/Index', false)
                ->has('contracts.data', 3)
                ->has('permissions_meta')
                ->has('sort_fields')
                ->has('trash_filters')
            );
    });

    test('unauthenticated user cannot list contracts', function () {
        $this->get('/contracts')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list contracts', function () {
        $user = $this->userWithNoPermissions();

        $this->actingAs($user)
            ->get('/contracts')
            ->assertStatus(403);
    });

    test('index can be searched and filtered by party type', function () {
        $supplier = Supplier::factory()->create();

        Contract::factory()->forModel($supplier)->create(['title' => 'Printer lease']);
        Contract::factory()->create(['title' => 'Support retainer']);

        $this->actingAs($this->superAdminUser());

        foreach (['search=printer', 'contractable_type=supplier'] as $query) {
            $this->get("/contracts?{$query}")
                ->assertStatus(200)
                ->assertInertia(fn (Assert $page) => $page
                    ->has('contracts.data', 1)
                    ->where('contracts.data.0.title', 'Printer lease')
                    ->where('contracts.data.0.contractable_name', $supplier->name)
                );
        }
    });

    test('search treats percent literally', function () {
        Contract::factory()->create(['title' => 'Plain title', 'description' => 'Plain']);

        $this->actingAs($this->superAdminUser())
            ->get('/contracts?search=%25')
            ->assertInertia(fn (Assert $page) => $page->has('contracts.data', 0));
    });

    test('array valued query parameters do not cause a server error', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/contracts?search[]=x&sort_by[]=title&trashed[]=with&per_page[]=5')
            ->assertStatus(200);
    });
});

describe('roles', function () {
    test('each role can or cannot list contracts as the seeder intends', function (string $role, int $status) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $this->actingAs($user)
            ->get('/contracts')
            ->assertStatus($status);
    })->with([
        'Admin' => ['Admin', 200],
        'Manager' => ['Manager', 200],
        'Editor' => ['Editor', 200],
        'Viewer' => ['Viewer', 200],
        'Analyst' => ['Analyst', 200],
        'Moderator' => ['Moderator', 403],
        'Support' => ['Support', 403],
        'User' => ['User', 403],
        'Guest' => ['Guest', 403],
    ]);

    test('each role holds the intended contract permissions', function (string $role, array $actions) {
        $names = Role::findByName($role)->permissions
            ->pluck('name')
            ->filter(fn (string $name) => str_ends_with($name, ' contract'))
            ->sort()
            ->values()
            ->all();

        $expected = collect($actions)
            ->map(fn (string $action) => "{$action} contract")
            ->sort()
            ->values()
            ->all();

        expect($names)->toBe($expected);
    })->with([
        'Admin' => ['Admin', ['view any', 'create', 'view', 'edit', 'delete', 'restore', 'force delete', 'import', 'export']],
        'Manager' => ['Manager', ['view any', 'create', 'view', 'edit', 'delete', 'restore', 'import', 'export']],
        'Editor' => ['Editor', ['view any', 'create', 'view', 'edit']],
        'Viewer' => ['Viewer', ['view any', 'view']],
        'Analyst' => ['Analyst', ['view any', 'view', 'export']],
    ]);
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/contracts/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contracts/Create', false)
                ->has('contractableTypes', 2)
                ->has('ownerOptions')
                ->has('statuses')
                ->has('billingFrequencies')
            );
    });

    test('unauthenticated user cannot view create form', function () {
        $this->get('/contracts/create')
            ->assertRedirect('/login');
    });

    test('user without permission cannot view create form', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->get('/contracts/create')
            ->assertStatus(403);
    });

    test('party options are tenant scoped', function () {
        $company = Company::factory()->create();
        $this->inOrganisation($this->otherOrganisation(), fn () => Company::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->getJson('/contracts/contractable-options/company')
            ->assertStatus(200)
            ->assertExactJson([['value' => $company->id, 'label' => $company->name]]);
    });

    test('party options reject unknown types and users without permission', function () {
        $this->actingAs($this->superAdminUser())
            ->getJson('/contracts/contractable-options/user')
            ->assertStatus(404);

        $this->actingAs($this->normalUser())
            ->getJson('/contracts/contractable-options/company')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a contract', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', contractPayload($superAdmin->id))
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Office printing service']);

        $contract = Contract::query()->firstOrFail();

        expect($contract->contract_number)->toStartWith('CON-')
            ->and($contract->isStatus(ContractStatus::KEY_DRAFT))->toBeTrue()
            ->and($contract->contractable)->toBeInstanceOf(Supplier::class)
            ->and($contract->notice_period_days)->toBe(30)
            ->and($contract->currency)->toBe('GBP')
            ->and($contract->value)->toBeNull()
            ->and($contract->created_by)->toBe($superAdmin->id);
    });

    test('user without permission cannot create a contract', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->postJson('/contracts', contractPayload($user->id))
            ->assertStatus(403);
    });

    test('store fails validation when required fields are missing', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['contractable_type', 'contractable_id', 'title', 'owner_id', 'start_date']);
    });

    test('store fails validation when end and renewal dates precede the start date', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', contractPayload($superAdmin->id, [
                'end_date' => '2025-12-31',
                'renewal_date' => '2025-12-31',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_date', 'renewal_date']);
    });

    test('store fails validation when contractable_type is not allow-listed', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', contractPayload($superAdmin->id, [
                'contractable_type' => 'App\\Models\\User',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['contractable_type']);
    });

    test('store fails validation when the party or owner is outside the organisation', function () {
        $superAdmin = $this->superAdminUser();
        $otherSupplier = $this->inOrganisation($this->otherOrganisation(), fn () => Supplier::factory()->create());
        $outsider = User::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', contractPayload($superAdmin->id, [
                'contractable_id' => $otherSupplier->id,
                'owner_id' => $outsider->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['contractable_id', 'owner_id']);
    });

    test('store succeeds with only required fields', function () {
        $superAdmin = $this->superAdminUser();
        $supplier = Supplier::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', [
                'contractable_type' => 'supplier',
                'contractable_id' => $supplier->id,
                'title' => 'Minimal contract',
                'owner_id' => $superAdmin->id,
                'start_date' => '2026-01-01',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('contracts', [
            'title' => 'Minimal contract',
            'end_date' => null,
            'renewal_date' => null,
        ]);
    });

    test('store succeeds with a company as the other party', function () {
        $superAdmin = $this->superAdminUser();
        $company = Company::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', contractPayload($superAdmin->id, [
                'contractable_type' => 'company',
                'contractable_id' => $company->id,
                'end_date' => null,
            ]))
            ->assertStatus(201);

        expect(Contract::query()->firstOrFail()->contractable?->is($company))->toBeTrue();
    });

    test('store ignores client supplied system fields', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts', contractPayload($superAdmin->id, [
                'contract_number' => 'CON-HACKED',
                'status_id' => ContractStatus::idForKey(ContractStatus::KEY_ACTIVE),
                'terminated_at' => '2026-02-01',
                'created_by' => 9999,
            ]))
            ->assertStatus(201);

        $contract = Contract::query()->firstOrFail();

        expect($contract->contract_number)->not->toBe('CON-HACKED')
            ->and($contract->isStatus(ContractStatus::KEY_DRAFT))->toBeTrue()
            ->and($contract->terminated_at)->toBeNull()
            ->and($contract->created_by)->toBe($superAdmin->id);
    });

    test('logs contract creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/contracts', contractPayload($actor->id))
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_CONTRACT)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull();
    });
});

describe('show', function () {
    test('authenticated user with permission can view a contract', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create();

        $this->actingAs($superAdmin)
            ->get("/contracts/{$contract->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contracts/Show', false)
                ->where('contract.id', $contract->id)
                ->has('attachments', 0)
                ->has('abilities')
            );
    });

    test('unauthenticated user cannot view a contract', function () {
        $contract = Contract::factory()->create();

        $this->get("/contracts/{$contract->id}")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view a contract', function () {
        $user = $this->userWithNoPermissions();

        $contract = Contract::factory()->create();

        $this->actingAs($user)
            ->get("/contracts/{$contract->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent contract', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/contracts/99999')
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create();

        $this->actingAs($superAdmin)
            ->get("/contracts/{$contract->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contracts/Edit', false)
                ->has('contract')
            );
    });

    test('unauthenticated user cannot view edit form', function () {
        $contract = Contract::factory()->create();

        $this->get("/contracts/{$contract->id}/edit")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view edit form', function () {
        $user = $this->normalUser();

        $contract = Contract::factory()->create();

        $this->actingAs($user)
            ->get("/contracts/{$contract->id}/edit")
            ->assertStatus(403);
    });

    test('edit form is refused for an ended contract, even for a super admin', function () {
        $contract = Contract::factory()->withStatus(ContractStatus::KEY_EXPIRED)->create();

        $this->actingAs($this->superAdminUser())
            ->get("/contracts/{$contract->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a contract', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create(['title' => 'Old Title']);

        $this->actingAs($superAdmin)
            ->putJson("/contracts/{$contract->id}", ['title' => 'New Title'])
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'New Title']);

        $this->assertDatabaseHas('contracts', [
            'id' => $contract->id,
            'title' => 'New Title',
        ]);
    });

    test('patch verb also updates a contract', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create(['description' => 'Old description']);

        $this->actingAs($superAdmin)
            ->patchJson("/contracts/{$contract->id}", ['description' => 'New description'])
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New description']);
    });

    test('user without permission cannot update a contract', function () {
        $user = $this->normalUser();

        $contract = Contract::factory()->create();

        $this->actingAs($user)
            ->putJson("/contracts/{$contract->id}", ['title' => 'New Title'])
            ->assertStatus(403);
    });

    test('nullable fields can be cleared by passing null on update', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create([
            'description' => 'Some description.',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'renewal_date' => '2026-12-31',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/contracts/{$contract->id}", [
                'description' => null,
                'end_date' => null,
                'renewal_date' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('contracts', [
            'id' => $contract->id,
            'description' => null,
            'end_date' => null,
            'renewal_date' => null,
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()
            ->withStatus(ContractStatus::KEY_ACTIVE)
            ->create(['value' => null, 'currency' => 'EUR']);

        $this->actingAs($superAdmin)
            ->patchJson("/contracts/{$contract->id}", ['title' => 'Renamed'])
            ->assertStatus(200);

        $fresh = $contract->fresh();

        expect($fresh->title)->toBe('Renamed')
            ->and($fresh->value)->toBeNull()
            ->and($fresh->currency)->toBe('EUR')
            ->and($fresh->contractable_id)->toBe($contract->contractable_id)
            ->and($fresh->isStatus(ContractStatus::KEY_ACTIVE))->toBeTrue();
    });

    test('contractable type and id can be updated together', function () {
        $superAdmin = $this->superAdminUser();
        $supplier = Supplier::factory()->create();

        $contract = Contract::factory()->create();

        $this->actingAs($superAdmin)
            ->putJson("/contracts/{$contract->id}", ['contractable_type' => 'supplier'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['contractable_id']);

        $this->actingAs($superAdmin)
            ->putJson("/contracts/{$contract->id}", [
                'contractable_type' => 'supplier',
                'contractable_id' => $supplier->id,
            ])
            ->assertStatus(200);

        expect($contract->fresh()->contractable?->is($supplier))->toBeTrue();
    });

    test('update fails validation when dates are out of order with the stored dates', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-12-31',
            'renewal_date' => null,
        ]);

        $this->actingAs($superAdmin)
            ->patchJson("/contracts/{$contract->id}", ['end_date' => '2026-05-31'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_date']);

        $this->actingAs($superAdmin)
            ->patchJson("/contracts/{$contract->id}", ['start_date' => '2027-01-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);
    });

    test('an ended contract cannot be updated', function (string $status) {
        $contract = Contract::factory()->withStatus($status)->create(['title' => 'Original']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/contracts/{$contract->id}", ['title' => 'Changed'])
            ->assertStatus(403);

        expect($contract->fresh()->title)->toBe('Original');
    })->with([ContractStatus::KEY_EXPIRED, ContractStatus::KEY_TERMINATED]);

    test('logs contract updates with actor id', function () {
        $actor = $this->adminUser();

        $contract = Contract::factory()->create(['title' => 'Old Title']);

        $this->actingAs($actor)
            ->putJson("/contracts/{$contract->id}", ['title' => 'New Title'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_CONTRACT)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a contract', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/contracts/{$contract->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('contracts', ['id' => $contract->id]);
    });

    test('user without permission cannot soft delete a contract', function () {
        $user = $this->normalUser();

        $contract = Contract::factory()->create();

        $this->actingAs($user)
            ->deleteJson("/contracts/{$contract->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent contract', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->deleteJson('/contracts/99999')
            ->assertStatus(404);
    });

    test('only draft contracts can be deleted, even by a super admin', function () {
        $contract = Contract::factory()->withStatus(ContractStatus::KEY_ACTIVE)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/contracts/{$contract->id}")
            ->assertStatus(403);

        expect($contract->fresh()->trashed())->toBeFalse();
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted contract', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->postJson("/contracts/{$contract->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('contracts', [
            'id' => $contract->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a contract', function () {
        $user = $this->normalUser();

        $contract = Contract::factory()->deleted()->create();

        $this->actingAs($user)
            ->postJson("/contracts/{$contract->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a contract that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson("/contracts/{$contract->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a contract', function () {
        $admin = $this->adminUser();

        $contract = Contract::factory()->deleted()->create();

        $this->actingAs($admin)
            ->deleteJson("/contracts/{$contract->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('contracts', ['id' => $contract->id]);
    });

    test('user without permission cannot force delete a contract', function () {
        $user = $this->normalUser();

        $contract = Contract::factory()->deleted()->create();

        $this->actingAs($user)
            ->deleteJson("/contracts/{$contract->id}/force")
            ->assertStatus(403);
    });

    test('a manager cannot force delete a contract', function () {
        $manager = $this->createTenantUser();
        $manager->assignRole('Manager');

        $contract = Contract::factory()->deleted()->create();

        $this->actingAs($manager)
            ->deleteJson("/contracts/{$contract->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a contract that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/contracts/{$contract->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete contracts', function () {
        $superAdmin = $this->superAdminUser();

        $contracts = Contract::factory()->count(3)->create();
        $ids = $contracts->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson('/contracts/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('contracts', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk delete contracts', function () {
        $user = $this->normalUser();

        $contracts = Contract::factory()->count(2)->create();

        $this->actingAs($user)
            ->postJson('/contracts/bulk/delete', [
                'ids' => $contracts->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });

    test('bulk delete is all or nothing', function () {
        $draft = Contract::factory()->create();
        $active = Contract::factory()->withStatus(ContractStatus::KEY_ACTIVE)->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/contracts/bulk/delete', ['ids' => [$draft->id, $active->id]])
            ->assertStatus(403);

        expect($draft->fresh()->trashed())->toBeFalse();
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore contracts', function () {
        $superAdmin = $this->superAdminUser();

        $contracts = Contract::factory()->count(3)->deleted()->create();
        $ids = $contracts->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson('/contracts/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('contracts', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contracts/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore contracts', function () {
        $user = $this->normalUser();

        $contracts = Contract::factory()->count(2)->deleted()->create();

        $this->actingAs($user)
            ->postJson('/contracts/bulk/restore', [
                'ids' => $contracts->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted contracts', function () {
        $superAdmin = $this->superAdminUser();

        Contract::factory()->count(2)->create();
        $trashed = Contract::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->get('/contracts')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contracts/Index', false)
                ->has('contracts.data', 2)
            );

        $this->assertSoftDeleted('contracts', ['id' => $trashed->id]);
    });

    test('show returns 404 for a soft-deleted contract', function () {
        $superAdmin = $this->superAdminUser();

        $contract = Contract::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->get("/contracts/{$contract->id}")
            ->assertStatus(404);
    });
});

describe('import and export', function () {
    test('a csv can be previewed and committed, skipping invalid rows', function () {
        Storage::fake();

        $superAdmin = $this->superAdminUser();
        $supplier = Supplier::factory()->create();
        $otherSupplier = $this->inOrganisation($this->otherOrganisation(), fn () => Supplier::factory()->create());

        $csv = "contractable_type,contractable_id,title,owner_id,start_date,end_date\n"
            ."supplier,{$supplier->id},Imported,{$superAdmin->id},2026-01-01,2026-12-31\n"
            ."supplier,{$otherSupplier->id},Foreign,{$superAdmin->id},2026-01-01,\n"
            ."supplier,{$supplier->id},Backwards,{$superAdmin->id},2026-01-01,2025-01-01\n";

        $token = $this->actingAs($superAdmin)
            ->postJson('/contracts/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('contracts.csv', $csv),
            ])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 1, 'skipped_count' => 2])
            ->json('token');

        $this->actingAs($superAdmin)
            ->postJson('/contracts/import/commit', ['token' => $token])
            ->assertStatus(200)
            ->assertJson(['imported' => 1]);

        expect(Contract::query()->pluck('title')->all())->toBe(['Imported'])
            ->and(Contract::query()->firstOrFail()->isStatus(ContractStatus::KEY_DRAFT))->toBeTrue();
    });

    test('the one step import works', function () {
        Storage::fake();

        $superAdmin = $this->superAdminUser();
        $company = Company::factory()->create();

        $csv = "contractable_type,contractable_id,title,owner_id,start_date\n"
            ."company,{$company->id},One step,{$superAdmin->id},2026-01-01\n";

        $this->actingAs($superAdmin)
            ->postJson('/contracts/import', [
                'file' => UploadedFile::fake()->createWithContent('contracts.csv', $csv),
            ])
            ->assertStatus(200)
            ->assertJson(['imported' => 1]);
    });

    test('user without permission cannot import or export', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->postJson('/contracts/import/preview', [])
            ->assertStatus(403);

        $this->actingAs($user)
            ->get('/contracts/export')
            ->assertStatus(403);
    });

    test('export writes short party keys and neutralises formula injection', function () {
        Contract::factory()->create(['title' => '=HYPERLINK("http://evil")']);

        $content = $this->actingAs($this->superAdminUser())
            ->get('/contracts/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain("'=HYPERLINK")
            ->toContain(',company,')
            ->not->toContain('App\\Models');
    });
});

describe('signed copies', function () {
    beforeEach(function () {
        Storage::fake(Attachment::DISK);
    });

    test('a signed copy can be attached to a draft or active contract', function () {
        $contract = Contract::factory()->withStatus(ContractStatus::KEY_ACTIVE)->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/attachments', [
                'attachable_type' => 'contract',
                'attachable_id' => $contract->id,
                'file' => UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(201);

        expect($contract->attachments()->count())->toBe(1);
    });

    test('files cannot be added to or removed from an ended contract', function () {
        $contract = Contract::factory()->create();
        $this->actingAs($this->superAdminUser());

        $payload = fn () => [
            'attachable_type' => 'contract',
            'attachable_id' => $contract->id,
            'file' => UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf'),
        ];

        $this->postJson('/attachments', $payload())->assertStatus(201);

        $contract->forceFill([
            'status_id' => ContractStatus::idForKey(ContractStatus::KEY_EXPIRED),
        ])->save();

        $this->postJson('/attachments', $payload())->assertStatus(422);

        $attachment = $contract->attachments()->firstOrFail();

        $this->deleteJson("/attachments/{$attachment->id}")->assertStatus(403);
        expect($attachment->fresh()->trashed())->toBeFalse();
    });
});
