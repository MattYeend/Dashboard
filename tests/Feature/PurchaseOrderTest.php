<?php

declare(strict_types=1);

use App\Models\Log;
use App\Models\Organisation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseOrders\TotalsService;
use Database\Seeders\PurchaseOrderStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

describe('index', function () {
    test('a permitted user can list purchase orders', function () {
        PurchaseOrder::factory()->count(3)->create();

        // The Vue pages arrive with the frontend issue, so do not look for them.
        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index', false)
                ->has('purchaseOrders.data', 3));
    });

    test('a guest is redirected to login', function () {
        $this->get('/purchase-orders')->assertRedirect('/login');
    });

    test('a user without permission is forbidden', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/purchase-orders')
            ->assertForbidden();
    });

    test('search never returns another organisation\'s purchase order', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => PurchaseOrder::factory()->create(['title' => 'Foreign order']));

        $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders?search=Foreign')
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index', false)
                ->has('purchaseOrders.data', 0));
    });

    test('the status filter narrows the list', function () {
        PurchaseOrder::factory()->create();
        PurchaseOrder::factory()->withStatus(PurchaseOrderStatus::KEY_SENT)->create();

        $draftId = PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_DRAFT);

        $this->actingAs($this->superAdminUser())
            ->get("/purchase-orders?status_id={$draftId}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseOrders/Index', false)
                ->has('purchaseOrders.data', 1));
    });
});

describe('roles', function () {
    test('each role can or cannot view purchase orders as the seeder intends', function (string $role, bool $allowed) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $response = $this->actingAs($user)->get('/purchase-orders');

        $allowed ? $response->assertOk() : $response->assertForbidden();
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

    test('only an admin can create purchase orders', function (string $role, int $status) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $this->actingAs($user)
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertStatus($status);
    })->with([
        'Admin' => ['Admin', 201],
        'Manager' => ['Manager', 403],
        'Editor' => ['Editor', 403],
        'Viewer' => ['Viewer', 403],
    ]);
});

describe('store', function () {
    test('a permitted user can create a draft purchase order', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertCreated();

        $purchaseOrder = PurchaseOrder::query()->sole();

        expect($purchaseOrder->po_number)->toStartWith('PO-')
            ->and($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue()
            ->and($purchaseOrder->organisation_id)->toBe($this->testOrganisation->id)
            ->and($purchaseOrder->created_by)->toBe($admin->id)
            ->and($purchaseOrder->total_amount)->toBe('0.00')
            ->and($purchaseOrder->currency)->toBe('GBP');
    });

    test('status, amounts and audit columns cannot be set from a request', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/purchase-orders', purchaseOrderPayload([
                'status_id' => PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_RECEIVED),
                'subtotal' => '500.00',
                'total_amount' => '999.00',
                'created_by' => 999999,
                'po_number' => 'PO-HIJACKED',
            ]))
            ->assertCreated();

        $purchaseOrder = PurchaseOrder::query()->sole();

        expect($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue()
            ->and($purchaseOrder->subtotal)->toBe('0.00')
            ->and($purchaseOrder->total_amount)->toBe('0.00')
            ->and($purchaseOrder->created_by)->toBe($admin->id)
            ->and($purchaseOrder->po_number)->not->toBe('PO-HIJACKED');
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', [])
            ->assertJsonValidationErrors(['supplier_id', 'title']);
    });

    test('rejects a supplier from another organisation or a deleted supplier', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());
        $deleted = Supplier::factory()->deleted()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/purchase-orders', purchaseOrderPayload(['supplier_id' => $foreign->id]))
            ->assertJsonValidationErrors(['supplier_id']);

        $this->actingAs($admin)
            ->postJson('/purchase-orders', purchaseOrderPayload(['supplier_id' => $deleted->id]))
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('rejects a buyer outside the organisation', function () {
        $outsider = User::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload(['buyer_id' => $outsider->id]))
            ->assertJsonValidationErrors(['buyer_id']);
    });

    test('rejects a currency that is not allowed and delivery before the order date', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/purchase-orders', purchaseOrderPayload([
                'currency' => 'XXX',
                'ordered_at' => '2026-12-20',
                'expected_at' => '2026-12-01',
            ]))
            ->assertJsonValidationErrors(['currency', 'expected_at']);
    });

    test('a user without permission cannot create', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertForbidden();
    });
});

describe('update', function () {
    test('a patch leaves the fields it did not send alone', function () {
        $purchaseOrder = PurchaseOrder::factory()->create(['title' => 'Original order']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['notes' => 'Updated notes'])
            ->assertOk();

        $purchaseOrder->refresh();

        expect($purchaseOrder->title)->toBe('Original order')
            ->and($purchaseOrder->notes)->toBe('Updated notes');
    });

    test('a purchase order that has been sent cannot be edited, even by a super admin', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_SENT)
            ->create(['title' => 'Sent order']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'Changed'])
            ->assertForbidden();

        expect($purchaseOrder->fresh()->title)->toBe('Sent order');
    });

    test('amounts cannot be changed from a request', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", [
                'total_amount' => '1.00',
                'subtotal' => '1.00',
            ])
            ->assertOk();

        expect($purchaseOrder->fresh()->total_amount)->toBe('0.00');
    });

    test('a discount cannot exceed the subtotal', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['discount_amount' => '5.00'])
            ->assertJsonValidationErrors(['discount_amount']);
    });

    test('a discount recalculates the total on the server', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $purchaseOrder->forceFill([
            'subtotal' => '100.00',
            'tax_amount' => '20.00',
            'total_amount' => '120.00',
        ])->save();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['discount_amount' => '10.00'])
            ->assertOk();

        expect($purchaseOrder->fresh()->total_amount)->toBe('110.00');
    });

    test('an admin cannot change an order created by a super admin', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/purchase-orders', purchaseOrderPayload())
            ->assertCreated();

        $purchaseOrder = PurchaseOrder::query()->sole();

        $this->actingAs($this->adminUser())
            ->patchJson("/purchase-orders/{$purchaseOrder->id}", ['title' => 'Taken over'])
            ->assertForbidden();
    });

    test('logs purchase order updates with the actor id', function () {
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

describe('delete and restore', function () {
    test('deleting soft deletes and restoring brings it back', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertNoContent();

        expect(PurchaseOrder::withTrashed()->find($purchaseOrder->id)->trashed())->toBeTrue();

        $this->actingAs($admin)
            ->postJson("/purchase-orders/{$purchaseOrder->id}/restore")
            ->assertNoContent();

        expect(PurchaseOrder::find($purchaseOrder->id))->not->toBeNull();
    });

    test('a cancelled purchase order can be deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_CANCELLED)
            ->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertNoContent();
    });

    test('a purchase order that has been sent cannot be deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()
            ->withStatus(PurchaseOrderStatus::KEY_SENT)
            ->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}")
            ->assertForbidden();

        expect(PurchaseOrder::find($purchaseOrder->id))->not->toBeNull();
    });

    test('an admin can permanently delete a trashed purchase order', function () {
        $purchaseOrder = PurchaseOrder::factory()->deleted()->create();

        $this->actingAs($this->adminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}/force")
            ->assertNoContent();

        expect(PurchaseOrder::withTrashed()->find($purchaseOrder->id))->toBeNull();
    });

    test('an active purchase order cannot be permanently deleted', function () {
        $purchaseOrder = PurchaseOrder::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/purchase-orders/{$purchaseOrder->id}/force")
            ->assertNotFound();
    });
});

describe('import', function () {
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
            ->assertOk()
            ->assertJson(['valid_count' => 1, 'skipped_count' => 2])
            ->json('token');

        $this->actingAs($admin)
            ->postJson('/purchase-orders/import/commit', ['token' => $token])
            ->assertOk()
            ->assertJson(['imported' => 1]);

        $purchaseOrder = PurchaseOrder::query()->sole();

        expect($purchaseOrder->title)->toBe('Stationery restock')
            ->and($purchaseOrder->currency)->toBe('GBP')
            ->and($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT))->toBeTrue()
            ->and($purchaseOrder->created_by)->toBe($admin->id);
    });
});

describe('export', function () {
    test('neutralises spreadsheet formulas', function () {
        PurchaseOrder::factory()->create(['title' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->superAdminUser())
            ->get('/purchase-orders/export')
            ->assertOk()
            ->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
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