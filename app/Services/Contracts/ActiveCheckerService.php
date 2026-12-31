<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Models\ContractStatus;

class ActiveCheckerService
{
    /**
     * Statuses in which a contract may be edited.
     *
     * @var array<int, string>
     */
    private const EDITABLE_STATUSES = [
        ContractStatus::KEY_DRAFT,
        ContractStatus::KEY_ACTIVE,
    ];

    /**
     * Statuses in which a contract may be deleted.
     *
     * @var array<int, string>
     */
    private const DELETABLE_STATUSES = [
        ContractStatus::KEY_DRAFT,
    ];

    /**
     * Check if the contract is not soft deleted.
     */
    public function isActive(Contract $contract): bool
    {
        return ! $contract->trashed();
    }

    /**
     * Check if contract is soft-deleted.
     */
    public function isTrashed(Contract $contract): bool
    {
        return $contract->trashed();
    }

    /**
     * Only draft and active contracts can be edited.
     */
    public function isEditable(Contract $contract): bool
    {
        return $this->isActive($contract) && $this->hasStatus($contract, self::EDITABLE_STATUSES);
    }

    /**
     * Only draft contracts can be deleted.
     */
    public function canBeDeleted(Contract $contract): bool
    {
        return $this->isActive($contract) && $this->hasStatus($contract, self::DELETABLE_STATUSES);
    }

    /**
     * Only soft-deleted contracts can be restored or force deleted.
     */
    public function canBeRestoredOrForceDeleted(Contract $contract): bool
    {
        return $contract->trashed();
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function hasStatus(
        Contract $contract,
        array $keys
    ): bool {
        $contract->loadMissing('status');

        return in_array($contract->status?->system_key, $keys, true);
    }
}
