<?php

declare(strict_types=1);

use App\Mail\PurchaseOrderMail;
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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    config(['purchasing.approval_threshold' => 5000]);
    Notification::fake();
});

/**
 * Create a purchase order with one line of five units.
 */
function workflowPurchaseOrder(
    string $status,
    User $buyer,
    float $price = 10,
    string $currency = 'GBP',
): PurchaseOrder {
    test()->actingAs($buyer);

    $organisation = $buyer->organisations()->firstOrFail();
    $organisation->makeCurrent();

    app(PurchaseOrderStatusSeeder::class)
        ->seedForOrganisation((int) $organisation->id);

    $supplier = Supplier::factory()->create([
        'organisation_id' => $organisation->id,
        'is_active' => true,
        'email' => 'orders@supplier.test',
    ]);

    $order = PurchaseOrder::factory()->create([
        'organisation_id' => $organisation->id,
        'status_id' => PurchaseOrderStatus::idForKey($status),
        'supplier_id' => $supplier->id,
        'buyer_id' => $buyer->id,
        'created_by' => $buyer->id,
        'currency' => $currency,
        'discount_amount' => 0,
    ]);

    PurchaseOrderItem::factory()->for($order, 'purchaseOrder')->create([
        'quantity' => 5,
        'quantity_received' => 0,
        'unit_price' => $price,
        'tax_rate' => 20,
    ]);

    $order = app(TotalsService::class)->recalculate($order->refresh());

    // Sign out so that each test controls its own authentication.
    app('auth')->forgetGuards();

    return $order;
}

/**
 * Assert the order is stored with the given status.
 */
function expectPurchaseOrderStatus(PurchaseOrder $order, string $status): void
{
    expect($order->fresh()->status_id)->toBe(PurchaseOrderStatus::idForKey($status));
}

describe('show', function () {
    test('draft purchase order page includes the workflow permissions', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);

        $this->actingAs($superAdmin)
            ->get("/purchase-orders/{$order->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Show')
                ->where('workflow.can_send', true)
                ->where('workflow.can_receive', false)
                ->where('workflow.can_cancel', true)
                ->has('receivableItems', 0)
            );
    });

    test('sent purchase order page includes the receivable lines', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $superAdmin);

        $this->actingAs($superAdmin)
            ->get("/purchase-orders/{$order->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('workflow.can_receive', true)
                ->has('receivableItems', 1)
            );
    });
});

describe('send', function () {
    test('user cannot send a purchase order from another organisation', function () {
        $buyer = $this->adminUser();
        $outsider = User::factory()->create();
        $outsiderOrganisation = Organisation::factory()->create();

        $outsiderOrganisation->addActiveMember($outsider->id);

        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $buyer);
        $originalStatusId = $order->status_id;

        $this->actingAsWithoutOrganisation($outsider)
            ->withSession([
                'current_organisation_id' => $outsiderOrganisation->id,
            ])
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertNotFound();

        expect($order->fresh()->status_id)->toBe($originalStatusId);
        Mail::assertNotQueued(PurchaseOrderMail::class);
    });
    test('authenticated user with permission can send a draft purchase order', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(200);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_SENT);
        expect($order->fresh()->sent_at)->not->toBeNull();
        Mail::assertQueued(PurchaseOrderMail::class, 1);
    });

    test('unauthenticated user cannot send a purchase order', function () {
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $this->superAdminUser());

        $this->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(401);
    });

    test('user without permission cannot send a purchase order', function () {
        $user = $this->normalUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $user);

        $this->actingAs($user)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(403);

        Mail::assertNotQueued(PurchaseOrderMail::class);
    });

    test('send fails validation when there are no lines', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);
        $order->purchaseOrderItems()->delete();

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        Mail::assertNotQueued(PurchaseOrderMail::class);
    });

    test('send fails validation when the supplier is inactive', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);
        $order->supplier->forceFill(['is_active' => false])->save();

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier']);
    });

    test('sending twice only queues one email', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(200);

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(422);

        Mail::assertQueued(PurchaseOrderMail::class, 1);
    });

    test('buyer cannot approve their own order above the threshold', function () {
        $buyer = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $buyer, 2000);

        $this->actingAs($buyer)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['approval']);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_DRAFT);
    });

    test('a second user can approve an order above the threshold', function () {
        $buyer = $this->superAdminUser();
        $approver = $this->superAdminUser();
        $buyerOrganisation = $buyer->organisations()->firstOrFail();
        $buyerOrganisation->makeCurrent();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $buyer, 2000);

        $this->actingAs($approver)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(200);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_SENT);
    });

    test('buyer cannot approve their own non GBP order', function () {
        $buyer = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $buyer, 10, 'USD');

        $this->actingAs($buyer)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['approval']);
    });

    test('logs sending with actor id', function () {
        $actor = $this->adminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $actor);

        $this->actingAs($actor)
            ->postJson("/purchase-orders/{$order->id}/send")
            ->assertStatus(200);

        $log = Log::query()
            ->where('action_id', Log::ACTION_SEND_PURCHASE_ORDER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull();
    });

    test('send returns 404 for a non-existent purchase order', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/purchase-orders/99999/send')
            ->assertStatus(404);
    });
});

describe('receive', function () {
    test('partial then full receipt moves the order to received', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $superAdmin);
        $item = $order->purchaseOrderItems()->firstOrFail();

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$item->id => 2]])
            ->assertStatus(200);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED);

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$item->id => 3]])
            ->assertStatus(200);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_RECEIVED);
        expect($order->fresh()->received_at)->not->toBeNull();
    });

    test('receiving more than ordered is rejected', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $superAdmin);
        $item = $order->purchaseOrderItems()->firstOrFail();

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$item->id => 6]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(["items.{$item->id}"]);

        expect((float) $item->fresh()->quantity_received)->toBe(0.0);
    });

    test('receiving a line from another order is rejected', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $superAdmin);
        $otherOrder = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $superAdmin);
        $otherItem = $otherOrder->purchaseOrderItems()->firstOrFail();

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$otherItem->id => 1]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        expect((float) $otherItem->fresh()->quantity_received)->toBe(0.0);
    });

    test('a draft purchase order cannot be received', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);
        $item = $order->purchaseOrderItems()->firstOrFail();

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$item->id => 1]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    });

    test('user without permission cannot receive goods', function () {
        $user = $this->userWithNoPermissions();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $user);
        $item = $order->purchaseOrderItems()->firstOrFail();

        $this->actingAs($user)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$item->id => 1]])
            ->assertStatus(403);
    });

    test('logs receipts with actor id', function () {
        $actor = $this->adminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_SENT, $actor);
        $item = $order->purchaseOrderItems()->firstOrFail();

        $this->actingAs($actor)
            ->postJson("/purchase-orders/{$order->id}/receive", ['items' => [$item->id => 1]])
            ->assertStatus(200);

        $log = Log::query()
            ->where('action_id', Log::ACTION_RECEIVE_PURCHASE_ORDER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['quantities']);
    });
});

describe('cancel', function () {
    test('authenticated user with permission can cancel a draft purchase order', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $superAdmin);

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/cancel")
            ->assertStatus(200);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_CANCELLED);
        expect($order->fresh()->cancelled_at)->not->toBeNull();
    });

    test('a received purchase order cannot be cancelled', function () {
        $superAdmin = $this->superAdminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_RECEIVED, $superAdmin);

        $this->actingAs($superAdmin)
            ->postJson("/purchase-orders/{$order->id}/cancel")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        expectPurchaseOrderStatus($order, PurchaseOrderStatus::KEY_RECEIVED);
    });

    test('user without permission cannot cancel a purchase order', function () {
        $user = $this->normalUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $user);

        $this->actingAs($user)
            ->postJson("/purchase-orders/{$order->id}/cancel")
            ->assertStatus(403);
    });

    test('logs cancellation with actor id', function () {
        $actor = $this->adminUser();
        $order = workflowPurchaseOrder(PurchaseOrderStatus::KEY_DRAFT, $actor);

        $this->actingAs($actor)
            ->postJson("/purchase-orders/{$order->id}/cancel")
            ->assertStatus(200);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CANCEL_PURCHASE_ORDER)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull();
    });
});
