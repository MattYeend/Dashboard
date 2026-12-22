<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Organisation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatus;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseOrders\TotalsService;
use Database\Seeders\PurchaseOrderStatusSeeder;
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

beforeEach(function () {
    // The five system statuses, for the organisation the tests run in.
    app(PurchaseOrderStatusSeeder::class)
        ->seedForOrganisation((int) $this->testOrganisation->id);
});

if (! function_exists('purchaseOrderPayload')) {
    /**
     * A valid create payload for a supplier in the current organisation.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function purchaseOrderPayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => Supplier::factory()->create()->id,
            'title' => 'Printer paper restock',
            'currency' => 'GBP',
        ], $overrides);
    }
}

describe('index', function () {
    test('authenticated user with permission can list purchase orders', function () {
        PurchaseOrder::factory()->count(3)->create();

        // The Vue pages arrive with the frontend issue, so do not look for them.
        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 3)
                ->has('permissions_meta')
                ->has('sort_fields')
                ->has('trash_filters')
            );
    });

    test('unauthenticated user is redirected to login', function () {
        $this->get('/purchase-orders')->assertRedirect('/login');
    });

    test('user without permission cannot list purchase orders', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/purchase-orders')
            ->assertStatus(403);
    });

    test('index can be searched by title', function () {
        PurchaseOrder::factory()->create(['title' => 'Printer paper restock']);
        PurchaseOrder::factory()->create(['title' => 'Warehouse shelving']);

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?search=paper')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 1)
            );
    });

    test('search treats percent and underscore literally', function () {
        PurchaseOrder::factory()->create(['title' => 'Plain title']);

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?search=%25')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 0)
            );
    });

    test('search never returns another organisation\'s purchase order', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => PurchaseOrder::factory()->create(['title' => 'Foreign order']));

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?search=Foreign')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 0)
            );
    });

    test('the status filter narrows the list', function () {
        PurchaseOrder::factory()->create();
        PurchaseOrder::factory()->withStatus(PurchaseOrderStatus::KEY_SENT)->create();

        $draftId = PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_DRAFT);

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders?status_id={$draftId}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 1)
            );
    });

    test('array valued query parameters do not cause a server error', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?search[]=x&sort_by[]=title&per_page[]=5&status_id[]=1')
            ->assertStatus(200);
    });

    test('unknown sort column falls back safely', function () {
        PurchaseOrder::factory()->count(2)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?sort_by=password;DROP TABLE users&sort_direction=sideways')
            ->assertStatus(200);
    });
});

describe('roles', function () {
    test('each role can or cannot view purchase orders as the seeder intends', function (string $role, bool $allowed) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $response = $this->actingAs($user)->get('/purchase-orders');

        $allowed ? $response->assertStatus(200) : $response->assertStatus(403);
    })->with([
        'Admin' => ['Admin', true],
        'Manager' => ['Manager', true],
        'Editor' => ['Editor', true],
        'Viewer' => ['Viewer', true],
        'Analyst' => ['Analyst', true],
        'Moderator' => ['Moderator', false],
        'Support' => ['Support', false],
        'User' => ['User', false],
        'Guest' => ['Guest', false],
    ]);

    test('only admins, managers and editors can create purchase orders', function (string $role, int $status) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $this->actingAs($user)
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus($status);
    })->with([
        'Admin' => ['Admin', 201],
        'Manager' => ['Manager', 201],
        'Editor' => ['Editor', 201],
        'Viewer' => ['Viewer', 403],
        'Analyst' => ['Analyst', 403],
        'Moderator' => ['Moderator', 403],
        'Support' => ['Support', 403],
        'User' => ['User', 403],
        'Guest' => ['Guest', 403],
    ]);
});

describe('create', function () {
    test('authenticated user with permission can view the create form', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Create')
                ->has('supplierOptions')
                ->has('buyerOptions')
                ->has('currencies')
            );
    });

    test('unauthenticated user cannot view the create form', function () {
        $this->get('/purchase-orders/create')->assertRedirect('/login');
    });

    test('user without permission cannot view the create form', function () {
        $this->actingAs($this->normalUser())
            ->get('/purchase-orders/create')
            ->assertStatus(403);
    });

    test('supplier options never include another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Supplier::factory()->create(['name' => 'Foreign Ltd']));
        Supplier::factory()->create(['name' => 'Local Ltd']);

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Create')
                ->has('supplierOptions', 1)
            );
    });
});

describe('store', function () {
    test('authenticated user with permission can create a draft purchase order', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Printer paper restock']);

        $purchaseOrder = PurchaseOrder::query()->sole();

        expect($purchaseOrder->po_number)->toStartWith('PO-')
            ->and($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue()
            ->and($purchaseOrder->organisation_id)->toBe($this->testOrganisation->id)
            ->and($purchaseOrder->created_by)->toBe($admin->id)
            ->and($purchaseOrder->total_amount)->toBe('0.00')
            ->and($purchaseOrder->currency)->toBe('GBP');
    });

    test('store succeeds with only required fields', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', [
                'supplier_id' => $supplier->id,
                'title' => 'Minimal order',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('purchase_orders', [
            'title' => 'Minimal order',
            'description' => null,
            'notes' => null,
        ]);
    });

    test('store redirects to the show page for non-JSON requests', function () {
        $this->actingAs($this->superAdminUser())
            ->post('/purchase-orders', purchaseOrderPayload(['title' => 'Redirect order']))
            ->assertRedirect();

        expect(PurchaseOrder::where('title', 'Redirect order')->exists())->toBeTrue();
    });

    test('user without permission cannot create a purchase order', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus(403);
    });

    test('unauthenticated user cannot create a purchase order', function () {
        $this->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus(401);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id', 'title']);
    });

    test('validation fails when title exceeds the maximum length', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['title' => str_repeat('a', 256)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('validation fails when supplier_id is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', ['title' => 'No supplier'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('validation fails when ordered_at is not a valid date', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['ordered_at' => 'not-a-date']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ordered_at']);
    });

    test('rejects a supplier from another organisation', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['supplier_id' => $foreign->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);

        $this->assertDatabaseMissing('purchase_orders', ['supplier_id' => $foreign->id]);
    });

    test('rejects a deleted supplier', function () {
        $deleted = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['supplier_id' => $deleted->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('rejects a buyer outside the organisation', function () {
        $outsider = User::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['buyer_id' => $outsider->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['buyer_id']);
    });

    test('rejects a currency that is not allowed', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['currency' => 'XXX']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['currency']);
    });

    test('rejects delivery before the order date', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload([
                'ordered_at' => '2026-12-20',
                'expected_at' => '2026-12-01',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expected_at']);
    });

    test('client supplied po_number is ignored and a new one is always generated', function () {
        $existing = PurchaseOrder::factory()->create(['po_number' => 'PO-EXISTING']);

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload([
                'title' => 'Attempted number spoof',
                'po_number' => 'PO-EXISTING',
            ]))
            ->assertStatus(201);

        $created = PurchaseOrder::where('title', 'Attempted number spoof')->firstOrFail();

        expect($created->po_number)->not->toBe('PO-EXISTING')
            ->and($created->po_number)->toStartWith('PO-');

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $existing->id,
            'po_number' => 'PO-EXISTING',
        ]);
    });

    test('status, amounts and audit columns cannot be set from a request', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/purchase-orders', purchaseOrderPayload([
                'status_id' => PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_RECEIVED),
                'subtotal' => '500.00',
                'discount_amount' => '10.00',
                'tax_amount' => '5.00',
                'total_amount' => '999.00',
                'created_by' => 999999,
                'organisation_id' => 999999,
                'po_number' => 'PO-HIJACKED',
            ]))
            ->assertStatus(201);

        $purchaseOrder = PurchaseOrder::query()->sole();

        expect($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue()
            ->and($purchaseOrder->subtotal)->toBe('0.00')
            ->and($purchaseOrder->discount_amount)->toBe('0.00')
            ->and($purchaseOrder->tax_amount)->toBe('0.00')
            ->and($purchaseOrder->total_amount)->toBe('0.00')
            ->and($purchaseOrder->created_by)->toBe($admin->id)
            ->and($purchaseOrder->organisation_id)->toBe($this->testOrganisation->id)
            ->and($purchaseOrder->po_number)->not->toBe('PO-HIJACKED');
    });

    test('meta supplied on create is stored', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload([
                'meta' => ['source' => 'api'],
            ]))
            ->assertStatus(201);

        expect(PurchaseOrder::query()->sole()->meta)->toBe(['source' => 'api']);
    });

    test('meta must be an array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['meta' => 'not-an-array']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['meta']);
    });

    test('logs purchase order creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_PURCHASE_ORDER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Show')
                ->has('purchaseOrder')
                ->has('abilities')
            );
    });

    test('unauthenticated user cannot view a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->get("/purchase-orders/{$purchaseOrder->id}")->assertRedirect('/login');
    });

    test('user without permission cannot view a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent purchase order', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for a soft-deleted purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(404);
    });

    test('show returns 404 for another organisation\'s purchase order', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => PurchaseOrder::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders/{$foreign->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view the edit form', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders/{$purchaseOrder->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Edit')
                ->has('purchaseOrder')
                ->has('supplierOptions')
            );
    });

    test('unauthenticated user cannot view the edit form', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->get("/purchase-orders/{$purchaseOrder->id}/edit")->assertRedirect('/login');
    });

    test('user without permission cannot view the edit form', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/purchase-orders/{$purchaseOrder->id}/edit")
            ->assertStatus(403);
    });

    test('a purchase order that has been sent has no edit form', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_SENT)
            ->create();

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders/{$purchaseOrder->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create(['title' => 'Old title']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'New title'])
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'New title']);

        $this->assertDatabaseHas('purchase_orders', ['id' => $purchaseOrder->id, 'title' => 'New title']);
    });

    test('patch verb also updates a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create(['notes' => 'Old notes']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['notes' => 'New notes'])
            ->assertStatus(200)
            ->assertJsonFragment(['notes' => 'New notes']);
    });

    test('user without permission cannot update a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'Blocked'])
            ->assertStatus(403);
    });

    test('update fails validation when title is set to null', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['title' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('update fails validation when ordered_at is not a valid date', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->putJson("/purchase-orders/{$purchaseOrder->id}", ['ordered_at' => 'not-a-date'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ordered_at']);
    });

    test('update rejects a supplier from another organisation', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['supplier_id' => $foreign->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('update rejects a buyer outside the organisation', function () {
        $outsider = User::factory()->create();
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['buyer_id' => $outsider->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['buyer_id']);
    });

    test('nullable fields can be cleared by passing null on update', function () {
        $purchaseOrder = PurchaseOrder::factory()->create([
            'description' => 'Some description.',
            'notes' => 'Some notes.',
            'terms' => 'Net 30.',
            'ordered_at' => '2026-12-01',
            'expected_at' => '2026-12-15',
        ]);

        $this->actingAs($this->superAdminUser())
            ->putJson("/purchase-orders/{$purchaseOrder->id}", [
                'description' => null,
                'notes' => null,
                'terms' => null,
                'ordered_at' => null,
                'expected_at' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchaseOrder->id,
            'description' => null,
            'notes' => null,
            'terms' => null,
            'ordered_at' => null,
            'expected_at' => null,
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $purchaseOrder = PurchaseOrder::factory()->create([
            'title' => 'Original order',
            'description' => 'Original description.',
            'notes' => 'Original notes.',
        ]);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['notes' => 'Updated notes'])
            ->assertStatus(200);

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchaseOrder->id,
            'title' => 'Original order',
            'description' => 'Original description.',
            'notes' => 'Updated notes',
        ]);
    });

    test('po_number cannot be changed via update', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $originalNumber = $purchaseOrder->po_number;

        $this->actingAs($this->superAdminUser())
            ->putJson("/purchase-orders/{$purchaseOrder->id}", [
                'po_number' => 'PO-SPOOFED1',
                'title' => 'Renamed order',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchaseOrder->id,
            'po_number' => $originalNumber,
            'title' => 'Renamed order',
        ]);
    });

    test('status and amounts cannot be changed from a request', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", [
                'status_id' => PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_RECEIVED),
                'total_amount' => '1.00',
                'subtotal' => '1.00',
            ])
            ->assertStatus(200);

        $fresh = $purchaseOrder->fresh();

        expect($fresh->total_amount)->toBe('0.00')
            ->and($fresh->subtotal)->toBe('0.00')
            ->and($fresh->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue();
    });

    test('a purchase order that has been sent cannot be edited, even by a super admin', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_SENT)
            ->create(['title' => 'Sent order']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'Changed'])
            ->assertStatus(403);

        expect($purchaseOrder->fresh()->title)->toBe('Sent order');
    });

    test('a discount cannot exceed the subtotal', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['discount_amount' => '5.00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['discount_amount']);
    });

    test('a discount recalculates the total on the server', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchaseOrder->id,
            'quantity' => 1,
            'unit_price' => 100,
            'tax_rate' => 20,
        ]);

        // The discount is validated against the stored subtotal.
        $purchaseOrder->forceFill([
            'subtotal' => '100.00',
            'tax_amount' => '20.00',
            'total_amount' => '120.00',
        ])->save();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['discount_amount' => '10.00'])
            ->assertStatus(200);

        expect($purchaseOrder->fresh()->total_amount)->toBe('110.00');
    });

    test('an admin cannot change an order created by a super admin', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus(201);

        $purchaseOrder = PurchaseOrder::query()->sole();

        $this->actingAs($this->adminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'Taken over'])
            ->assertStatus(403);
    });

    test('update redirects to the show page for non-JSON requests', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->put("/purchase-orders/{$purchaseOrder->id}", ['title' => 'Redirected update'])
            ->assertRedirect("/purchase-orders/{$purchaseOrder->id}");
    });

    test('logs purchase order updates with actor id', function () {
        $actor = $this->adminUser();
        $purchaseOrder = PurchaseOrder::factory()->create(['title' => 'Old title']);

        $this->actingAs($actor)
            ->putJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'New title'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_PURCHASE_ORDER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('purchase_orders', ['id' => $purchaseOrder->id]);
    });

    test('user without permission cannot soft delete a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent purchase order', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/purchase-orders/99999')
            ->assertStatus(404);
    });

    test('destroy records the deleting user', function () {
        $superAdmin = $this->superAdminUser();
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(204);

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchaseOrder->id,
            'deleted_by' => $superAdmin->id,
        ]);
    });

    test('a cancelled purchase order can be deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_CANCELLED)
            ->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('purchase_orders', ['id' => $purchaseOrder->id]);
    });

    test('a purchase order that has been sent cannot be deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_SENT)
            ->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(403);

        $this->assertNotSoftDeleted('purchase_orders', ['id' => $purchaseOrder->id]);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/purchase-orders/{$purchaseOrder->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchaseOrder->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/purchase-orders/{$purchaseOrder->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for a purchase order that is not soft-deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/purchase-orders/{$purchaseOrder->id}/restore")
            ->assertStatus(404);
    });

    test('deleting and then restoring brings the purchase order back', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertStatus(204);

        expect(PurchaseOrder::withTrashed()->find($purchaseOrder->id)->trashed())->toBeTrue();

        $this->actingAs($admin)
            ->postJson("/purchase-orders/{$purchaseOrder->id}/restore")
            ->assertStatus(204);

        expect(PurchaseOrder::find($purchaseOrder->id))->not->toBeNull();
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('purchase_orders', ['id' => $purchaseOrder->id]);
    });

    test('an admin can permanently delete a trashed purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}/force")
            ->assertStatus(204);

        expect(PurchaseOrder::withTrashed()->find($purchaseOrder->id))->toBeNull();
    });

    test('user without permission cannot force delete a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for a purchase order that is not soft-deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete purchase orders', function () {
        $purchaseOrders = PurchaseOrder::factory()->count(3)->create();
        $ids = $purchaseOrders->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('purchase_orders', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('bulk delete never touches another organisation\'s purchase order', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => PurchaseOrder::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/delete', ['ids' => [$foreign->id]])
            ->assertStatus(200)
            ->assertJson(['deleted' => []]);

        expect(PurchaseOrder::withoutGlobalScopes()->find($foreign->id)->trashed())->toBeFalse();
    });

    test('user without permission cannot bulk delete purchase orders', function () {
        $purchaseOrders = PurchaseOrder::factory()->count(2)->create();

        $this->actingAs($this->normalUser())
            ->postJson('/purchase-orders/bulk/delete', ['ids' => $purchaseOrders->pluck('id')->all()])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore purchase orders', function () {
        $purchaseOrders = PurchaseOrder::factory()->count(3)->deleted()->create();
        $ids = $purchaseOrders->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('purchase_orders', ['id' => $id, 'deleted_at' => null]);
        }
    });

    test('bulk restore fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore purchase orders', function () {
        $purchaseOrders = PurchaseOrder::factory()->count(2)->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson('/purchase-orders/bulk/restore', ['ids' => $purchaseOrders->pluck('id')->all()])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export purchase orders as csv', function () {
        PurchaseOrder::factory()->count(2)->create();

        $response = $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/export')
            ->assertStatus(200);

        expect($response->headers->get('content-type'))->toContain('text/csv');
    });

    test('export contains the purchase order title and number', function () {
        $purchaseOrder = PurchaseOrder::factory()->create(['title' => 'Exported order title']);

        $content = $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('Exported order title')
            ->and($content)->toContain($purchaseOrder->po_number);
    });

    test('export never includes another organisation\'s purchase orders', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => PurchaseOrder::factory()->create(['title' => 'Foreign order title']));

        $content = $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->not->toContain('Foreign order title');
    });

    test('export neutralises spreadsheet formula injection', function () {
        PurchaseOrder::factory()->create(['title' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
    });

    test('export writes a single audit log entry', function () {
        $actor = $this->adminUser();
        PurchaseOrder::factory()->count(5)->create();

        $this->actingAs($actor)
            ->get('/purchase-orders/export')
            ->streamedContent();

        $count = Log::query()
            ->where('action_id', Log::ACTION_EXPORT_PURCHASE_ORDER)
            ->where('logged_in_user_id', $actor->id)
            ->count();

        expect($count)->toBe(1);
    });

    test('unauthenticated user cannot export purchase orders', function () {
        $this->get('/purchase-orders/export')->assertRedirect('/login');
    });

    test('user without permission cannot export purchase orders', function () {
        $this->actingAs($this->normalUser())
            ->get('/purchase-orders/export')
            ->assertStatus(403);
    });
});

describe('import', function () {
    test('user without permission cannot preview an import', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/purchase-orders/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('purchase-orders.csv', "supplier_id,title\n1,Test\n"),
            ])
            ->assertStatus(403);
    });

    test('preview fails validation when file is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview fails validation when file is not a csv', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/preview', [
                'file' => UploadedFile::fake()->create('purchase-orders.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview returns a token without persisting any purchase orders', function () {
        Storage::fake('local');
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'purchase-orders.csv',
                    "supplier_id,title\n{$supplier->id},Imported order\n"
                ),
            ])
            ->assertStatus(200)
            ->assertJsonStructure(['token', 'valid_count', 'skipped_count'])
            ->assertJsonPath('valid_count', 1);

        $this->assertDatabaseMissing('purchase_orders', ['title' => 'Imported order']);
    });

    test('preview skips rows with a missing title, a foreign supplier or a bad currency', function () {
        Storage::fake('local');

        $supplier = Supplier::factory()->create();
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $csv = "supplier_id,title,currency\n"
            ."{$supplier->id},,GBP\n"
            ."{$foreign->id},Foreign supplier order,GBP\n"
            ."{$supplier->id},Bad currency,XXX\n";

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('purchase-orders.csv', $csv),
            ])
            ->assertStatus(200)
            ->assertJsonPath('valid_count', 0)
            ->assertJsonPath('skipped_count', 3);
    });

    test('previews and commits only the valid rows', function () {
        Storage::fake('local');

        $admin = $this->superAdminUser();
        $supplier = Supplier::factory()->create();
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $file = UploadedFile::fake()->createWithContent(
            'purchase-orders.csv',
            "supplier_id,title,currency\n"
            ."{$supplier->id},Stationery restock,gbp\n"
            ."{$foreign->id},Foreign supplier order,GBP\n"
            ."{$supplier->id},Bad currency,XXX\n"
        );

        $token = $this->actingAs($admin)
            ->postJson('/purchase-orders/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 1, 'skipped_count' => 2])
            ->json('token');

        $this->actingAs($admin)
            ->postJson('/purchase-orders/import/commit', ['token' => $token])
            ->assertStatus(200)
            ->assertJson(['imported' => 1]);

        $purchaseOrder = PurchaseOrder::query()->sole();

        expect($purchaseOrder->title)->toBe('Stationery restock')
            ->and($purchaseOrder->currency)->toBe('GBP')
            ->and($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue()
            ->and($purchaseOrder->created_by)->toBe($admin->id);

        expect(
            Log::query()->where('action_id', Log::ACTION_IMPORT_PURCHASE_ORDER)->exists()
        )->toBeTrue();
    });

    test('a token cannot be committed by a different user', function () {
        Storage::fake('local');
        $supplier = Supplier::factory()->create();

        $token = $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'purchase-orders.csv',
                    "supplier_id,title\n{$supplier->id},Owned order\n"
                ),
            ])
            ->json('token');

        $this->actingAs($this->adminUser())
            ->postJson('/purchase-orders/import/commit', ['token' => $token])
            ->assertStatus(422);

        $this->assertDatabaseMissing('purchase_orders', ['title' => 'Owned order']);
    });

    test('commit fails validation when token is not a uuid', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/commit', ['token' => 'not-a-uuid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('commit fails validation when token is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders/import/commit', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('user without permission cannot commit an import', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/purchase-orders/import/commit', ['token' => Str::uuid()->toString()])
            ->assertStatus(403);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted purchase orders', function () {
        PurchaseOrder::factory()->count(2)->create();
        $trashed = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 2)
            );

        $this->assertSoftDeleted('purchase_orders', ['id' => $trashed->id]);
    });

    test('index can include trashed purchase orders when requested', function () {
        PurchaseOrder::factory()->count(2)->create();
        PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?trashed=with')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index')
                ->has('purchaseOrders.data', 3)
            );
    });
});

describe('totals', function () {
    test('applies a discount and tax to a subtotal', function () {
        expect(app(TotalsService::class)->applyDiscount('100.00', '10', '20'))->toBe([
            'subtotal' => '100.00',
            'discount_amount' => '10.00',
            'tax_amount' => '20.00',
            'total_amount' => '110.00',
        ]);
    });

    test('rejects a discount larger than the subtotal', function () {
        expect(fn () => app(TotalsService::class)->applyDiscount('10.00', '10.01', '0'))
            ->toThrow(InvalidArgumentException::class);
    });

    test('calculates a line total and its tax with exact decimals', function () {
        $totals = app(TotalsService::class);

        expect($totals->lineTotal('3', '2.50', '10'))->toBe('6.75')
            ->and($totals->lineTax('6.75', '20'))->toBe('1.35');
    });
});
