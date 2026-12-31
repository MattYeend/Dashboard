<?php

declare(strict_types=1);

namespace App\Services\Attachments;

use App\Http\Requests\Attachments\StoreAttachmentRequest;
use App\Models\Attachment;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\User;
use App\Services\Contracts\ActiveCheckerService as ContractActiveCheckerService;
use App\Services\Expenses\ActiveCheckerService as ExpenseActiveCheckerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ManagementService
{
    /**
     * Inject the required services into the management service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
        protected readonly DeleterService $destructor,
        protected readonly RestorerService $restorer,
        protected readonly AttachableTypeRegistryService $registry,
        protected readonly ExpenseActiveCheckerService $expenseChecker,
        protected readonly ContractActiveCheckerService $contractChecker,
    ) {}

    /**
     * Store a newly uploaded attachment.
     */
    public function store(StoreAttachmentRequest $request): Attachment
    {
        $validated = $request->validated();

        return $this->creator->create(
            $validated['attachable_type'],
            $validated['attachable_id'],
            $request->file('file'),
            $request->user()->id,
        );
    }

    /**
     * Soft delete an attachment.
     */
    public function destroy(Attachment $attachment, User $actor): void
    {
        DB::transaction(function () use ($attachment, $actor): void {
            $this->assertReceiptRemovable($attachment);
            $this->assertContractFileRemovable($attachment);

            $this->destructor->delete($attachment, $actor->id);
        });
    }

    /**
     * Restore a soft-deleted attachment.
     */
    public function restore(int $id, User $actor): Attachment
    {
        $attachment = Attachment::withTrashed()->findOrFail($id);

        return $this->restorer->restore($attachment, $actor->id);
    }

    /**
     * Force delete an attachment, permanently removing it and its
     * underlying file from the private disk.
     */
    public function forceDelete(int $id, User $actor): void
    {
        $attachment = Attachment::withTrashed()->findOrFail($id);
        $this->destructor->forceDelete($attachment, $actor->id);
    }

    /**
     * Receipts are evidence once an expense is submitted. Enforced here
     * because super admins bypass the policy. The expense row is locked so
     * that it cannot be submitted while its receipt is being removed.
     *
     * @throws AuthorizationException
     */
    private function assertReceiptRemovable(Attachment $attachment): void
    {
        if ($attachment->attachable_type !== Expense::class) {
            return;
        }

        $expense = Expense::query()
            ->whereKey($attachment->attachable_id)
            ->lockForUpdate()
            ->first();

        if ($expense !== null && ! $this->expenseChecker->isEditable($expense)) {
            throw new AuthorizationException('Receipts cannot be removed from this expense.');
        }
    }

    /**
     * Signed copies are evidence once a contract has ended. Enforced here
     * because super admins bypass the policy. The contract row is locked so
     * that its status cannot change while the file is being removed.
     *
     * @throws AuthorizationException
     */
    private function assertContractFileRemovable(Attachment $attachment): void
    {
        if ($attachment->attachable_type !== Contract::class) {
            return;
        }

        $contract = Contract::query()
            ->whereKey($attachment->attachable_id)
            ->lockForUpdate()
            ->first();

        if ($contract !== null && ! $this->contractChecker->isEditable($contract)) {
            throw new AuthorizationException('Files cannot be removed from this contract.');
        }
    }
}
