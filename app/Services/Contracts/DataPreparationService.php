<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\ContractStatus;
use Illuminate\Support\Carbon;

class DataPreparationService
{
    /**
     * Attributes a request may change. Status, the contract number,
     * termination fields and audit columns are never accepted.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'contractable_type',
        'contractable_id',
        'title',
        'description',
        'owner_id',
        'start_date',
        'end_date',
        'renewal_date',
        'notice_period_days',
        'auto_renews',
        'renewal_term_months',
        'value',
        'currency',
        'billing_frequency',
        'signed_at',
        'meta',
    ];

    /**
     * Inject the required services into the data preparation service.
     */
    public function __construct(
        protected readonly ContractableTypeRegistryService $registry,
    ) {}

    /**
     * Prepare data for a new contract. It always starts as a draft.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        $data += ['notice_period_days' => config('contracts.default_notice_period_days')];

        $payload = [];

        foreach (self::UPDATABLE as $field) {
            $payload[$field] = $this->normalise($field, $data[$field] ?? null);
        }

        $payload['status_id'] = ContractStatus::idForKey(ContractStatus::KEY_DRAFT);

        return $payload;
    }

    /**
     * Prepare data for an update. Only the allow-listed keys that were sent
     * are changed, and the status is left alone.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForUpdate(array $data): array
    {
        $payload = [];

        foreach (array_intersect(self::UPDATABLE, array_keys($data)) as $field) {
            $payload[$field] = $this->normalise($field, $data[$field]);
        }

        return $payload;
    }

    private function normalise(
        string $field,
        mixed $value
    ): mixed {
        if ($field === 'auto_renews') {
            return (bool) $value;
        }

        if ($field === 'currency') {
            return strtoupper((string) ($value ?: config('currencies.default')));
        }

        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'contractable_type' => $this->morphClass((string) $value),
            'contractable_id', 'owner_id', 'notice_period_days', 'renewal_term_months' => (int) $value,
            'title' => trim((string) $value),
            'start_date', 'end_date', 'renewal_date', 'signed_at' => Carbon::parse((string) $value)->startOfDay(),
            'value' => number_format((float) $value, 2, '.', ''),
            default => $value,
        };
    }

    /**
     * Turn the short party key into the stored class name. An unknown key is
     * refused even if validation was bypassed.
     */
    private function morphClass(string $key): string
    {
        $modelClass = $this->registry->modelClassForKey($key)
            ?? throw new \InvalidArgumentException('Unknown contract party type.');

        return (new $modelClass)->getMorphClass();
    }
}
