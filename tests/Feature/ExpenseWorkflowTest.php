<?php

declare(strict_types=1);

use App\Models\Attachment;
use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\Log;
use App\Models\Organisation;
use App\Models\User;
use App\Notifications\ExpenseDecisionNotification;
use Database\Seeders\ExpenseStatusSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

beforeEach(function () {
    Notification::fake();

    app(ExpenseStatusSeeder::class)
        ->seedForOrganisation((int) $this->testOrganisation->id);
});

if (! function_exists('workflowUser')) {
    function workflowUser(object $test, string $role): User
    {
        $user = $test->userWithNoPermissions();
        $user->assignRole($role);

        return $user;
    }

    function claimFor(User $claimant, string $status, string $total = '20.00'): Expense
    {
        $expense = Expense::factory()->withStatus($status)->create();
        $expense->forceFill(['user_id' => $claimant->id, 'total_amount' => $total])->save();

        return $expense;
    }

    function receiptFor(Expense $expense): Attachment
    {
        return Attachment::create([
            'attachable_type' => Expense::class,
            'attachable_id' => $expense->id,
            'original_filename' => 'receipt.pdf',
            'disk_path' => 'receipt.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ]);
    }
}

test('a claimant can submit a small claim without a receipt', function () {
    $claimant = workflowUser($this, 'Editor');
    $expense = claimFor($claimant, ExpenseStatus::KEY_DRAFT);

    $this->actingAs($claimant)
        ->postJson("/expenses/{$expense->id}/submit")
        ->assertOk();

    expect($expense->fresh()->isStatus(ExpenseStatus::KEY_SUBMITTED))->toBeTrue()
        ->and(Log::query()->where('action_id', Log::ACTION_SUBMIT_EXPENSE)->exists())->toBeTrue();
});

test('submitting over the limit needs a receipt', function () {
    $claimant = workflowUser($this, 'Editor');
    $expense = claimFor($claimant, ExpenseStatus::KEY_DRAFT, '120.00');

    $this->actingAs($claimant)
        ->postJson("/expenses/{$expense->id}/submit")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['receipt']);

    receiptFor($expense);

    $this->actingAs($claimant)
        ->postJson("/expenses/{$expense->id}/submit")
        ->assertOk();
});

test('only the claimant can submit', function () {
    $expense = claimFor(workflowUser($this, 'Editor'), ExpenseStatus::KEY_DRAFT);

    $this->actingAs(workflowUser($this, 'Manager'))
        ->postJson("/expenses/{$expense->id}/submit")
        ->assertStatus(422);
});

test('self approval fails, even for a super admin', function (string $role) {
    $claimant = workflowUser($this, $role);
    $expense = claimFor($claimant, ExpenseStatus::KEY_SUBMITTED);

    $this->actingAs($claimant)
        ->postJson("/expenses/{$expense->id}/approve")
        ->assertStatus(422);

    expect($expense->fresh()->isStatus(ExpenseStatus::KEY_SUBMITTED))->toBeTrue();
})->with(['Manager', 'Super Admin']);

test('a role without the approve permission is refused', function () {
    $expense = claimFor(workflowUser($this, 'Editor'), ExpenseStatus::KEY_SUBMITTED);

    $this->actingAs(workflowUser($this, 'Editor'))
        ->postJson("/expenses/{$expense->id}/approve")
        ->assertForbidden();
});

test('approving notifies the claimant and only succeeds once', function () {
    $claimant = workflowUser($this, 'Editor');
    $manager = workflowUser($this, 'Manager');
    $expense = claimFor($claimant, ExpenseStatus::KEY_SUBMITTED);

    $this->actingAs($manager)->postJson("/expenses/{$expense->id}/approve")->assertOk();
    $this->actingAs($manager)->postJson("/expenses/{$expense->id}/approve")->assertStatus(422);
    $this->actingAs($manager)
        ->postJson("/expenses/{$expense->id}/reject", ['reason' => 'Too late'])
        ->assertStatus(422);

    expect($expense->fresh()->approved_by)->toBe($manager->id);
    Notification::assertSentToTimes($claimant, ExpenseDecisionNotification::class, 1);
});

test('rejecting needs a reason and allows resubmission', function () {
    $claimant = workflowUser($this, 'Editor');
    $manager = workflowUser($this, 'Manager');
    $expense = claimFor($claimant, ExpenseStatus::KEY_SUBMITTED);

    $this->actingAs($manager)
        ->postJson("/expenses/{$expense->id}/reject", ['reason' => 'no'])
        ->assertJsonValidationErrors(['reason']);

    $this->actingAs($manager)
        ->postJson("/expenses/{$expense->id}/reject", ['reason' => 'Wrong category'])
        ->assertOk();

    expect($expense->fresh()->rejection_reason)->toBe('Wrong category');

    $this->actingAs($claimant)->postJson("/expenses/{$expense->id}/submit")->assertOk();

    expect($expense->fresh()->rejection_reason)->toBeNull();
});

test('reimbursement only follows approval and needs a different person', function () {
    $claimant = workflowUser($this, 'Editor');
    $approver = workflowUser($this, 'Admin');
    $finance = workflowUser($this, 'Admin');
    $expense = claimFor($claimant, ExpenseStatus::KEY_SUBMITTED);

    $this->actingAs($finance)->postJson("/expenses/{$expense->id}/reimburse")->assertStatus(422);
    $this->actingAs($approver)->postJson("/expenses/{$expense->id}/approve")->assertOk();
    $this->actingAs($approver)->postJson("/expenses/{$expense->id}/reimburse")->assertStatus(422);
    $this->actingAs($finance)->postJson("/expenses/{$expense->id}/reimburse")->assertOk();

    expect($expense->fresh()->isStatus(ExpenseStatus::KEY_REIMBURSED))->toBeTrue();
});

test('a manager cannot reimburse', function () {
    $expense = claimFor(workflowUser($this, 'Editor'), ExpenseStatus::KEY_APPROVED);

    $this->actingAs(workflowUser($this, 'Manager'))
        ->postJson("/expenses/{$expense->id}/reimburse")
        ->assertForbidden();
});

test('a non reimbursable expense cannot be reimbursed', function () {
    $expense = claimFor(workflowUser($this, 'Editor'), ExpenseStatus::KEY_APPROVED);
    $expense->forceFill(['is_reimbursable' => false])->save();

    $this->actingAs(workflowUser($this, 'Admin'))
        ->postJson("/expenses/{$expense->id}/reimburse")
        ->assertStatus(422);
});

test('a claimant cannot edit or remove receipts after submitting', function () {
    $claimant = workflowUser($this, 'Super Admin');
    $expense = claimFor($claimant, ExpenseStatus::KEY_SUBMITTED);
    $receipt = receiptFor($expense);

    $this->actingAs($claimant)
        ->patchJson("/expenses/{$expense->id}", ['description' => 'Changed'])
        ->assertForbidden();

    $this->actingAs($claimant)
        ->deleteJson("/attachments/{$receipt->id}")
        ->assertForbidden();

    $this->assertNotSoftDeleted('attachments', ['id' => $receipt->id]);
});

test('only the claimant can edit a draft', function () {
    $expense = claimFor(workflowUser($this, 'Editor'), ExpenseStatus::KEY_DRAFT);

    $this->actingAs(workflowUser($this, 'Manager'))
        ->patchJson("/expenses/{$expense->id}", ['description' => 'Changed'])
        ->assertForbidden();
});

test('an approver in another organisation gets 404', function () {
    $other = Organisation::factory()->create();
    $foreign = $other->execute(fn () => Expense::factory()->create(['status_id' => null]));

    $this->actingAs(workflowUser($this, 'Manager'))
        ->postJson("/expenses/{$foreign->id}/approve")
        ->assertNotFound();
});

test('a receipt cannot be downloaded without access to the expense', function () {
    $expense = claimFor(workflowUser($this, 'Editor'), ExpenseStatus::KEY_DRAFT);
    $receipt = receiptFor($expense);

    $this->actingAs(workflowUser($this, 'User'))
        ->get("/attachments/{$receipt->id}/download")
        ->assertForbidden();

    expect(config('filesystems.disks.'.Attachment::DISK.'.visibility', 'private'))->toBe('private');
});
