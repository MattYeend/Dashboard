<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Services\Concerns\ResolvesRelatedName;
use Illuminate\Database\Eloquent\Model;

class FormatterService
{
    use ResolvesRelatedName;

    /**
     * Inject the required services into the formatter service.
     */
    public function __construct(
        protected readonly ContractableTypeRegistryService $registry,
    ) {}

    /**
     * Shape a contract for the frontend. Only allow-listed attributes are
     * returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(Contract $contract): array
    {
        return [
            'id' => $contract->id,
            'contract_number' => $contract->contract_number,
            'contractable_type' => $contract->contractable_type,
            'contractable_type_key' => $this->registry->keyForModel($contract->contractable_type),
            'contractable_type_label' => $this->registry->labelForModel($contract->contractable_type),
            'contractable_id' => $contract->contractable_id,
            'contractable_name' => $this->relatedName($contract->contractable),
            'title' => $contract->title,
            'description' => $contract->description,
            'owner_id' => $contract->owner_id,
            'start_date' => $contract->start_date->format('Y-m-d'),
            'end_date' => $contract->end_date?->format('Y-m-d'),
            'renewal_date' => $contract->renewal_date?->format('Y-m-d'),
            'notice_period_days' => $contract->notice_period_days,
            'auto_renews' => $contract->auto_renews,
            'renewal_term_months' => $contract->renewal_term_months,
            'value' => $contract->value,
            'currency' => $contract->currency,
            'billing_frequency' => $contract->billing_frequency,
            'signed_at' => $contract->signed_at?->format('Y-m-d'),
            'terminated_at' => $contract->terminated_at?->toIso8601String(),
            'termination_reason' => $contract->termination_reason,
            'status_id' => $contract->status_id,
            'meta' => $contract->meta,
            'created_at' => $contract->created_at,
            'updated_at' => $contract->updated_at,
            'deleted_at' => $contract->deleted_at,
            'restored_at' => $contract->restored_at,
            'owner' => $this->named($contract->owner),
            'status' => $contract->status
                ? [
                    'id' => $contract->status->id,
                    'title' => $contract->status->title,
                    'system_key' => $contract->status->system_key,
                    'background_colour' => $contract->status->background_colour,
                    'text_colour' => $contract->status->text_colour,
                ]
                : null,
            'creator' => $this->named($contract->creator),
            'updater' => $this->named($contract->updater),
            'deleter' => $this->named($contract->deleter),
            'restorer' => $this->named($contract->restorer),
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function named(?Model $model): ?array
    {
        return $model
            ? ['id' => (int) $model->getKey(), 'name' => (string) $model->getAttribute('name')]
            : null;
    }
}
