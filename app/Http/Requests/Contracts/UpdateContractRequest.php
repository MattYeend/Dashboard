<?php

declare(strict_types=1);

namespace App\Http\Requests\Contracts;

use App\Rules\TenantRules;
use App\Services\Contracts\ContractableTypeRegistryService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateContractRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('contract'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The contract number, status, termination fields and audit columns are
     * deliberately absent, so none of them can be set from a request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'contractable_type' => $this->contractableTypeRules(),
            'contractable_id' => $this->contractableIdRules(),
            'title' => $this->titleRules(),
            'description' => $this->descriptionRules(),
            'owner_id' => $this->ownerIdRules(),
            'start_date' => $this->startDateRules(),
            'end_date' => $this->endDateRules(),
            'renewal_date' => $this->renewalDateRules(),
            'notice_period_days' => $this->noticePeriodDaysRules(),
            'auto_renews' => $this->autoRenewsRules(),
            'renewal_term_months' => $this->renewalTermMonthsRules(),
            'value' => $this->valueRules(),
            'currency' => $this->currencyRules(),
            'billing_frequency' => $this->billingFrequencyRules(),
            'signed_at' => $this->signedAtRules(),
            'meta' => $this->metaRules(),
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contractable_type.required' => 'The party type is required.',
            'contractable_type.in' => 'The selected party type is not valid.',
            'contractable_id.required' => 'The company or supplier is required.',
            'title.required' => 'The title is required.',
            'owner_id.required' => 'The contract owner is required.',
            'owner_id.exists' => 'The selected owner is not a member of this organisation.',
            'start_date.required' => 'The start date is required.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
            'renewal_date.after_or_equal' => 'The renewal date must be on or after the start date.',
            'value.decimal' => 'The value may not have more than 2 decimal places.',
            'currency.in' => 'The selected currency is not supported.',
            'billing_frequency.in' => 'The selected billing frequency is not valid.',
            'signed_at.before_or_equal' => 'The signed date cannot be in the future.',
        ];
    }

    /**
     * Cross-field checks. A partial update is compared with the stored values.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateParty($validator);
                $this->validateDateOrder($validator);
            },
        ];
    }

    /**
     * The party type and ID change together, and the party must exist in the
     * current organisation.
     */
    private function validateParty(Validator $validator): void
    {
        if (! $this->hasAny(['contractable_type', 'contractable_id'])
            || $validator->errors()->hasAny(['contractable_type', 'contractable_id'])) {
            return;
        }

        $modelClass = app(ContractableTypeRegistryService::class)
            ->modelClassForKey($this->string('contractable_type')->value());

        if ($modelClass === null || ! $modelClass::query()->whereKey($this->integer('contractable_id'))->exists()) {
            $validator->errors()->add('contractable_id', 'The selected company or supplier does not exist.');
        }
    }

    /**
     * The end and renewal dates cannot fall before the start date.
     */
    private function validateDateOrder(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['start_date', 'end_date', 'renewal_date'])) {
            return;
        }

        $contract = $this->route('contract');
        $startDate = $this->date('start_date') ?? $contract->start_date;

        foreach (['end_date' => 'end date', 'renewal_date' => 'renewal date'] as $field => $label) {
            $date = $this->has($field) ? $this->date($field) : $contract->getAttribute($field);

            if ($date !== null && $date->toDateString() < $startDate->toDateString()) {
                // Report against the field the user actually changed.
                $validator->errors()->add(
                    $this->has($field) ? $field : 'start_date',
                    "The {$label} must be on or after the start date."
                );
            }
        }
    }

    /**
     * Get validation rules for the contractable_type field.
     *
     * @return array<mixed>
     */
    protected function contractableTypeRules(): array
    {
        return [
            'required_with:contractable_id',
            'string',
            Rule::in(array_keys(app(ContractableTypeRegistryService::class)->all())),
        ];
    }

    /**
     * Get validation rules for the contractable_id field.
     *
     * @return array<mixed>
     */
    protected function contractableIdRules(): array
    {
        return [
            'required_with:contractable_type',
            'integer',
            'min:1',
        ];
    }

    /**
     * Get validation rules for the title field.
     *
     * @return array<mixed>
     */
    protected function titleRules(): array
    {
        return [
            'sometimes',
            'required',
            'string',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the description field.
     *
     * @return array<mixed>
     */
    protected function descriptionRules(): array
    {
        return [
            'nullable',
            'string',
            'max:10000',
        ];
    }

    /**
     * Get validation rules for the owner_id field.
     *
     * @return array<mixed>
     */
    protected function ownerIdRules(): array
    {
        return [
            'sometimes',
            'required',
            'integer',
            TenantRules::activeMember(),
        ];
    }

    /**
     * Get validation rules for the start_date field.
     *
     * @return array<mixed>
     */
    protected function startDateRules(): array
    {
        return [
            'sometimes',
            'required',
            'date',
        ];
    }

    /**
     * Get validation rules for the end_date field.
     *
     * @return array<mixed>
     */
    protected function endDateRules(): array
    {
        return [
            'nullable',
            'date',
        ];
    }

    /**
     * Get validation rules for the renewal_date field.
     *
     * @return array<mixed>
     */
    protected function renewalDateRules(): array
    {
        return [
            'nullable',
            'date',
        ];
    }

    /**
     * Get validation rules for the notice_period_days field.
     *
     * @return array<mixed>
     */
    protected function noticePeriodDaysRules(): array
    {
        return [
            'nullable',
            'integer',
            'min:0',
            'max:3650',
        ];
    }

    /**
     * Get validation rules for the auto_renews field.
     *
     * @return array<mixed>
     */
    protected function autoRenewsRules(): array
    {
        return [
            'sometimes',
            'boolean',
        ];
    }

    /**
     * Get validation rules for the renewal_term_months field.
     *
     * @return array<mixed>
     */
    protected function renewalTermMonthsRules(): array
    {
        return [
            'nullable',
            'integer',
            'min:1',
            'max:600',
        ];
    }

    /**
     * Get validation rules for the value field.
     *
     * @return array<mixed>
     */
    protected function valueRules(): array
    {
        return [
            'nullable',
            'numeric',
            'decimal:0,2',
            'min:0',
            'max:9999999999.99',
        ];
    }

    /**
     * Get validation rules for the currency field.
     *
     * @return array<mixed>
     */
    protected function currencyRules(): array
    {
        return [
            'nullable',
            'string',
            'size:3',
            Rule::in(config('currencies.allowed')),
        ];
    }

    /**
     * Get validation rules for the billing_frequency field.
     *
     * @return array<mixed>
     */
    protected function billingFrequencyRules(): array
    {
        return [
            'nullable',
            'string',
            Rule::in(array_keys(config('contracts.billing_frequencies'))),
        ];
    }

    /**
     * Get validation rules for the signed_at field.
     *
     * @return array<mixed>
     */
    protected function signedAtRules(): array
    {
        return [
            'nullable',
            'date',
            'before_or_equal:today',
        ];
    }

    /**
     * Get validation rules for the meta field.
     *
     * @return array<mixed>
     */
    protected function metaRules(): array
    {
        return [
            'nullable',
            'array',
            'max:50',
        ];
    }
}
