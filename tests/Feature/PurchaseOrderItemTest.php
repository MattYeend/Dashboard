<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatus;
use Database\Seeders\PurchaseOrderItemSeeder;
use Database\Seeders\PurchaseOrderStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    // New orders are only drafts if this organisation's statuses exist.
    app(PurchaseOrderStatusSeeder::class)
        ->seedForOrganisation((int) $this->testOrganisation->id);
});

/**
 * The nested URL for a purchase order's items.
 */
function purchaseOrderItemsUrl(PurchaseOrder $purchaseOrder, string $suffix = ''): string
{
    return "/purchase-orders/{$purchaseOrder->id}/purchase-order-items{$suffix}";
}

describe('index', function () {
    test('authenticated user with permission can list the lines of a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        PurchaseOrderItem::factory()->count(3)->create(['purchase_order_id' => $purchaseOrder->id]);

        $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Index')
                ->has('purchaseOrderItems.data', 3)
                ->where('purchaseOrder.id', $purchaseOrder->id)
            );
    });

    test('the list only contains the lines of the purchase order in the URL', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $other = PurchaseOrder::factory()->create();

        $mine = PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id]);
        PurchaseOrderItem::factory()->count(2)->create(['purchase_order_id' => $other->id]);

        $this->actingAs($this->adminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Index')
                ->has('purchaseOrderItems.data', 1)
                ->where('purchaseOrderItems.data.0.id', $mine->id)
            );
    });

    test('search matches the name', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $match = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchaseOrder->id,
            'name' => 'Quillfeather ink',
        ]);
        PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id, 'name' => 'Stapler']);

        $this->actingAs($this->adminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '?search=Quillfeather'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Index')
                ->has('purchaseOrderItems.data', 1)
                ->where('purchaseOrderItems.data.0.id', $match->id)
            );
    });

    test('an unknown sort column falls back to position', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id, 'position' => 2]);
        $first = PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id, 'position' => 1]);

        $this->actingAs($this->adminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '?sort_by=password;drop'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Index')
                ->where('purchaseOrderItems.data.0.id', $first->id)
            );
    });

    test('unauthenticated user cannot list purchase order items', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->get(purchaseOrderItemsUrl($purchaseOrder))
            ->assertRedirect('/login');
    });

    test('user without permission cannot list purchase order items', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get(purchaseOrderItemsUrl($purchaseOrder))
            ->assertStatus(403);
    });

    test('a purchase order that does not exist returns 404', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/99999/purchase-order-items')
            ->assertStatus(404);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '/create'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Create')
                ->has('productOptions')
            );
    });

    test('user without permission cannot view create form', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->normalUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '/create'))
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('a line cannot be added to a sent purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_SENT)
            ->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Gloves',
                'quantity' => 1,
                'unit_price' => 1,
            ])
            ->assertStatus(403);

        expect(PurchaseOrderItem::count())->toBe(0);
    });

    test('authenticated user with permission can create a line and the server calculates the totals', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Safety gloves',
                'quantity' => 2.5,
                'unit_price' => 10,
                'tax_rate' => 20,
            ])
            ->assertStatus(201);

        $item = PurchaseOrderItem::firstOrFail();

        expect($item->purchase_order_id)->toBe($purchaseOrder->id)
            ->and($item->created_by)->toBe($superAdmin->id)
            ->and($item->line_total)->toBe('25.00')
            ->and($item->line_tax)->toBe('5.00')
            ->and($item->quantity_received)->toBe('0.00');
    });

    test('a request can never set the purchase order, received quantity or totals', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $other = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Safety gloves',
                'quantity' => 1,
                'unit_price' => 10,
                'tax_rate' => 0,
                'purchase_order_id' => $other->id,
                'quantity_received' => 1,
                'line_total' => 9999,
                'line_tax' => 9999,
                'organisation_id' => 999,
            ])
            ->assertStatus(201);

        $item = PurchaseOrderItem::firstOrFail();

        expect($item->purchase_order_id)->toBe($purchaseOrder->id)
            ->and($item->quantity_received)->toBe('0.00')
            ->and($item->line_total)->toBe('10.00')
            ->and($item->line_tax)->toBe('0.00')
            ->and($item->organisation_id)->not->toBe(999);
    });

    test('the name and price are copied from the product', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $product = Product::factory()->create(['name' => 'Standing desk', 'cost_price' => 199.99]);

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'product_id' => $product->id,
                'name' => 'Ignored name',
                'unit_price' => 1,
                'quantity' => 2,
                'tax_rate' => 20,
            ])
            ->assertStatus(201);

        $item = PurchaseOrderItem::firstOrFail();

        expect($item->name)->toBe('Standing desk')
            ->and($item->unit_price)->toBe('199.99')
            ->and($item->line_total)->toBe('399.98');
    });

    test('the supplied unit price is kept when the product has no cost price', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $product = Product::factory()->create(['name' => 'Standing desk', 'cost_price' => null]);

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'product_id' => $product->id,
                'unit_price' => 150,
                'quantity' => 2,
                'tax_rate' => 20,
            ])
            ->assertStatus(201);

        $item = PurchaseOrderItem::firstOrFail();

        expect($item->name)->toBe('Standing desk')
            ->and($item->unit_price)->toBe('150.00')
            ->and($item->line_total)->toBe('300.00');
    });

    test('a later product change never alters an existing line', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $product = Product::factory()->create(['name' => 'Standing desk', 'cost_price' => 199.99]);

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'product_id' => $product->id,
                'quantity' => 1,
            ])
            ->assertStatus(201);

        $product->forceFill(['name' => 'Renamed desk', 'cost_price' => 500])->save();

        $item = PurchaseOrderItem::firstOrFail();

        expect($item->refresh()->name)->toBe('Standing desk')
            ->and($item->unit_price)->toBe('199.99');
    });

    test('the position defaults to the next free position', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id, 'position' => 4]);

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Gloves',
                'quantity' => 1,
                'unit_price' => 1,
            ])
            ->assertStatus(201);

        expect(PurchaseOrderItem::orderByDesc('id')->firstOrFail()->position)->toBe(5);
    });

    test('validation fails for an empty payload', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'quantity', 'unit_price']);
    });

    test('validation fails for a negative, zero or oversized value', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Gloves',
                'quantity' => 0,
                'unit_price' => -1,
                'tax_rate' => 150,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['quantity', 'unit_price', 'tax_rate']);
    });

    test('validation fails for a product that does not exist', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'product_id' => 99999,
                'quantity' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['product_id']);
    });

    test('user without permission cannot create a line', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->normalUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Gloves',
                'quantity' => 1,
                'unit_price' => 1,
            ])
            ->assertStatus(403);
    });

    test('logs the creation with actor id', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson(purchaseOrderItemsUrl($purchaseOrder), [
                'name' => 'Gloves',
                'quantity' => 1,
                'unit_price' => 1,
            ])
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_PURCHASE_ORDER_ITEM)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view a line', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Show')
                ->has('purchaseOrderItem')
                ->where('purchaseOrderItem.id', $item->id)
            );
    });

    test('a line under a different purchase order returns 404', function () {
        $item = PurchaseOrderItem::factory()->create();
        $other = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($other, "/{$item->id}"))
            ->assertStatus(404);
    });

    test('user without permission cannot view a line', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(403);
    });

    test('show returns 404 for a soft-deleted line', function () {
        $item = PurchaseOrderItem::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view the edit form', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->adminUser())
            ->get(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/edit"))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrderItems/Edit')
                ->has('purchaseOrderItem')
                ->has('productOptions')
            );
    });

    test('user without permission cannot view edit form', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->normalUser())
            ->get(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/edit"))
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update a line and the totals are recalculated', function () {
        $item = PurchaseOrderItem::factory()->create([
            'quantity' => 1,
            'unit_price' => 10,
            'tax_rate' => 20,
        ]);

        $this->actingAs($this->adminUser())
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), [
                'quantity' => 4,
                'unit_price' => 12.5,
            ])
            ->assertStatus(200);

        $item->refresh();

        expect($item->line_total)->toBe('50.00')
            ->and($item->line_tax)->toBe('10.00');
    });

    test('patch verb also updates a line', function () {
        $item = PurchaseOrderItem::factory()->create(['name' => 'Old name']);

        $this->actingAs($this->adminUser())
            ->patchJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), ['name' => 'New name'])
            ->assertStatus(200);

        expect($item->refresh()->name)->toBe('New name');
    });

    test('omitted fields are not cleared on update', function () {
        $item = PurchaseOrderItem::factory()->create([
            'description' => 'Keep me',
            'unit' => 'box',
        ]);

        $this->actingAs($this->adminUser())
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), ['name' => 'Renamed'])
            ->assertStatus(200);

        $item->refresh();

        expect($item->description)->toBe('Keep me')
            ->and($item->unit)->toBe('box');
    });

    test('the quantity cannot drop below what has been received', function () {
        $item = PurchaseOrderItem::factory()->received(8)->create(['quantity' => 10]);

        $this->actingAs($this->adminUser())
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), ['quantity' => 5])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        expect($item->refresh()->quantity)->toBe('10.00');
    });

    test('changing the product takes a new snapshot', function () {
        $item = PurchaseOrderItem::factory()->create(['quantity' => 2, 'tax_rate' => 0]);
        $product = Product::factory()->create(['name' => 'Office chair', 'cost_price' => 80]);

        $this->actingAs($this->adminUser())
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), ['product_id' => $product->id])
            ->assertStatus(200);

        $item->refresh();

        expect($item->name)->toBe('Office chair')
            ->and($item->unit_price)->toBe('80.00')
            ->and($item->line_total)->toBe('160.00');
    });

    test('a request can never change the purchase order, received quantity or totals', function () {
        $item = PurchaseOrderItem::factory()->create();
        $other = PurchaseOrder::factory()->create();
        $purchaseOrderId = $item->purchase_order_id;

        $this->actingAs($this->adminUser())
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), [
                'name' => 'Renamed',
                'purchase_order_id' => $other->id,
                'quantity_received' => 9999,
                'line_total' => 1,
                'line_tax' => 1,
            ])
            ->assertStatus(200);

        $item->refresh();

        expect($item->purchase_order_id)->toBe($purchaseOrderId)
            ->and($item->quantity_received)->toBe('0.00')
            ->and($item->line_total)->not->toBe('1.00');
    });

    test('a line under a different purchase order cannot be updated', function () {
        $item = PurchaseOrderItem::factory()->create(['name' => 'Original']);
        $other = PurchaseOrder::factory()->create();

        $this->actingAs($this->adminUser())
            ->putJson(purchaseOrderItemsUrl($other, "/{$item->id}"), ['name' => 'Hacked'])
            ->assertStatus(404);

        expect($item->refresh()->name)->toBe('Original');
    });

    test('user without permission cannot update a line', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->normalUser())
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), ['name' => 'Renamed'])
            ->assertStatus(403);
    });

    test('logs the update with actor id', function () {
        $actor = $this->adminUser();
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($actor)
            ->putJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"), ['name' => 'Renamed'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_PURCHASE_ORDER_ITEM)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a line', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(204);

        $this->assertSoftDeleted('purchase_order_items', ['id' => $item->id]);
    });

    test('a line that has received stock cannot be deleted', function () {
        $item = PurchaseOrderItem::factory()->received(3)->create();

        $this->actingAs($this->adminUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(403);

        $this->assertDatabaseHas('purchase_order_items', [
            'id' => $item->id,
            'deleted_at' => null,
        ]);
    });

    test('a super admin cannot delete a line that has received stock either, because the service refuses', function () {
        $item = PurchaseOrderItem::factory()->received(3)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(403);

        $this->assertDatabaseHas('purchase_order_items', [
            'id' => $item->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot soft delete a line', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent line', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson(purchaseOrderItemsUrl($purchaseOrder, '/99999'))
            ->assertStatus(404);
    });

    test('logs the deletion with actor id', function () {
        $actor = $this->adminUser();
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($actor)
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}"))
            ->assertStatus(204);

        $log = Log::query()
            ->where('action_id', Log::ACTION_DELETE_PURCHASE_ORDER_ITEM)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('before');
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted line', function () {
        $item = PurchaseOrderItem::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->postJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/restore"))
            ->assertStatus(204);

        $this->assertDatabaseHas('purchase_order_items', [
            'id' => $item->id,
            'deleted_at' => null,
        ]);
    });

    test('a line cannot be restored through a different purchase order', function () {
        $item = PurchaseOrderItem::factory()->deleted()->create();
        $other = PurchaseOrder::factory()->create();

        $this->actingAs($this->adminUser())
            ->postJson(purchaseOrderItemsUrl($other, "/{$item->id}/restore"))
            ->assertStatus(404);

        $this->assertSoftDeleted('purchase_order_items', ['id' => $item->id]);
    });

    test('user without permission cannot restore a line', function () {
        $item = PurchaseOrderItem::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/restore"))
            ->assertStatus(403);
    });

    test('restore returns 404 for a line that is not soft-deleted', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/restore"))
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a soft-deleted line', function () {
        $item = PurchaseOrderItem::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/force"))
            ->assertStatus(204);

        $this->assertDatabaseMissing('purchase_order_items', ['id' => $item->id]);
    });

    test('user without permission cannot force delete a line', function () {
        $item = PurchaseOrderItem::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/force"))
            ->assertStatus(403);
    });

    test('force delete returns 404 for a line that is not soft-deleted', function () {
        $item = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson(purchaseOrderItemsUrl($item->purchaseOrder, "/{$item->id}/force"))
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete lines', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $ids = PurchaseOrderItem::factory()->count(3)->create(['purchase_order_id' => $purchaseOrder->id])->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/delete'), ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['deleted' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('purchase_order_items', ['id' => $id]);
        }
    });

    test('bulk delete skips lines that have received stock', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $received = PurchaseOrderItem::factory()->received(2)->create(['purchase_order_id' => $purchaseOrder->id]);
        $open = PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id]);

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/delete'), ['ids' => [$received->id, $open->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$open->id],
                'skipped' => [$received->id],
            ]);
    });

    test('bulk delete ignores lines that belong to a different purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $foreign = PurchaseOrderItem::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/delete'), ['ids' => [$foreign->id]])
            ->assertStatus(200)
            ->assertJson(['deleted' => [], 'skipped' => [$foreign->id]]);

        $this->assertDatabaseHas('purchase_order_items', [
            'id' => $foreign->id,
            'deleted_at' => null,
        ]);
    });

    test('bulk delete fails validation with empty ids array', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/delete'), ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk delete lines', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $ids = PurchaseOrderItem::factory()->count(2)->create(['purchase_order_id' => $purchaseOrder->id])->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/delete'), ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore lines', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $ids = PurchaseOrderItem::factory()->count(3)->deleted()->create(['purchase_order_id' => $purchaseOrder->id])->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/restore'), ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson(['restored' => $ids, 'skipped' => []]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('purchase_order_items', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/restore'), ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('user without permission cannot bulk restore lines', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $ids = PurchaseOrderItem::factory()->count(2)->deleted()->create(['purchase_order_id' => $purchaseOrder->id])->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson(purchaseOrderItemsUrl($purchaseOrder, '/bulk/restore'), ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export the lines of a purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        PurchaseOrderItem::factory()->create(['purchase_order_id' => $purchaseOrder->id, 'name' => 'Safety gloves']);
        PurchaseOrderItem::factory()->create(['name' => 'Someone elses line']);

        $content = $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '/export'))
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('Safety gloves')
            ->and($content)->not->toContain('Someone elses line');
    });

    test('exported cells that start with a formula character are neutralised', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchaseOrder->id,
            'name' => '=HYPERLINK("http://example.test")',
        ]);

        $content = $this->actingAs($this->superAdminUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '/export'))
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain("'=HYPERLINK");
    });

    test('user without permission cannot export lines', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->normalUser())
            ->get(purchaseOrderItemsUrl($purchaseOrder, '/export'))
            ->assertStatus(403);
    });

    test('logs the export with actor id', function () {
        $actor = $this->adminUser();
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($actor)
            ->get(purchaseOrderItemsUrl($purchaseOrder, '/export'))
            ->assertStatus(200)
            ->streamedContent();

        $log = Log::query()
            ->where('action_id', Log::ACTION_EXPORT_PURCHASE_ORDER_ITEM)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull();
    });
});

describe('model', function () {
    test('the outstanding quantity is the ordered quantity less the received quantity', function () {
        $item = PurchaseOrderItem::factory()->received(4)->create(['quantity' => 10]);

        expect($item->quantityOutstanding())->toBe('6.00');
    });

    test('the outstanding quantity never goes below zero', function () {
        $item = PurchaseOrderItem::factory()->create(['quantity' => 2]);
        $item->forceFill(['quantity_received' => 5]);

        expect($item->quantityOutstanding())->toBe('0.00');
    });
});

describe('seeder', function () {
    test('the seeder creates sample lines on existing purchase orders and is idempotent', function () {
        $this->superAdminUser();

        PurchaseOrder::factory()->count(2)->create();

        $seeder = app(PurchaseOrderItemSeeder::class);

        $seeder->seedForOrganisation($this->testOrganisation);
        $ids = PurchaseOrderItem::orderBy('id')->pluck('id')->all();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect($ids)->not->toBeEmpty()
            ->and(PurchaseOrderItem::orderBy('id')->pluck('id')->all())->toBe($ids);
    });

    test('seeded lines never receive more than was ordered and the totals add up', function () {
        $this->superAdminUser();

        PurchaseOrder::factory()->count(2)->create();

        app(PurchaseOrderItemSeeder::class)->seedForOrganisation($this->testOrganisation);

        PurchaseOrderItem::all()->each(function (PurchaseOrderItem $item): void {
            expect((float) $item->quantity_received)->toBeLessThanOrEqual((float) $item->quantity)
                ->and((float) $item->line_total)->toBe(round((float) $item->quantity * (float) $item->unit_price, 2));
        });
    });

    test('nothing is seeded without purchase orders', function () {
        $this->superAdminUser();

        app(PurchaseOrderItemSeeder::class)->seedForOrganisation($this->testOrganisation);

        expect(PurchaseOrderItem::count())->toBe(0);
    });

    test('a soft-deleted seeded line is not recreated', function () {
        $this->superAdminUser();

        PurchaseOrder::factory()->count(2)->create();

        $seeder = app(PurchaseOrderItemSeeder::class);
        $seeder->seedForOrganisation($this->testOrganisation);

        $total = PurchaseOrderItem::count();

        PurchaseOrderItem::firstOrFail()->delete();

        $seeder->seedForOrganisation($this->testOrganisation);

        expect(PurchaseOrderItem::withTrashed()->count())->toBe($total)
            ->and(PurchaseOrderItem::count())->toBe($total - 1);
    });
});
