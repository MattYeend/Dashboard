<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\Supplier;
use Database\Seeders\ExpenseStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    // The Vue pages arrive in the frontend issue.
    config(['inertia.testing.ensure_pages_exist' => false]);

    app(ExpenseStatusSeeder::class)
        ->seedForOrganisation((int) $this->testOrganisation()->id);
});

function expensePayload(array $overrides = []): array
{
    return [
        'description' => 'Train to client site',
        'category' => 'travel',
        'incurred_on' => now()->subDay()->toDateString(),
        'amount' => '42.50',
        'tax_amount' => '8.50',
        ...$overrides,
    ];
}

describe('index', function () {
    test('permitted user can list expenses', function () {
        $admin = $this->superAdminUser();
        Expense::factory()->count(3)->create();

        $this->actingAs($admin)
            ->get('/expenses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index')
                ->has('expenses.data', 3));
    });

    test('guest is redirected to login', function () {
        $this->get('/expenses')->assertRedirect('/login');
    });

    test('user without permission is forbidden', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/expenses')
            ->assertForbidden();
    });

    test('the plain User role cannot list expenses', function () {
        $this->actingAs($this->normalUser())
            ->get('/expenses')
            ->assertForbidden();
    });
});

describe('store', function () {
    test('the server sets the total, claimant and draft status', function () {
        $admin = $this->superAdminUser();
        $other = $this->createTenantUser();

        $this->actingAs($admin)
            ->postJson('/expenses', expensePayload([
                'user_id' => $other->id,
                'total_amount' => '1.00',
                'status_id' => ExpenseStatus::idForKey(ExpenseStatus::KEY_APPROVED),
            ]))
            ->assertCreated();

        $expense = Expense::query()->sole();

        expect($expense->total_amount)->toBe('51.00')
            ->and($expense->user_id)->toBe($admin->id)
            ->and($expense->isStatus(ExpenseStatus::KEY_DRAFT))->toBeTrue();
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description', 'category', 'incurred_on', 'amount']);
    });

    test('a supplier outside the current organisation is rejected', function () {
        $admin = $this->superAdminUser();
        $supplier = Supplier::factory()->create();
        $supplier->forceFill(['organisation_id' => null])->saveQuietly();

        $this->actingAs($admin)
            ->postJson('/expenses', expensePayload(['supplier_id' => $supplier->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('user without permission cannot create', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/expenses', expensePayload())
            ->assertForbidden();
    });
});

describe('update', function () {
    test('a partial update recalculates the total', function () {
        $admin = $this->superAdminUser();
        $expense = Expense::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/expenses/{$expense->id}", ['amount' => '10.00'])
            ->assertOk();

        expect($expense->fresh()->total_amount)->toBe('30.00');
    });

    test('a submitted expense cannot be edited, even by a Super Admin', function () {
        $admin = $this->superAdminUser();
        $expense = Expense::factory()
            ->withStatus(ExpenseStatus::KEY_SUBMITTED)
            ->create();

        $this->actingAs($admin)
            ->patchJson("/expenses/{$expense->id}", ['amount' => '10.00'])
            ->assertForbidden();
    });
});

describe('delete and restore', function () {
    test('deleting soft deletes and restoring brings it back', function () {
        $admin = $this->superAdminUser();
        $expense = Expense::factory()->create();

        $this->actingAs($admin)
            ->deleteJson("/expenses/{$expense->id}")
            ->assertNoContent();

        $this->assertSoftDeleted($expense);

        $this->actingAs($admin)
            ->postJson("/expenses/{$expense->id}/restore")
            ->assertNoContent();

        $this->assertNotSoftDeleted($expense);
    });

    test('an approved expense cannot be deleted', function () {
        $admin = $this->superAdminUser();
        $expense = Expense::factory()
            ->withStatus(ExpenseStatus::KEY_APPROVED)
            ->create();

        $this->actingAs($admin)
            ->deleteJson("/expenses/{$expense->id}")
            ->assertForbidden();
    });
});

describe('permissions', function () {
    test('each role holds the expected expense permissions', function (string $role, array $expected) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $held = $user->getAllPermissions()
            ->pluck('name')
            ->filter(fn (string $name): bool => str_ends_with($name, ' expense'))
            ->values()
            ->all();

        expect($held)->toEqualCanonicalizing($expected);
    })->with([
        'editor' => ['Editor', ['view any expense', 'create expense', 'view expense', 'edit expense']],
        'viewer' => ['Viewer', ['view any expense', 'view expense']],
        'analyst' => ['Analyst', ['view any expense', 'view expense', 'export expense']],
        'user' => ['User', []],
        'guest' => ['Guest', []],
    ]);
});