<?php

declare(strict_types=1);

namespace App\Support;

use App\Rules\TenantRules;
use Illuminate\Validation\Rule;

/**
 * One rule set shared by the store request, the update request and the CSV
 * importer, so the three entry points can never drift apart.
 */
class SupplierRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function fields(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:32'],
            'registration_number' => ['nullable', 'string', 'max:32'],
            'account_reference' => ['nullable', 'string', 'max:64'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'currency' => ['nullable', 'string', Rule::in(config('currencies.allowed'))],
            'account_manager_id' => ['nullable', 'integer', TenantRules::activeMember()],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'meta' => ['nullable', 'array', 'max:50'],
        ];
    }
}