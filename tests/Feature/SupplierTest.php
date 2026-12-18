<?php

declare(strict_types=1);

use App\Models\Contact;
use App\Models\Log;
use App\Models\Organisation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

if (! function_exists('supplierPayload')) {
    /**
     * A valid create or update payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function supplierPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Northern Office Supplies Ltd',
            'email' => 'accounts@northern-office.example',
            'currency' => 'GBP',
            'payment_terms_days' => 30,
        ], $overrides);
    }
}

describe('index', function () {
    test('authenticated user with permission can list suppliers', function () {
        Supplier::factory()->count(3)->create();

        // The Vue pages arrive with the frontend issue, so do not look for them.
        $this->actingAs($this->superAdminUser())
            ->get('/suppliers')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->has('suppliers.data', 3)
                ->has('permissions_meta')
                ->has('sort_fields')
                ->has('trash_filters')
            );
    });

    test('unauthenticated user is redirected to login', function () {
        $this->get('/suppliers')->assertRedirect('/login');
    });

    test('user without permission cannot list suppliers', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/suppliers')
            ->assertStatus(403);
    });

    test('index can be searched by name', function () {
        Supplier::factory()->create(['name' => 'Northern Office Supplies']);
        Supplier::factory()->create(['name' => 'Southern Packaging']);

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?search=Northern')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->has('suppliers.data', 1)
            );
    });

    test('search treats percent and underscore literally', function () {
        Supplier::factory()->create(['name' => 'Plain name']);

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?search=%25')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->has('suppliers.data', 0)
            );
    });

    test('search never returns another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Supplier::factory()->create(['name' => 'Foreign Ltd']));

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?search=Foreign')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->has('suppliers.data', 0)
            );
    });

    test('array valued query parameters do not cause a server error', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?search[]=x&sort_by[]=name&per_page[]=5')
            ->assertStatus(200);
    });

    test('unknown sort column falls back safely', function () {
        Supplier::factory()->count(2)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?sort_by=password;DROP TABLE users&sort_direction=sideways')
            ->assertStatus(200);
    });
});

describe('roles', function () {
    test('each role can or cannot view suppliers as the seeder intends', function (string $role, bool $allowed) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $response = $this->actingAs($user)->get('/suppliers');

        $allowed ? $response->assertStatus(200) : $response->assertStatus(403);
    })->with([
        'Admin' => ['Admin', true],
        'Manager' => ['Manager', true],
        'Editor' => ['Editor', true],
        'Viewer' => ['Viewer', true],
        'Moderator' => ['Moderator', false],
        'Support' => ['Support', false],
        'Analyst' => ['Analyst', false],
        'User' => ['User', false],
        'Guest' => ['Guest', false],
    ]);

    test('only an admin can create suppliers', function (string $role, int $status) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $this->actingAs($user)
            ->postJson('/suppliers', supplierPayload())
            ->assertStatus($status);
    })->with([
        'Admin' => ['Admin', 201],
        'Manager' => ['Manager', 403],
        'Editor' => ['Editor', 403],
        'Viewer' => ['Viewer', 403],
    ]);
});

describe('create', function () {
    test('authenticated user with permission can view the create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/suppliers/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Create')
                ->has('accountManagerOptions')
                ->has('currencies')
            );
    });

    test('unauthenticated user cannot view the create form', function () {
        $this->get('/suppliers/create')->assertRedirect('/login');
    });

    test('user without permission cannot view the create form', function () {
        $this->actingAs($this->normalUser())
            ->get('/suppliers/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create a supplier', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/suppliers', supplierPayload())
            ->assertStatus(201)
            ->assertJsonFragment(['name' => 'Northern Office Supplies Ltd']);

        $supplier = Supplier::query()->sole();

        expect($supplier->supplier_number)->toStartWith('SUP-')
            ->and($supplier->organisation_id)->toBe($this->testOrganisation->id)
            ->and($supplier->created_by)->toBe($admin->id);
    });

    test('store succeeds with only required fields', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', ['name' => 'Minimal Ltd'])
            ->assertStatus(201);

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Minimal Ltd',
            'email' => null,
            'website' => null,
            'notes' => null,
        ]);
    });

    test('store redirects to the show page for non-JSON requests', function () {
        $this->actingAs($this->superAdminUser())
            ->post('/suppliers', supplierPayload(['name' => 'Redirect Ltd']))
            ->assertRedirect();

        expect(Supplier::where('name', 'Redirect Ltd')->exists())->toBeTrue();
    });

    test('a supplier can be created as inactive', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['is_active' => false]))
            ->assertStatus(201);

        expect(Supplier::query()->sole()->is_active)->toBeFalse();
    });

    test('user without permission cannot create a supplier', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/suppliers', supplierPayload())
            ->assertStatus(403);
    });

    test('unauthenticated user cannot create a supplier', function () {
        $this->postJson('/suppliers', supplierPayload())
            ->assertStatus(401);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    });

    test('validation fails when name exceeds the maximum length', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['name' => str_repeat('a', 256)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    });

    test('validation fails for an invalid email address', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['email' => 'not-an-email']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    });

    test('rejects a currency or website that is not allowed', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload([
                'currency' => 'XXX',
                'website' => 'javascript:alert(1)',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['currency', 'website']);
    });

    test('validation fails when payment terms are out of range', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['payment_terms_days' => 366]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_terms_days']);

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['payment_terms_days' => -1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_terms_days']);
    });

    test('rejects an account manager outside the organisation', function () {
        $outsider = User::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['account_manager_id' => $outsider->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['account_manager_id']);

        $this->assertDatabaseMissing('suppliers', ['name' => 'Northern Office Supplies Ltd']);
    });

    test('client supplied supplier_number is ignored and a new one is always generated', function () {
        $existing = Supplier::factory()->create(['supplier_number' => 'SUP-EXISTING']);

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload([
                'name' => 'Attempted number spoof',
                'supplier_number' => 'SUP-EXISTING',
            ]))
            ->assertStatus(201);

        $created = Supplier::where('name', 'Attempted number spoof')->firstOrFail();

        expect($created->supplier_number)->not->toBe('SUP-EXISTING')
            ->and($created->supplier_number)->toStartWith('SUP-');

        $this->assertDatabaseHas('suppliers', [
            'id' => $existing->id,
            'supplier_number' => 'SUP-EXISTING',
        ]);
    });

    test('system managed fields in the request are ignored', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/suppliers', supplierPayload([
                'created_by' => 999999,
                'organisation_id' => 999999,
                'deleted_at' => '2020-01-01 00:00:00',
            ]))
            ->assertStatus(201);

        $supplier = Supplier::query()->sole();

        expect($supplier->created_by)->toBe($admin->id)
            ->and($supplier->organisation_id)->toBe($this->testOrganisation->id)
            ->and($supplier->deleted_at)->toBeNull();
    });

    test('logs supplier creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/suppliers', supplierPayload())
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_SUPPLIER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/suppliers/{$supplier->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Show')
                ->has('supplier')
                ->has('abilities')
            );
    });

    test('unauthenticated user cannot view a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->get("/suppliers/{$supplier->id}")->assertRedirect('/login');
    });

    test('user without permission cannot view a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/suppliers/{$supplier->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent supplier', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/suppliers/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/suppliers/{$supplier->id}")
            ->assertStatus(404);
    });

    test('show returns 404 for another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->get("/suppliers/{$foreign->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view the edit form', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/suppliers/{$supplier->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Edit')
                ->has('supplier')
                ->has('accountManagerOptions')
            );
    });

    test('unauthenticated user cannot view the edit form', function () {
        $supplier = Supplier::factory()->create();

        $this->get("/suppliers/{$supplier->id}/edit")->assertRedirect('/login');
    });

    test('user without permission cannot view the edit form', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/suppliers/{$supplier->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a supplier', function () {
        $supplier = Supplier::factory()->create(['name' => 'Old Ltd']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/suppliers/{$supplier->id}", ['name' => 'New Ltd'])
            ->assertStatus(200)
            ->assertJsonFragment(['name' => 'New Ltd']);

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'name' => 'New Ltd']);
    });

    test('a patch leaves the fields it did not send alone', function () {
        $supplier = Supplier::factory()->create(['name' => 'Original Ltd']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['is_active' => false])
            ->assertStatus(200);

        $supplier->refresh();

        expect($supplier->name)->toBe('Original Ltd')
            ->and($supplier->is_active)->toBeFalse();
    });

    test('user without permission cannot update a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson("/suppliers/{$supplier->id}", ['name' => 'Blocked'])
            ->assertStatus(403);
    });

    test('update fails validation when name is set to null', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['name' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    });

    test('update rejects a currency, website or email that is not allowed', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", [
                'currency' => 'XXX',
                'website' => 'javascript:alert(1)',
                'email' => 'not-an-email',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['currency', 'website', 'email']);
    });

    test('update rejects an account manager outside the organisation', function () {
        $outsider = User::factory()->create();
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['account_manager_id' => $outsider->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['account_manager_id']);
    });

    test('nullable fields can be cleared by passing null on update', function () {
        $supplier = Supplier::factory()->create([
            'phone' => '01234 567890',
            'website' => 'https://northern-office.example',
            'notes' => 'Some notes.',
        ]);

        $this->actingAs($this->superAdminUser())
            ->putJson("/suppliers/{$supplier->id}", [
                'phone' => null,
                'website' => null,
                'notes' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'phone' => null,
            'website' => null,
            'notes' => null,
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $supplier = Supplier::factory()->create([
            'name' => 'Original Ltd',
            'notes' => 'Keep me.',
        ]);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['name' => 'Updated Ltd'])
            ->assertStatus(200);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'Updated Ltd',
            'notes' => 'Keep me.',
        ]);
    });

    test('supplier_number cannot be changed via update', function () {
        $supplier = Supplier::factory()->create();
        $originalNumber = $supplier->supplier_number;

        $this->actingAs($this->superAdminUser())
            ->putJson("/suppliers/{$supplier->id}", [
                'supplier_number' => 'SUP-SPOOFED',
                'name' => 'Renamed Ltd',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'supplier_number' => $originalNumber,
            'name' => 'Renamed Ltd',
        ]);
    });

    test('an admin cannot change a supplier created by a super admin', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload())
            ->assertStatus(201);

        $supplier = Supplier::query()->sole();

        $this->actingAs($this->adminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['name' => 'Taken over'])
            ->assertStatus(403);

        expect($supplier->fresh()->name)->toBe('Northern Office Supplies Ltd');
    });

    test('update returns 404 for a soft-deleted supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['name' => 'Ghost'])
            ->assertStatus(404);
    });

    test('update redirects to the show page for non-JSON requests', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->put("/suppliers/{$supplier->id}", ['name' => 'Redirected Ltd'])
            ->assertRedirect("/suppliers/{$supplier->id}");
    });

    test('logs supplier updates with actor id', function () {
        $actor = $this->adminUser();
        $supplier = Supplier::factory()->create(['name' => 'Old Ltd']);

        $this->actingAs($actor)
            ->putJson("/suppliers/{$supplier->id}", ['name' => 'New Ltd'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_SUPPLIER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/suppliers/{$supplier->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('suppliers', ['id' => $supplier->id]);
    });

    test('user without permission cannot soft delete a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/suppliers/{$supplier->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent supplier', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/suppliers/99999')
            ->assertStatus(404);
    });

    test('destroy returns 404 for another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/suppliers/{$foreign->id}")
            ->assertStatus(404);
    });

    test('destroy records the deleting user', function () {
        $superAdmin = $this->superAdminUser();
        $supplier = Supplier::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/suppliers/{$supplier->id}")
            ->assertStatus(204);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'deleted_by' => $superAdmin->id,
        ]);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/suppliers/{$supplier->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'deleted_at' => null]);
    });

    test('user without permission cannot restore a supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/suppliers/{$supplier->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a supplier that is not soft-deleted', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/suppliers/{$supplier->id}/restore")
            ->assertStatus(404);
    });

    test('deleting and then restoring brings the supplier back', function () {
        $supplier = Supplier::factory()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->deleteJson("/suppliers/{$supplier->id}")
            ->assertStatus(204);

        expect(Supplier::withTrashed()->find($supplier->id)->trashed())->toBeTrue();

        $this->actingAs($admin)
            ->postJson("/suppliers/{$supplier->id}/restore")
            ->assertStatus(204);

        expect(Supplier::find($supplier->id))->not->toBeNull();
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/suppliers/{$supplier->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    });

    test('an admin can permanently delete a trashed supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/suppliers/{$supplier->id}/force")
            ->assertStatus(204);

        expect(Supplier::withTrashed()->find($supplier->id))->toBeNull();
    });

    test('user without permission cannot force delete a supplier', function () {
        $supplier = Supplier::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/suppliers/{$supplier->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a supplier that is not soft-deleted', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/suppliers/{$supplier->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete suppliers', function () {
        $suppliers = Supplier::factory()->count(3)->create();
        $ids = $suppliers->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('suppliers', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('bulk delete never touches another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/delete', ['ids' => [$foreign->id]])
            ->assertStatus(200)
            ->assertJson(['deleted' => []]);

        expect(Supplier::withoutGlobalScopes()->find($foreign->id)->trashed())->toBeFalse();
    });

    test('user without permission cannot bulk delete suppliers', function () {
        $suppliers = Supplier::factory()->count(2)->create();

        $this->actingAs($this->normalUser())
            ->postJson('/suppliers/bulk/delete', ['ids' => $suppliers->pluck('id')->all()])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore suppliers', function () {
        $suppliers = Supplier::factory()->count(3)->deleted()->create();
        $ids = $suppliers->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('suppliers', ['id' => $id, 'deleted_at' => null]);
        }
    });

    test('bulk restore fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore suppliers', function () {
        $suppliers = Supplier::factory()->count(2)->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson('/suppliers/bulk/restore', ['ids' => $suppliers->pluck('id')->all()])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export suppliers as csv', function () {
        Supplier::factory()->count(2)->create();

        $response = $this->actingAs($this->superAdminUser())
            ->get('/suppliers/export')
            ->assertStatus(200);

        expect($response->headers->get('content-type'))->toContain('text/csv');
    });

    test('export contains the supplier name and number', function () {
        $supplier = Supplier::factory()->create(['name' => 'Exported Supplier Ltd']);

        $content = $this->actingAs($this->superAdminUser())
            ->get('/suppliers/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('Exported Supplier Ltd')
            ->and($content)->toContain($supplier->supplier_number);
    });

    test('export never includes another organisation\'s suppliers', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Supplier::factory()->create(['name' => 'Foreign Supplier Ltd']));

        $content = $this->actingAs($this->superAdminUser())
            ->get('/suppliers/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->not->toContain('Foreign Supplier Ltd');
    });

    test('export neutralises spreadsheet formula injection', function () {
        Supplier::factory()->create(['name' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->superAdminUser())
            ->get('/suppliers/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
    });

    test('export writes a single audit log entry', function () {
        $actor = $this->adminUser();
        Supplier::factory()->count(5)->create();

        $this->actingAs($actor)
            ->get('/suppliers/export')
            ->streamedContent();

        $count = Log::query()
            ->where('action_id', Log::ACTION_EXPORT_SUPPLIER)
            ->where('logged_in_user_id', $actor->id)
            ->count();

        expect($count)->toBe(1);
    });

    test('unauthenticated user cannot export suppliers', function () {
        $this->get('/suppliers/export')->assertRedirect('/login');
    });

    test('user without permission cannot export suppliers', function () {
        $this->actingAs($this->normalUser())
            ->get('/suppliers/export')
            ->assertStatus(403);
    });
});

describe('import', function () {
    test('user without permission cannot preview an import', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/suppliers/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('suppliers.csv', "name\nTest\n"),
            ])
            ->assertStatus(403);
    });

    test('preview fails validation when file is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview fails validation when file is not a csv', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/preview', [
                'file' => UploadedFile::fake()->create('suppliers.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview returns a token without persisting any suppliers', function () {
        Storage::fake('local');

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'suppliers.csv',
                    "name,currency\nImported Ltd,GBP\n"
                ),
            ])
            ->assertStatus(200)
            ->assertJsonStructure(['token', 'valid_count', 'skipped_count'])
            ->assertJsonPath('valid_count', 1);

        $this->assertDatabaseMissing('suppliers', ['name' => 'Imported Ltd']);
    });

    test('preview skips rows with a missing name or a currency that is not allowed', function () {
        Storage::fake('local');

        $csv = "name,currency\n,GBP\nBad Currency Ltd,XXX\n";

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('suppliers.csv', $csv),
            ])
            ->assertStatus(200)
            ->assertJsonPath('valid_count', 0)
            ->assertJsonPath('skipped_count', 2);
    });

    test('previews and commits only the valid rows', function () {
        Storage::fake('local');
        $admin = $this->superAdminUser();

        $file = UploadedFile::fake()->createWithContent(
            'suppliers.csv',
            "name,currency,is_active\nGood Ltd,gbp,0\nBad Ltd,XXX,1\n"
        );

        $token = $this->actingAs($admin)
            ->postJson('/suppliers/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 1, 'skipped_count' => 1])
            ->json('token');

        $this->actingAs($admin)
            ->postJson('/suppliers/import/commit', ['token' => $token])
            ->assertStatus(200)
            ->assertJson(['imported' => 1]);

        $supplier = Supplier::query()->sole();

        expect($supplier->name)->toBe('Good Ltd')
            ->and($supplier->is_active)->toBeFalse()
            ->and($supplier->created_by)->toBe($admin->id)
            ->and($supplier->organisation_id)->toBe($this->testOrganisation->id);

        expect(
            Log::query()->where('action_id', Log::ACTION_IMPORT_SUPPLIER)->exists()
        )->toBeTrue();
    });

    test('an import cannot set ids or ownership columns', function () {
        Storage::fake('local');
        $admin = $this->superAdminUser();

        $token = $this->actingAs($admin)
            ->postJson('/suppliers/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'suppliers.csv',
                    "name,supplier_number,created_by,organisation_id\nSpoof Ltd,SUP-SPOOF,999999,999999\n"
                ),
            ])
            ->json('token');

        $this->actingAs($admin)
            ->postJson('/suppliers/import/commit', ['token' => $token])
            ->assertStatus(200);

        $supplier = Supplier::query()->sole();

        expect($supplier->supplier_number)->not->toBe('SUP-SPOOF')
            ->and($supplier->created_by)->toBe($admin->id)
            ->and($supplier->organisation_id)->toBe($this->testOrganisation->id);
    });

    test('a token cannot be committed by a different user', function () {
        Storage::fake('local');

        $token = $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('suppliers.csv', "name\nOwned Ltd\n"),
            ])
            ->json('token');

        $this->actingAs($this->adminUser())
            ->postJson('/suppliers/import/commit', ['token' => $token])
            ->assertStatus(422);

        $this->assertDatabaseMissing('suppliers', ['name' => 'Owned Ltd']);
    });

    test('commit fails validation when token is not a uuid', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/commit', ['token' => 'not-a-uuid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('commit fails validation when token is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers/import/commit', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('user without permission cannot commit an import', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/suppliers/import/commit', ['token' => Str::uuid()->toString()])
            ->assertStatus(403);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted suppliers', function () {
        Supplier::factory()->count(2)->create();
        $trashed = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->has('suppliers.data', 2)
            );

        $this->assertSoftDeleted('suppliers', ['id' => $trashed->id]);
    });

    test('index can include trashed suppliers when requested', function () {
        Supplier::factory()->count(2)->create();
        Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?trashed=with')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->has('suppliers.data', 3)
            );
    });
});

describe('contacts', function () {
    test('a contact can be attached to a supplier', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/contacts', [
                'contactable_type' => 'supplier',
                'contactable_id' => $supplier->id,
                'email' => 'buyer@northern-office.example',
            ])
            ->assertSuccessful();

        expect($supplier->contacts()->count())->toBe(1);
    });

    test('a contact cannot be attached to another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/contacts', [
                'contactable_type' => 'supplier',
                'contactable_id' => $foreign->id,
                'email' => 'buyer@northern-office.example',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['contactable_id']);

        expect(Contact::query()->count())->toBe(0);
    });

    test('a contact import cannot attach to another organisation\'s supplier', function () {
        Storage::fake('local');
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());
        $admin = $this->superAdminUser();

        $file = UploadedFile::fake()->createWithContent(
            'contacts.csv',
            "contactable_type,contactable_id,email\nsupplier,{$foreign->id},x@example.com\n"
        );

        $this->actingAs($admin)
            ->postJson('/contacts/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 0, 'skipped_count' => 1]);

        expect(Contact::query()->count())->toBe(0);
    });
});
