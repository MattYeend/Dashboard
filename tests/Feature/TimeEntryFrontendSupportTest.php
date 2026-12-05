<?php

declare(strict_types=1);

use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesUsers;

uses(LazilyRefreshDatabase::class, CreatesUsers::class);

describe('work item options', function () {
    test('returns the matching work items', function () {
        $admin = $this->superAdminUser();
        $task = Task::factory()->create(['title' => 'Prepare invoice run']);
        Task::factory()->create(['title' => 'Something else']);

        $this->actingAs($admin)
            ->getJson('/time-entries/timeable-options?type=task&search=invoice')
            ->assertOk()
            ->assertExactJson([['id' => $task->id, 'label' => 'Prepare invoice run']]);
    });

    test('rejects a type that is not on the allow list', function () {
        $this->actingAs($this->superAdminUser())
            ->getJson('/time-entries/timeable-options?type=user')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    });

    test('is forbidden without permission', function () {
        $this->actingAs($this->userWithNoPermissions())
            ->getJson('/time-entries/timeable-options?type=task')
            ->assertForbidden();
    });

    test('guest is unauthorised', function () {
        $this->getJson('/time-entries/timeable-options?type=task')
            ->assertUnauthorized();
    });
});

describe('show', function () {
    test('passes the edit and delete abilities to the page', function () {
        $admin = $this->superAdminUser();
        $timeEntry = TimeEntry::factory()
            ->forUser($admin)
            ->forTimeable(Task::factory()->create())
            ->create();

        $this->actingAs($admin)
            ->get("/time-entries/{$timeEntry->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeEntries/Show', false)
                ->has('canEdit')
                ->has('canDelete'));
    });
});

describe('import preview', function () {
    test('returns the token needed to commit', function () {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'time-entries.csv',
            "timeable_type,timeable_id,entry_date,duration_minutes\ntask,999999,2026-11-18,60\n",
        );

        $this->actingAs($this->superAdminUser())
            ->postJson('/time-entries/import/preview', ['file' => $file])
            ->assertOk()
            ->assertJsonStructure(['token', 'columns', 'rows']);
    });
});
