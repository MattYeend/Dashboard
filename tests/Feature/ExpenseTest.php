<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\Log;
use App\Models\Organisation;
use App\Models\Supplier;
use Database\Seeders\ExpenseStatusSeeder;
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
    // The Vue pages arrive with the frontend issue, so do not look for them.
    config(['inertia.testing.ensure_pages_exist' => false]);

    // The system statuses, for the organisation the tests run in.
    app(ExpenseStatusSeeder::class)
        ->seedForOrganisation((int) $this->testOrganisation->id);
});

if (! function_exists('expensePayload')) {
    /**
     * A valid create payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function expensePayload(array $overrides = []): array
    {
        return array_merge([
            'description' => 'Train to client site',
            'category' => 'travel',
            'incurred_on' => now()->subDay()->toDateString(),
            'amount' => '42.50',
            'tax_amount' => '8.50',
        ], $overrides);
    }
}

describe('index', function () {
    test('authenticated user with permission can list expenses', function () {
        Expense::factory()->count(3)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/expenses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 3)
                ->has('permissions_meta')
                ->has('sort_fields')
                ->has('trash_filters')
            );
    });

    test('unauthenticated user is redirected to login', function () {
        $this->get('/expenses')->assertRedirect('/login');
    });

    test('user without permission cannot list expenses', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/expenses')
            ->assertStatus(403);
    });

    test('index can be searched by description', function () {
        Expense::factory()->create(['description' => 'Rail fare to London']);
        Expense::factory()->create(['description' => 'Printer toner']);

        $this->actingAs($this->superAdminUser())
            ->get('/expenses?search=toner')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 1)
            );
    });

    test('search treats percent and underscore literally', function () {
        Expense::factory()->create(['description' => 'Plain description']);

        $this->actingAs($this->superAdminUser())
            ->get('/expenses?search=%25')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 0)
            );
    });

    test('search never returns another organisation\'s expense', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Expense::factory()->create(['description' => 'Foreign expense']));

        $this->actingAs($this->superAdminUser())
            ->get('/expenses?search=Foreign')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 0)
            );
    });

    test('index can be filtered by category', function () {
        Expense::factory()->count(2)->create(['category' => 'travel']);
        Expense::factory()->create(['category' => 'software']);

        $this->actingAs($this->superAdminUser())
            ->get('/expenses?category=software')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 1)
            );
    });

    test('the status filter narrows the list', function () {
        Expense::factory()->create();
        Expense::factory()->withStatus(ExpenseStatus::KEY_SUBMITTED)->create();

        $draftId = ExpenseStatus::idForKey(ExpenseStatus::KEY_DRAFT);

        $this->actingAs($this->superAdminUser())
            ->get("/expenses?status_id={$draftId}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 1)
            );
    });

    test('array valued query parameters do not cause a server error', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/expenses?search[]=x&sort_by[]=amount&per_page[]=5&status_id[]=1')
            ->assertStatus(200);
    });

    test('unknown sort column falls back safely', function () {
        Expense::factory()->count(2)->create();

        $this->actingAs($this->superAdminUser())
            ->get('/expenses?sort_by=password;DROP TABLE users&sort_direction=sideways')
            ->assertStatus(200);
    });
});

describe('roles', function () {
    test('each role can or cannot view expenses as the seeder intends', function (string $role, bool $allowed) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $response = $this->actingAs($user)->get('/expenses');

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

    test('only admins, managers and editors can create expenses', function (string $role, int $status) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $this->actingAs($user)
            ->postJson('/expenses', expensePayload())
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
            ->get('/expenses/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Create', false)
                ->has('supplierOptions')
                ->has('purchaseOrderOptions')
                ->has('categories')
                ->has('paymentMethods')
                ->has('currencies')
            );
    });

    test('unauthenticated user cannot view the create form', function () {
        $this->get('/expenses/create')->assertRedirect('/login');
    });

    test('user without permission cannot view the create form', function () {
        $this->actingAs($this->normalUser())
            ->get('/expenses/create')
            ->assertStatus(403);
    });

    test('supplier options never include another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Supplier::factory()->create(['name' => 'Foreign Ltd']));
        Supplier::factory()->create(['name' => 'Local Ltd']);

        $this->actingAs($this->superAdminUser())
            ->get('/expenses/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Create', false)
                ->has('supplierOptions', 1)
            );
    });
});

describe('store', function () {
    test('authenticated user with permission can create a draft expense', function () {
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->postJson('/expenses', expensePayload())
            ->assertStatus(201)
            ->assertJsonFragment(['description' => 'Train to client site']);

        $expense = Expense::query()->sole();

        expect($expense->reference)->toStartWith('EXP-')
            ->and($expense->isStatus(ExpenseStatus::KEY_DRAFT))->toBeTrue()
            ->and($expense->organisation_id)->toBe($this->testOrganisation->id)
            ->and($expense->user_id)->toBe($admin->id)
            ->and($expense->created_by)->toBe($admin->id)
            ->and($expense->total_amount)->toBe('51.00')
            ->and($expense->currency)->toBe('GBP');
    });

    test('store succeeds with only required fields', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses', [
                'description' => 'Minimal expense',
                'category' => 'other',
                'incurred_on' => now()->toDateString(),
                'amount' => '10.00',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('expenses', [
            'description' => 'Minimal expense',
            'supplier_id' => null,
            'purchase_order_id' => null,
            'payment_method' => null,
        ]);
    });

    test('store redirects to the show page for non-JSON requests', function () {
        $this->actingAs($this->superAdminUser())
            ->post('/expenses', expensePayload(['description' => 'Redirect expense']))
            ->assertRedirect();

        expect(Expense::where('description', 'Redirect expense')->exists())->toBeTrue();
    });

    test('user without permission cannot create an expense', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/expenses', expensePayload())
            ->assertStatus(403);
    });

    test('unauthenticated user cannot create an expense', function () {
        $this->postJson('/expenses', expensePayload())
            ->assertStatus(401);
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description', 'category', 'incurred_on', 'amount']);
    });

    test('rejects invalid values', function (string $field, mixed $value) {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses', expensePayload([$field => $value]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([$field]);
    })->with([
        'long description' => ['description', str_repeat('a', 256)],
        'unknown category' => ['category', 'gambling'],
        'invalid date' => ['incurred_on', 'not-a-date'],
        'future date' => ['incurred_on', '2999-01-01'],
        'negative amount' => ['amount', '-1.00'],
        'three decimal places' => ['amount', '1.005'],
        'negative tax' => ['tax_amount', '-1.00'],
        'unknown currency' => ['currency', 'XXX'],
        'unknown payment method' => ['payment_method', 'crypto'],
        'meta not an array' => ['meta', 'not-an-array'],
    ]);

    test('rejects a supplier from another organisation', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses', expensePayload(['supplier_id' => $foreign->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);

        $this->assertDatabaseMissing('expenses', ['supplier_id' => $foreign->id]);
    });

    test('rejects a deleted supplier', function () {
        $deleted = Supplier::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses', expensePayload(['supplier_id' => $deleted->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('status, total, claimant and audit columns cannot be set from a request', function () {
        $admin = $this->superAdminUser();
        $other = $this->createTenantUser();

        $this->actingAs($admin)
            ->postJson('/expenses', expensePayload([
                'status_id' => ExpenseStatus::idForKey(ExpenseStatus::KEY_APPROVED),
                'total_amount' => '1.00',
                'user_id' => $other->id,
                'created_by' => $other->id,
                'approved_by' => $other->id,
                'organisation_id' => 999999,
                'reference' => 'EXP-HIJACKED',
            ]))
            ->assertStatus(201);

        $expense = Expense::query()->sole();

        expect($expense->isStatus(ExpenseStatus::KEY_DRAFT))->toBeTrue()
            ->and($expense->total_amount)->toBe('51.00')
            ->and($expense->user_id)->toBe($admin->id)
            ->and($expense->created_by)->toBe($admin->id)
            ->and($expense->approved_by)->toBeNull()
            ->and($expense->organisation_id)->toBe($this->testOrganisation->id)
            ->and($expense->reference)->not->toBe('EXP-HIJACKED');
    });

    test('logs expense creation with actor id', function () {
        $actor = $this->adminUser();

        $this->actingAs($actor)
            ->postJson('/expenses', expensePayload())
            ->assertStatus(201);

        $log = Log::query()
            ->where('action_id', Log::ACTION_CREATE_EXPENSE)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKey('after');
    });
});

describe('show', function () {
    test('authenticated user with permission can view an expense', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/expenses/{$expense->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Show', false)
                ->has('expense')
                ->has('abilities')
            );
    });

    test('unauthenticated user cannot view an expense', function () {
        $expense = Expense::factory()->create();

        $this->get("/expenses/{$expense->id}")->assertRedirect('/login');
    });

    test('user without permission cannot view an expense', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->userWithNoPermissions())
            ->get("/expenses/{$expense->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent expense', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/expenses/99999')
            ->assertStatus(404);
    });

    test('show returns 404 for another organisation\'s expense', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Expense::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->get("/expenses/{$foreign->id}")
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view the edit form', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/expenses/{$expense->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Edit', false)
                ->has('expense')
                ->has('supplierOptions')
            );
    });

    test('unauthenticated user cannot view the edit form', function () {
        $expense = Expense::factory()->create();

        $this->get("/expenses/{$expense->id}/edit")->assertRedirect('/login');
    });

    test('user without permission cannot view the edit form', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->normalUser())
            ->get("/expenses/{$expense->id}/edit")
            ->assertStatus(403);
    });

    test('a submitted expense has no edit form', function () {
        $expense = Expense::factory()->withStatus(ExpenseStatus::KEY_SUBMITTED)->create();

        $this->actingAs($this->superAdminUser())
            ->get("/expenses/{$expense->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update an expense', function () {
        $expense = Expense::factory()->create(['description' => 'Old description']);

        $this->actingAs($this->superAdminUser())
            ->putJson("/expenses/{$expense->id}", expensePayload(['description' => 'New description']))
            ->assertStatus(200)
            ->assertJsonFragment(['description' => 'New description']);

        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'description' => 'New description']);
    });

    test('patch verb recalculates the total', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", ['amount' => '10.00'])
            ->assertStatus(200);

        expect($expense->fresh()->total_amount)->toBe('30.00');
    });

    test('user without permission cannot update an expense', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->normalUser())
            ->patchJson("/expenses/{$expense->id}", ['description' => 'Blocked'])
            ->assertStatus(403);
    });

    test('update fails validation when description is set to null', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", ['description' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description']);
    });

    test('update rejects a supplier from another organisation', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", ['supplier_id' => $foreign->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    });

    test('nullable fields can be cleared by passing null on update', function () {
        $expense = Expense::factory()->create([
            'supplier_id' => Supplier::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", [
                'supplier_id' => null,
                'payment_method' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'supplier_id' => null,
            'payment_method' => null,
        ]);
    });

    test('omitted fields are not cleared on update', function () {
        $expense = Expense::factory()->create(['description' => 'Original description']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", ['category' => 'software'])
            ->assertStatus(200);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'description' => 'Original description',
            'category' => 'software',
            'payment_method' => 'card',
        ]);
    });

    test('status and total cannot be changed from a request', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", [
                'status_id' => ExpenseStatus::idForKey(ExpenseStatus::KEY_APPROVED),
                'total_amount' => '1.00',
            ])
            ->assertStatus(200);

        $fresh = $expense->fresh();

        expect($fresh->total_amount)->toBe('120.00')
            ->and($fresh->isStatus(ExpenseStatus::KEY_DRAFT))->toBeTrue();
    });

    test('a submitted expense cannot be edited, even by a super admin', function () {
        $expense = Expense::factory()
            ->withStatus(ExpenseStatus::KEY_SUBMITTED)
            ->create(['description' => 'Submitted expense']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/expenses/{$expense->id}", ['description' => 'Changed'])
            ->assertStatus(403);

        expect($expense->fresh()->description)->toBe('Submitted expense');
    });

    test('an admin cannot change an expense claimed by a super admin', function () {
        $expense = Expense::factory()->create();
        $expense->forceFill(['user_id' => $this->superAdminUser()->id])->save();

        $this->actingAs($this->adminUser())
            ->patchJson("/expenses/{$expense->id}", ['description' => 'Taken over'])
            ->assertStatus(403);
    });

    test('update redirects to the show page for non-JSON requests', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->patch("/expenses/{$expense->id}", ['description' => 'Redirected update'])
            ->assertRedirect("/expenses/{$expense->id}");
    });

    test('logs expense updates with actor id', function () {
        $actor = $this->adminUser();
        $expense = Expense::factory()->create();

        $this->actingAs($actor)
            ->patchJson("/expenses/{$expense->id}", ['description' => 'New description'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_EXPENSE)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete an expense', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/expenses/{$expense->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('expenses', ['id' => $expense->id]);
    });

    test('user without permission cannot soft delete an expense', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/expenses/{$expense->id}")
            ->assertStatus(403);
    });

    test('destroy returns 404 for a non-existent expense', function () {
        $this->actingAs($this->superAdminUser())
            ->deleteJson('/expenses/99999')
            ->assertStatus(404);
    });

    test('destroy records the deleting user', function () {
        $superAdmin = $this->superAdminUser();
        $expense = Expense::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/expenses/{$expense->id}")
            ->assertStatus(204);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'deleted_by' => $superAdmin->id,
        ]);
    });

    test('an approved expense cannot be deleted', function () {
        $expense = Expense::factory()->withStatus(ExpenseStatus::KEY_APPROVED)->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/expenses/{$expense->id}")
            ->assertStatus(403);

        $this->assertNotSoftDeleted('expenses', ['id' => $expense->id]);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted expense', function () {
        $expense = Expense::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/expenses/{$expense->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'deleted_at' => null]);
    });

    test('user without permission cannot restore an expense', function () {
        $expense = Expense::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->postJson("/expenses/{$expense->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for an expense that is not soft-deleted', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson("/expenses/{$expense->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete an expense', function () {
        $expense = Expense::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/expenses/{$expense->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    });

    test('user without permission cannot force delete an expense', function () {
        $expense = Expense::factory()->deleted()->create();

        $this->actingAs($this->normalUser())
            ->deleteJson("/expenses/{$expense->id}/force")
            ->assertStatus(403);
    });

    test('force delete returns 404 for an expense that is not soft-deleted', function () {
        $expense = Expense::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->deleteJson("/expenses/{$expense->id}/force")
            ->assertStatus(404);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete expenses', function () {
        $ids = Expense::factory()->count(3)->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('expenses', ['id' => $id]);
        }
    });

    test('bulk delete fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('bulk delete rolls back when one expense cannot be deleted', function () {
        $draft = Expense::factory()->create();
        $approved = Expense::factory()->withStatus(ExpenseStatus::KEY_APPROVED)->create();

        $this->actingAs($this->adminUser())
            ->postJson('/expenses/bulk/delete', ['ids' => [$draft->id, $approved->id]])
            ->assertStatus(403);

        $this->assertNotSoftDeleted('expenses', ['id' => $draft->id]);
    });

    test('bulk delete never touches another organisation\'s expense', function () {
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Expense::factory()->create());

        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/delete', ['ids' => [$foreign->id]])
            ->assertStatus(200)
            ->assertJson(['deleted' => []]);

        expect(Expense::withoutGlobalScopes()->find($foreign->id)->trashed())->toBeFalse();
    });

    test('user without permission cannot bulk delete expenses', function () {
        $ids = Expense::factory()->count(2)->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/expenses/bulk/delete', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore expenses', function () {
        $ids = Expense::factory()->count(3)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('expenses', ['id' => $id, 'deleted_at' => null]);
        }
    });

    test('bulk restore fails validation with an empty ids array', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore expenses', function () {
        $ids = Expense::factory()->count(2)->deleted()->create()->pluck('id')->all();

        $this->actingAs($this->normalUser())
            ->postJson('/expenses/bulk/restore', ['ids' => $ids])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export expenses as csv', function () {
        Expense::factory()->count(2)->create();

        $response = $this->actingAs($this->superAdminUser())
            ->get('/expenses/export')
            ->assertStatus(200);

        expect($response->headers->get('content-type'))->toContain('text/csv');
    });

    test('export contains the expense description and reference', function () {
        $expense = Expense::factory()->create(['description' => 'Exported expense']);

        $content = $this->actingAs($this->superAdminUser())
            ->get('/expenses/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->toContain('Exported expense')
            ->and($content)->toContain($expense->reference);
    });

    test('export never includes another organisation\'s expenses', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Expense::factory()->create(['description' => 'Foreign expense']));

        $content = $this->actingAs($this->superAdminUser())
            ->get('/expenses/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($content)->not->toContain('Foreign expense');
    });

    test('export neutralises spreadsheet formula injection', function () {
        Expense::factory()->create(['description' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->superAdminUser())
            ->get('/expenses/export')
            ->assertStatus(200)
            ->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
    });

    test('export writes a single audit log entry', function () {
        $actor = $this->adminUser();
        Expense::factory()->count(5)->create();

        $this->actingAs($actor)
            ->get('/expenses/export')
            ->streamedContent();

        $count = Log::query()
            ->where('action_id', Log::ACTION_EXPORT_EXPENSE)
            ->where('logged_in_user_id', $actor->id)
            ->count();

        expect($count)->toBe(1);
    });

    test('unauthenticated user cannot export expenses', function () {
        $this->get('/expenses/export')->assertRedirect('/login');
    });

    test('user without permission cannot export expenses', function () {
        $this->actingAs($this->normalUser())
            ->get('/expenses/export')
            ->assertStatus(403);
    });
});

describe('import', function () {
    test('user without permission cannot preview an import', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/expenses/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('expenses.csv', "description,category\nTest,travel\n"),
            ])
            ->assertStatus(403);
    });

    test('preview fails validation when file is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/import/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('preview fails validation when file is not a csv', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/import/preview', [
                'file' => UploadedFile::fake()->create('expenses.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('previews and commits only the valid rows', function () {
        Storage::fake('local');

        $admin = $this->superAdminUser();
        $other = Organisation::factory()->create();
        $foreign = $other->execute(fn () => Supplier::factory()->create());
        $date = now()->subDay()->toDateString();

        $file = UploadedFile::fake()->createWithContent(
            'expenses.csv',
            "description,category,incurred_on,amount,supplier_id,currency\n"
            ."Imported expense,travel,{$date},10.00,,gbp\n"
            ."Foreign supplier,travel,{$date},10.00,{$foreign->id},GBP\n"
            ."Bad category,gambling,{$date},10.00,,GBP\n"
        );

        $token = $this->actingAs($admin)
            ->postJson('/expenses/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->assertJson(['valid_count' => 1, 'skipped_count' => 2])
            ->json('token');

        $this->assertDatabaseMissing('expenses', ['description' => 'Imported expense']);

        $this->actingAs($admin)
            ->postJson('/expenses/import/commit', ['token' => $token])
            ->assertStatus(200)
            ->assertJson(['imported' => 1]);

        $expense = Expense::query()->sole();

        expect($expense->description)->toBe('Imported expense')
            ->and($expense->currency)->toBe('GBP')
            ->and($expense->user_id)->toBe($admin->id)
            ->and($expense->isStatus(ExpenseStatus::KEY_DRAFT))->toBeTrue();

        expect(
            Log::query()->where('action_id', Log::ACTION_IMPORT_EXPENSE)->exists()
        )->toBeTrue();
    });

    test('a token cannot be committed by a different user', function () {
        Storage::fake('local');
        $date = now()->subDay()->toDateString();

        $token = $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/import/preview', [
                'file' => UploadedFile::fake()->createWithContent(
                    'expenses.csv',
                    "description,category,incurred_on,amount\nOwned expense,travel,{$date},10.00\n"
                ),
            ])
            ->json('token');

        $this->actingAs($this->adminUser())
            ->postJson('/expenses/import/commit', ['token' => $token])
            ->assertStatus(422);

        $this->assertDatabaseMissing('expenses', ['description' => 'Owned expense']);
    });

    test('commit fails validation when token is not a uuid', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/import/commit', ['token' => 'not-a-uuid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('commit fails validation when token is missing', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/expenses/import/commit', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    });

    test('user without permission cannot commit an import', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/expenses/import/commit', ['token' => Str::uuid()->toString()])
            ->assertStatus(403);
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted expenses', function () {
        Expense::factory()->count(2)->create();
        $trashed = Expense::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/expenses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 2)
            );

        $this->assertSoftDeleted('expenses', ['id' => $trashed->id]);
    });

    test('index can include trashed expenses when requested', function () {
        Expense::factory()->count(2)->create();
        Expense::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get('/expenses?trashed=with')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Expenses/Index', false)
                ->has('expenses.data', 3)
            );
    });

    test('show returns 404 for a soft-deleted expense', function () {
        $expense = Expense::factory()->deleted()->create();

        $this->actingAs($this->superAdminUser())
            ->get("/expenses/{$expense->id}")
            ->assertStatus(404);
    });
});
