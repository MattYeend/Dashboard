<?php

declare(strict_types=1);

use App\Models\ContractStatus;
use App\Services\ContractStatuses\DeleterService;
use App\Services\ContractStatuses\ManagementService;
use Database\Seeders\ContractStatusSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

describe('system statuses', function () {
    test('client can never create a system status', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'title' => 'Sneaky',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
                'system_key' => ContractStatus::KEY_DRAFT,
            ])
            ->assertStatus(201);

        expect(ContractStatus::query()->where('title', 'Sneaky')->value('system_key'))->toBeNull();
    });

    test('client can never change the system key on update', function () {
        $superAdmin = $this->superAdminUser();

        $status = ContractStatus::factory()->create();

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$status->id}", [
                'title' => $status->title,
                'system_key' => ContractStatus::KEY_ACTIVE,
            ])
            ->assertStatus(200);

        expect($status->fresh()->system_key)->toBeNull();
    });

    test('refuses to rename a system status', function () {
        $superAdmin = $this->superAdminUser();

        $status = ContractStatus::factory()
            ->system(ContractStatus::KEY_DRAFT)
            ->create(['title' => 'Draft']);

        $this->actingAs($superAdmin)
            ->putJson("/contract-statuses/{$status->id}", [
                'title' => 'Renamed',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title']);

        expect($status->fresh()->title)->toBe('Draft');
    });

    test('refuses to delete a system status even for a super admin', function () {
        $superAdmin = $this->superAdminUser();

        $status = ContractStatus::factory()->system(ContractStatus::KEY_ACTIVE)->create();

        $this->actingAs($superAdmin)
            ->deleteJson("/contract-statuses/{$status->id}")
            ->assertStatus(403);

        expect($status->fresh()->trashed())->toBeFalse();
    });

    test('blocks deleting a system status at service level, covering the super admin bypass', function () {
        $status = ContractStatus::factory()->system(ContractStatus::KEY_ACTIVE)->create();

        app(DeleterService::class)
            ->delete($status, $this->normalUser()->id);
    })->throws(AuthorizationException::class);

    test('bulk delete skips system statuses and deletes the rest', function () {
        $superAdmin = $this->superAdminUser();

        $custom = ContractStatus::factory()->create();
        $system = ContractStatus::factory()->system(ContractStatus::KEY_ACTIVE)->create();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/bulk/delete', ['ids' => [$system->id, $custom->id]])
            ->assertStatus(200)
            ->assertJson([
                'deleted' => [$custom->id],
                'skipped' => [$system->id],
            ]);

        expect($system->fresh()->trashed())->toBeFalse();
    });
});

describe('audit columns', function () {
    test('client supplied audit columns are ignored', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses', [
                'title' => 'Audit Safe',
                'background_colour' => '#ffffff',
                'text_colour' => '#000000',
                'created_by' => 9999,
            ])
            ->assertStatus(201);

        $status = ContractStatus::query()->where('title', 'Audit Safe')->firstOrFail();

        expect($status->created_by)->toBe($superAdmin->id);
    });
});

describe('import', function () {
    test('authenticated user with permission can preview and commit a csv import', function () {
        Storage::fake();

        $superAdmin = $this->superAdminUser();

        ContractStatus::factory()->create(['title' => 'Existing']);

        $csv = "title,background_colour\nFresh,#112233\nExisting,#445566\nBad,notacolour\n";
        $file = UploadedFile::fake()->createWithContent('contract-statuses.csv', $csv);

        $preview = $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->json();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/import/commit', ['token' => $preview['token']])
            ->assertStatus(200);

        expect(ContractStatus::query()->where('title', 'Fresh')->exists())->toBeTrue()
            ->and(ContractStatus::query()->where('title', 'Existing')->count())->toBe(1)
            ->and(ContractStatus::query()->where('title', 'Bad')->exists())->toBeFalse();
    });

    test('imported statuses are always custom statuses', function () {
        Storage::fake();

        $superAdmin = $this->superAdminUser();

        $csv = "title,background_colour,system_key\nImported,#112233,draft\n";
        $file = UploadedFile::fake()->createWithContent('contract-statuses.csv', $csv);

        $preview = $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/import/preview', ['file' => $file])
            ->assertStatus(200)
            ->json();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/import/commit', ['token' => $preview['token']])
            ->assertStatus(200);

        expect(ContractStatus::query()->where('title', 'Imported')->value('system_key'))->toBeNull();
    });

    test('import preview fails validation when no file is supplied', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->postJson('/contract-statuses/import/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    });

    test('user without permission cannot preview an import', function () {
        Storage::fake();

        $user = $this->normalUser();

        $file = UploadedFile::fake()->createWithContent(
            'contract-statuses.csv',
            "title,background_colour\nNope,#112233\n",
        );

        $this->actingAs($user)
            ->postJson('/contract-statuses/import/preview', ['file' => $file])
            ->assertStatus(403);
    });
});

describe('export', function () {
    test('authenticated user with permission can export contract statuses', function () {
        $superAdmin = $this->superAdminUser();

        ContractStatus::factory()->create(['title' => 'Exportable']);

        $response = $this->actingAs($superAdmin)->get('/contract-statuses/export');

        $response->assertStatus(200);

        expect($response->streamedContent())->toContain('Exportable');
    });

    test('user without permission cannot export contract statuses', function () {
        $user = $this->normalUser();

        $this->actingAs($user)
            ->get('/contract-statuses/export')
            ->assertStatus(403);
    });

    test('csv export neutralises formula injection', function () {
        $superAdmin = $this->superAdminUser();

        ContractStatus::factory()->create(['title' => '=HYPERLINK("http://evil")']);

        $response = $this->actingAs($superAdmin)->get('/contract-statuses/export');

        $response->assertStatus(200);

        expect($response->streamedContent())->toContain("'=HYPERLINK");
    });
});

describe('contract status specifics', function () {
    test('array valued query parameters do not cause a server error', function () {
        $this->actingAs($this->superAdminUser())
            ->get('/contract-statuses?search[]=x&sort_by[]=title&trashed[]=with&per_page[]=5')
            ->assertStatus(200);
    });

    test('each role can or cannot list contract statuses as the seeder intends', function (string $role, int $status) {
        $user = $this->createTenantUser();
        $user->assignRole($role);

        $this->actingAs($user)->get('/contract-statuses')->assertStatus($status);
    })->with([
        'Admin' => ['Admin', 200],
        'Manager' => ['Manager', 200],
        'Editor' => ['Editor', 200],
        'Viewer' => ['Viewer', 200],
        'Moderator' => ['Moderator', 200],
        'Support' => ['Support', 200],
        'Analyst' => ['Analyst', 200],
        'User' => ['User', 200],
        'Guest' => ['Guest', 200],
    ]);

    test('each role holds the same contract status permissions as expense status', function (string $role) {
        $names = Role::findByName($role)->permissions->pluck('name');

        $actions = fn (string $module) => $names
            ->filter(fn (string $name) => str_ends_with($name, " {$module} statuses"))
            ->map(fn (string $name) => str_replace(" {$module} statuses", '', $name))
            ->sort()
            ->values()
            ->all();

        expect($actions('contract'))->not->toBeEmpty()->toBe($actions('expense'));
    })->with([
        'Super Admin', 'Admin', 'Manager', 'Editor', 'Viewer',
        'User', 'Moderator', 'Support', 'Analyst', 'Guest',
    ]);

    test('bulk delete rolls back when one status cannot be deleted', function () {
        $first = ContractStatus::factory()->create();
        $second = ContractStatus::factory()->create();

        $actor = $this->adminUser();

        $calls = 0;

        expect(fn () => app(ManagementService::class)->bulkDelete(
            [$first->id, $second->id],
            $actor,
            function () use (&$calls): void {
                if (++$calls === 2) {
                    throw new AuthorizationException('Denied.');
                }
            },
        ))->toThrow(AuthorizationException::class);

        expect($first->fresh()->trashed())->toBeFalse();
    });
});

describe('seeder', function () {
    test('seeds the four system statuses once', function () {
        $organisationId = (int) $this->testOrganisation()->id;
        $seeder = app(ContractStatusSeeder::class);

        $seeder->seedForOrganisation($organisationId);
        $seeder->seedForOrganisation($organisationId);

        expect(ContractStatus::query()->whereIn('system_key', ContractStatus::SYSTEM_KEYS)->count())->toBe(4)
            ->and(ContractStatus::idForKey(ContractStatus::KEY_DRAFT))->toBeInt();
    });

    test('every seeded status has readable colours', function () {
        app(ContractStatusSeeder::class)->seedForOrganisation((int) $this->testOrganisation()->id);

        ContractStatus::all()->each(function (ContractStatus $status): void {
            expect($status->background_colour)->not->toBe($status->text_colour);
        });
    });
});
