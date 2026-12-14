<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

class DataPreparationService
{
    private const DEFAULT_PAYMENT_TERMS_DAYS = 30;

    /**
     * Fields a request may change. System-managed columns are never listed.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'name',
        'email',
        'phone',
        'website',
        'vat_number',
        'registration_number',
        'account_reference',
        'payment_terms_days',
        'currency',
        'account_manager_id',
        'is_active',
        'notes',
        'meta',
    ];

    /**
     * Prepare supplier data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        // Applied only when a key is absent or empty.
        $data['payment_terms_days'] ??= self::DEFAULT_PAYMENT_TERMS_DAYS;
        $data['currency'] ??= config('currencies.default');
        $data['is_active'] ??= true;

        $prepared = [];

        foreach (self::UPDATABLE as $field) {
            $prepared[$field] = $this->normalise($field, $data[$field] ?? null);
        }

        return $prepared;
    }

    /**
     * Prepare supplier data for update. Only the keys supplied are returned,
     * so a PATCH never blanks the fields it did not send.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForUpdate(array $data): array
    {
        $payload = [];

        foreach (self::UPDATABLE as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $this->normalise($field, $data[$field]);
            }
        }

        return $payload;
    }

    /**
     * Normalise a single validated value for storage.
     */
    private function normalise(string $field, mixed $value): mixed
    {
        if ($field === 'is_active') {
            return (bool) $value;
        }

        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'payment_terms_days', 'account_manager_id' => (int) $value,
            'meta' => $value,
            default => trim((string) $value),
        };
    }
}
