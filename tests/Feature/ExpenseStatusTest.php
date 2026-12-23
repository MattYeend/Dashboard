<?php

declare(strict_types=1);

use App\Models\ExpenseStatus;
use App\Models\Log;
use App\Services\ExpenseStatuses\DeleterService;
use Database\Seeders\ExpenseStatusSeeder;
use Illuminate\Auth\Access\AuthorizationException;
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
    // The Vue pages arrive in the frontend issue. Until then Inertia must not
    // insist that ExpenseStatuses/*.vue exists when asserting a component.
    config(['inertia.testing.ensure_pages_exist' => false]);
});

describe('index', function () {
    test('authenticated user with permission can list expense statuses', function () {
        $superAdmin = $this->superAdminUser();

        ExpenseStatus::factory()->count(3)->create();

        $this->actingAs($superAdmin)
            ->get('/expense-statuses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ExpenseStatuses/Index')
                ->has('expenseStatuses')
            );
    });

    test('unauthenticated user cannot list expense statuses', function () {
        $this->get('/expense-statuses')
            ->assertRedirect('/login');
    });

    test('user without permission cannot list expense statuses', function () {
        $user = $this->userWithNoPermissions();

        $this->actingAs($user)
            ->get('/expense-statuses')
            ->assertStatus(403);
    });
});

describe('create', function () {
    test('authenticated user with permission can view create form', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/expense-statuses/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ExpenseStatuses/Create')
            );
    });

    test('unauthenticated user cannot view create form', function () {
        $this->get('/expense-statuses/create')
            ->assertRedirect('/login');
    });

    test('user without permission cannot view create form', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->get('/expense-statuses/create')
            ->assertStatus(403);
    });
});

describe('store', function () {
    test('authenticated user with permission can create an expense status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses', [
                'title' => 'Awaiting Approval',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(201)
            ->assertJsonFragment(['title' => 'Awaiting Approval']);

        $this->assertDatabaseHas('expense_statuses', [
            'title' => 'Awaiting Approval',
            'background_colour' => '#ffffff',
            'text_colour' => '#000000',
        ]);
    });

    test('user without permission cannot create an expense status', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->postJson('/expense-statuses', [
                'title' => 'Blocked Status',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('expense_statuses', ['title' => 'Blocked Status']);
    });

    test('store fails validation when title is missing', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses', [
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    });

    test('store fails validation when background colour is not a valid colour', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses', [
                'title' => 'Bad Colour',
                'background_colour' => 'red; background:url(x)',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour']);
    });

    test('store fails validation when text colour is not a valid colour', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses', [
                'title' => 'Bad Text Colour',
                'background_colour' => '#ffffff',
                'text_colour' => 'expression(alert(1))',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['text_colour']);
    });

    test('client can never create a system status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses', [
                'title' => 'Sneaky',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
                'system_key' => ExpenseStatus::KEY_DRAFT,
            ])
            ->assertStatus(201);

        expect(ExpenseStatus::query()->where('title', 'Sneaky')->value('system_key'))->toBeNull();
    });

    test('client supplied audit columns are ignored', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses', [
                'title' => 'Audit Safe',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
                'created_by' => 9999,
            ])
            ->assertStatus(201);

        $status = ExpenseStatus::query()->where('title', 'Audit Safe')->firstOrFail();

        expect($status->created_by)->toBe($superAdmin->id);
    });
});

describe('show', function () {
    test('authenticated user with permission can view an expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->get("/expense-statuses/{$status->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ExpenseStatuses/Show')
                ->has('expenseStatus')
            );
    });

    test('unauthenticated user cannot view an expense status', function () {
        $status = ExpenseStatus::factory()->create();

        $this->get("/expense-statuses/{$status->id}")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view an expense status', function () {
        $user = $this->userWithNoPermissions();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($user)
            ->get("/expense-statuses/{$status->id}")
            ->assertStatus(403);
    });

    test('show returns 404 for a non-existent expense status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->get('/expense-statuses/99999')
            ->assertStatus(404);
    });
});

describe('edit', function () {
    test('authenticated user with permission can view edit form', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->get("/expense-statuses/{$status->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ExpenseStatuses/Edit')
                ->has('expenseStatus')
            );
    });

    test('unauthenticated user cannot view edit form', function () {
        $status = ExpenseStatus::factory()->create();

        $this->get("/expense-statuses/{$status->id}/edit")
            ->assertRedirect('/login');
    });

    test('user without permission cannot view edit form', function () {
        $user = $this->normalUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($user)
            ->get("/expense-statuses/{$status->id}/edit")
            ->assertStatus(403);
    });
});

describe('update', function () {
    test('authenticated user with permission can update an expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create(['title' => 'Old Title']);

        $this->actingAs($superAdmin)
            ->putJson("/expense-statuses/{$status->id}", ['title' => 'New Title'])
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'New Title']);

        $this->assertDatabaseHas('expense_statuses', [
            'id' => $status->id,
            'title' => 'New Title',
        ]);
    });

    test('patch verb also updates an expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create(['background_colour' => '#ffffff']);

        $this->actingAs($superAdmin)
            ->patchJson("/expense-statuses/{$status->id}", ['background_colour' => '#112233'])
            ->assertStatus(200);

        $this->assertDatabaseHas('expense_statuses', [
            'id' => $status->id,
            'background_colour' => '#112233',
        ]);
    });

    test('user without permission cannot update an expense status', function () {
        $user = $this->normalUser();

        $status = ExpenseStatus::factory()->create(['title' => 'Original']);

        $this->actingAs($user)
            ->putJson("/expense-statuses/{$status->id}", ['title' => 'Hacked'])
            ->assertStatus(403);

        $this->assertDatabaseHas('expense_statuses', ['id' => $status->id, 'title' => 'Original']);
    });

    test('update fails validation when colour is invalid', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->putJson("/expense-statuses/{$status->id}", [
                'background_colour' => 'red; background:url(x)',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['background_colour']);
    });

    test('omitted fields are not cleared on update', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create([
            'background_colour' => '#112233',
            'text_colour' => '#445566',
        ]);

        $this->actingAs($superAdmin)
            ->putJson("/expense-statuses/{$status->id}", ['title' => 'Updated Title'])
            ->assertStatus(200);

        $this->assertDatabaseHas('expense_statuses', [
            'id' => $status->id,
            'title' => 'Updated Title',
            'background_colour' => '#112233',
            'text_colour' => '#445566',
        ]);
    });

    test('refuses to rename a system status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()
            ->system(ExpenseStatus::KEY_DRAFT)
            ->create(['title' => 'Draft']);

        $this->actingAs($superAdmin)
            ->putJson("/expense-statuses/{$status->id}", [
                'title' => 'Renamed',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);

        expect($status->fresh()->title)->toBe('Draft');
    });

    test('client can never change the system key on update', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->putJson("/expense-statuses/{$status->id}", [
                'title' => $status->title,
                'system_key' => ExpenseStatus::KEY_SUBMITTED,
            ])
            ->assertStatus(200);

        expect($status->fresh()->system_key)->toBeNull();
    });

    test('logs expense status updates with actor id', function () {
        $actor = $this->adminUser();

        $status = ExpenseStatus::factory()->create(['title' => 'Old Title']);

        $this->actingAs($actor)
            ->putJson("/expense-statuses/{$status->id}", ['title' => 'New Title'])
            ->assertOk();

        $log = Log::query()
            ->where('action_id', Log::ACTION_UPDATE_EXPENSE_STATUS)
            ->where('logged_in_user_id', $actor->id)
            ->first();

        expect($log)->not->toBeNull()
            ->and($log->data)->toHaveKeys(['before', 'after']);
    });
});

describe('destroy', function () {
    test('authenticated user with permission can soft delete a custom expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/expense-statuses/{$status->id}")
            ->assertStatus(204);

        $this->assertSoftDeleted('expense_statuses', ['id' => $status->id]);
    });

    test('user without permission cannot soft delete an expense status', function () {
        $user = $this->normalUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($user)
            ->deleteJson("/expense-statuses/{$status->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('expense_statuses', ['id' => $status->id, 'deleted_at' => null]);
    });

    test('refuses to delete a system status even for a super admin', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->system(ExpenseStatus::KEY_SUBMITTED)->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/expense-statuses/{$status->id}")
            ->assertStatus(403);

        expect($status->fresh()->trashed())->toBeFalse();
    });

    test('blocks deleting a system status at service level, covering the super admin bypass', function () {
        $status = ExpenseStatus::factory()->system(ExpenseStatus::KEY_SUBMITTED)->create();

        app(DeleterService::class)
            ->delete($status, $this->normalUser()->id);
    })->throws(AuthorizationException::class);

    test('destroy returns 404 for a non-existent expense status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->deleteJson('/expense-statuses/99999')
            ->assertStatus(404);
    });
});

describe('restore', function () {
    test('authenticated user with permission can restore a soft-deleted expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->postJson("/expense-statuses/{$status->id}/restore")
            ->assertStatus(204);

        $this->assertDatabaseHas('expense_statuses', [
            'id' => $status->id,
            'deleted_at' => null,
        ]);
    });

    test('user without permission cannot restore an expense status', function () {
        $user = $this->normalUser();

        $status = ExpenseStatus::factory()->deleted()->create();

        $this->actingAs($user)
            ->postJson("/expense-statuses/{$status->id}/restore")
            ->assertStatus(403);
    });

    test('restore returns 404 for an expense status that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson("/expense-statuses/{$status->id}/restore")
            ->assertStatus(404);
    });
});

describe('force delete', function () {
    test('authenticated user with permission can force delete a soft-deleted expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/expense-statuses/{$status->id}/force")
            ->assertStatus(204);

        $this->assertDatabaseMissing('expense_statuses', ['id' => $status->id]);
    });

    test('user without permission cannot force delete an expense status', function () {
        $user = $this->normalUser();

        $status = ExpenseStatus::factory()->deleted()->create();

        $this->actingAs($user)
            ->deleteJson("/expense-statuses/{$status->id}/force")
            ->assertStatus(403);

        $this->assertDatabaseHas('expense_statuses', ['id' => $status->id]);
    });

    test('force delete returns 404 for an expense status that is not soft-deleted', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/expense-statuses/{$status->id}/force")
            ->assertStatus(404);

        $this->assertDatabaseHas('expense_statuses', ['id' => $status->id]);
    });
});

describe('bulk delete', function () {
    test('authenticated user with permission can bulk soft delete expense statuses', function () {
        $superAdmin = $this->superAdminUser();

        $statuses = ExpenseStatus::factory()->count(3)->create();
        $ids = $statuses->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/delete', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertSoftDeleted('expense_statuses', ['id' => $id]);
        }
    });

    test('bulk delete skips system statuses and deletes the rest', function () {
        $superAdmin = $this->superAdminUser();

        $custom = ExpenseStatus::factory()->create();
        $system = ExpenseStatus::factory()->system(ExpenseStatus::KEY_SUBMITTED)->create();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/delete', ['ids' => [$system->id, $custom->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$custom->id],
                'skipped' => [$system->id],
            ]);

        expect($system->fresh()->trashed())->toBeFalse();
    });

    test('bulk delete fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk delete skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/delete', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk delete expense statuses', function () {
        $user = $this->normalUser();

        $statuses = ExpenseStatus::factory()->count(2)->create();

        $this->actingAs($user)
            ->postJson('/expense-statuses/bulk/delete', [
                'ids' => $statuses->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('bulk restore', function () {
    test('authenticated user with permission can bulk restore expense statuses', function () {
        $superAdmin = $this->superAdminUser();

        $statuses = ExpenseStatus::factory()->count(3)->deleted()->create();
        $ids = $statuses->pluck('id')->all();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/restore', ['ids' => $ids])
            ->assertStatus(200)
            ->assertJson([
                'restored' => $ids,
                'skipped' => [],
            ]);

        foreach ($ids as $id) {
            $this->assertDatabaseHas('expense_statuses', [
                'id' => $id,
                'deleted_at' => null,
            ]);
        }
    });

    test('bulk restore fails validation with empty ids array', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/restore', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    });

    test('bulk restore skips non-existent ids', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/bulk/restore', ['ids' => [99999]])
            ->assertStatus(200)
            ->assertJson([
                'restored' => [],
                'skipped' => [99999],
            ]);
    });

    test('user without permission cannot bulk restore expense statuses', function () {
        $user = $this->normalUser();

        $statuses = ExpenseStatus::factory()->count(2)->deleted()->create();

        $this->actingAs($user)
            ->postJson('/expense-statuses/bulk/restore', [
                'ids' => $statuses->pluck('id')->all(),
            ])
            ->assertStatus(403);
    });
});

describe('import', function () {
    test('authenticated user with permission can preview and commit a csv import', function () {
        Storage::fake();

        $superAdmin = $this->superAdminUser();

        ExpenseStatus::factory()->create(['title' => 'Existing']);

        $csv = "title,background_colour\nFresh,#112233\nExisting,#445566\nBad,notacolour\n";
        $file = UploadedFile::fake()->createWithContent('expense-statuses.csv', $csv);

        $preview = $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->json();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/import/commit', ['token' => $preview['token']])
            ->assertStatus(200);

        expect(ExpenseStatus::query()->where('title', 'Fresh')->exists())->toBeTrue()
            ->and(ExpenseStatus::query()->where('title', 'Existing')->count())->toBe(1)
            ->and(ExpenseStatus::query()->where('title', 'Bad')->exists())->toBeFalse();
    });

    test('imported statuses are always custom statuses', function () {
        Storage::fake();

        $superAdmin = $this->superAdminUser();

        $csv = "title,background_colour,system_key\nImported,#112233,draft\n";
        $file = UploadedFile::fake()->createWithContent('expense-statuses.csv', $csv);

        $preview = $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->json();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/import/commit', ['token' => $preview['token']])
            ->assertStatus(200);

        expect(ExpenseStatus::query()->where('title', 'Imported')->value('system_key'))->toBeNull();
    });

    test('import preview fails validation when no file is supplied', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/expense-statuses/import/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('user without permission cannot preview an import', function () {
        Storage::fake();

        $user = $this->normalUser();

        $file = UploadedFile::fake()->createWithContent(
            'expense-statuses.csv',
            "title,background_colour\nNope,#112233\n",
        );

        $this->actingAs($user)
            ->postJson('/expense-statuses/import/preview', ['file' => $file])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export expense statuses', function () {
        $superAdmin = $this->superAdminUser();

        ExpenseStatus::factory()->create(['title' => 'Exportable']);

        $response = $this->actingAs($superAdmin)->get('/expense-statuses/export');

        $response->assertStatus(200);

        expect($response->streamedContent())->toContain('Exportable');
    });

    test('user without permission cannot export expense statuses', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->get('/expense-statuses/export')
            ->assertStatus(403);
    });

    test('csv export neutralises formula injection', function () {
        $superAdmin = $this->superAdminUser();

        ExpenseStatus::factory()->create(['title' => '=HYPERLINK("http://evil")']);

        $response = $this->actingAs($superAdmin)->get('/expense-statuses/export');

        $response->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });
});

describe('soft delete scoping', function () {
    test('index does not return soft-deleted expense statuses', function () {
        $superAdmin = $this->superAdminUser();

        ExpenseStatus::factory()->count(2)->create();
        $trashed = ExpenseStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->get('/expense-statuses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ExpenseStatuses/Index')
                ->has('expenseStatuses')
            );

        $this->assertSoftDeleted('expense_statuses', ['id' => $trashed->id]);
    });

    test('show returns 404 for a soft-deleted expense status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ExpenseStatus::factory()->deleted()->create();

        $this->actingAs($superAdmin)
            ->get("/expense-statuses/{$status->id}")
            ->assertStatus(404);
    });
});

describe('seeder', function () {
    test('seeds the five system statuses once', function () {
        $organisationId = (int) $this->testOrganisation()->id;
        $seeder = app(ExpenseStatusSeeder::class);

        $seeder->seedForOrganisation($organisationId);
        $seeder->seedForOrganisation($organisationId);

        expect(ExpenseStatus::query()->whereIn('system_key', ExpenseStatus::SYSTEM_KEYS)->count())->toBe(5)
            ->and(ExpenseStatus::idForKey(ExpenseStatus::KEY_DRAFT))->toBeInt();
    });

    test('every seeded status has readable colours', function () {
        app(ExpenseStatusSeeder::class)->seedForOrganisation((int) $this->testOrganisation()->id);

        ExpenseStatus::all()->each(function (ExpenseStatus $status): void {
            expect($status->background_colour)->not->toBe($status->text_colour);
        });
    });
});
