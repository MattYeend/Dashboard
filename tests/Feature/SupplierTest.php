<?php

declare(strict_types=1);

use App\Models\Contact;
use App\Models\Organisation;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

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

describe('index', function () {
    test('a permitted user can list suppliers', function () {
        Supplier::factory()->count(3)->create();

        // The Vue pages arrive with the frontend issue, so do not look for them.
        $this->actingAs($this->superAdminUser())
            ->get('/suppliers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index', false)
                ->has('suppliers.data', 3));
    });

    test('a guest is redirected to login', function () {
        $this->get('/suppliers')->assertRedirect('/login');
    });

    test('a user without permission is forbidden', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->get('/suppliers')
            ->assertForbidden();
    });

    test('search never returns another organisation\'s supplier', function () {
        $other = Organisation::factory()->create();
        $other->execute(fn () => Supplier::factory()->create(['name' => 'Foreign Ltd']));

        $this->actingAs($this->superAdminUser())
            ->get('/suppliers?search=Foreign')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index', false)
                ->has('suppliers.data', 0));
    });
});

describe('store', function () {
    test('a permitted user can create a supplier', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload())
            ->assertCreated();

        $supplier = Supplier::query()->sole();

        expect($supplier->supplier_number)->toStartWith('SUP-')
            ->and($supplier->organisation_id)->toBe($this->testOrganisation->id)
            ->and($supplier->created_by)->not->toBeNull();
    });

    test('validation fails for an empty payload', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', [])
            ->assertJsonValidationErrors(['name']);
    });

    test('rejects a currency or website that is not allowed', function () {
        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload([
                'currency' => 'XXX',
                'website' => 'javascript:alert(1)',
            ]))
            ->assertJsonValidationErrors(['currency', 'website']);
    });

    test('rejects an account manager outside the organisation', function () {
        $outsider = User::factory()->create();

        $this->actingAs($this->superAdminUser())
            ->postJson('/suppliers', supplierPayload(['account_manager_id' => $outsider->id]))
            ->assertJsonValidationErrors(['account_manager_id']);
    });

    test('a user without permission cannot create', function () {
        $this->actingAs($this->normalUser())
            ->postJson('/suppliers', supplierPayload())
            ->assertForbidden();
    });
});

describe('update', function () {
    test('a patch leaves the fields it did not send alone', function () {
        $supplier = Supplier::factory()->create(['name' => 'Original Ltd']);

        $this->actingAs($this->superAdminUser())
            ->patchJson("/suppliers/{$supplier->id}", ['is_active' => false])
            ->assertOk();

        $supplier->refresh();

        expect($supplier->name)->toBe('Original Ltd')
            ->and($supplier->is_active)->toBeFalse();
    });
});

describe('delete and restore', function () {
    test('deleting soft deletes and restoring brings it back', function () {
        $supplier = Supplier::factory()->create();
        $admin = $this->superAdminUser();

        $this->actingAs($admin)
            ->deleteJson("/suppliers/{$supplier->id}")
            ->assertNoContent();

        expect(Supplier::withTrashed()->find($supplier->id)->trashed())->toBeTrue();

        $this->actingAs($admin)
            ->postJson("/suppliers/{$supplier->id}/restore")
            ->assertNoContent();

        expect(Supplier::find($supplier->id))->not->toBeNull();
    });
});

describe('import', function () {
    test('previews and commits only the valid rows', function () {
        Storage::fake('local');
        $admin = $this->superAdminUser();

        $file = UploadedFile::fake()->createWithContent(
            'suppliers.csv',
            "name,currency,is_active\nGood Ltd,gbp,0\nBad Ltd,XXX,1\n"
        );

        $token = $this->actingAs($admin)
            ->postJson('/suppliers/import/preview', ['file' => $file])
            ->assertOk()
            ->assertJson(['valid_count' => 1, 'skipped_count' => 1])
            ->json('token');

        $this->actingAs($admin)
            ->postJson('/suppliers/import/commit', ['token' => $token])
            ->assertOk()
            ->assertJson(['imported' => 1]);

        expect(Supplier::query()->sole()->is_active)->toBeFalse();
    });
});

describe('export', function () {
    test('neutralises spreadsheet formulas', function () {
        Supplier::factory()->create(['name' => '=HYPERLINK("x")']);

        $csv = $this->actingAs($this->superAdminUser())
            ->get('/suppliers/export')
            ->assertOk()
            ->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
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
            ->assertOk()
            ->assertJson(['valid_count' => 0, 'skipped_count' => 1]);

        expect(Contact::query()->count())->toBe(0);
    });
});
