<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Models\Supplier;
use App\Models\User;

class FormatterService
{
    /**
     * Shape a supplier for the frontend. Only allow-listed attributes are
     * returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(Supplier $supplier): array
    {
        $supplier->loadMissing([
            'accountManager',
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        return [
            'id' => $supplier->id,
            'supplier_number' => $supplier->supplier_number,
            'name' => $supplier->name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'website' => $supplier->website,
            'vat_number' => $supplier->vat_number,
            'registration_number' => $supplier->registration_number,
            'account_reference' => $supplier->account_reference,
            'payment_terms_days' => $supplier->payment_terms_days,
            'currency' => $supplier->currency,
            'account_manager_id' => $supplier->account_manager_id,
            'is_active' => $supplier->is_active,
            'notes' => $supplier->notes,
            'meta' => $supplier->meta,
            'created_at' => $supplier->created_at,
            'updated_at' => $supplier->updated_at,
            'deleted_at' => $supplier->deleted_at,
            'restored_at' => $supplier->restored_at,
            'account_manager' => $this->person($supplier->accountManager),
            'creator' => $this->person($supplier->creator),
            'updater' => $this->person($supplier->updater),
            'deleter' => $this->person($supplier->deleter),
            'restorer' => $this->person($supplier->restorer),
        ];
    }

    /**
     * Expose only the id and name of a related user.
     *
     * @return array{id: int, name: string}|null
     */
    private function person(?User $user): ?array
    {
        return $user === null
            ? null
            : ['id' => $user->id, 'name' => $user->name];
    }
}
