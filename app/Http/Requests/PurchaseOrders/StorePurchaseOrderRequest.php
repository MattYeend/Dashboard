<?php

declare(strict_types=1);

namespace App\Http\Requests\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Rules\TenantRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', PurchaseOrder::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Status, amounts, workflow timestamps and audit columns are deliberately
     * absent: only validated keys reach the services, so none of them can be
     * set from a request. A header discount is only accepted on update, once
     * the order has lines to discount.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => $this->supplierIdRules(),
            'title' => $this->titleRules(),
            'buyer_id' => $this->buyerIdRules(),
            'description' => $this->descriptionRules(),
            'notes' => $this->notesRules(),
            'terms' => $this->termsRules(),
            'currency' => $this->currencyRules(),
            'ordered_at' => $this->orderedAtRules(),
            'expected_at' => $this->expectedAtRules(),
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
            'supplier_id.required' => 'The supplier is required.',
            'supplier_id.exists' => 'The selected supplier does not exist.',
            'title.required' => 'The title is required.',
            'title.max' => 'The title may not exceed 255 characters.',
            'buyer_id.exists' => 'The selected buyer does not exist.',
            'currency.in' => 'Please select a valid currency.',
            'expected_at.after_or_equal' => 'The expected delivery date cannot be before the order date.',
        ];
    }

    /**
     * Get validation rules for the supplier_id field.
     *
     * @return array<mixed>
     */
    protected function supplierIdRules(): array
    {
        return [
            'required',
            'integer',
            TenantRules::exists('suppliers'),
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
            'required',
            'string',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the buyer_id field.
     *
     * @return array<mixed>
     */
    protected function buyerIdRules(): array
    {
        return [
            'nullable',
            'integer',
            TenantRules::activeMember(),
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
            'max:5000',
        ];
    }

    /**
     * Get validation rules for the notes field.
     *
     * @return array<mixed>
     */
    protected function notesRules(): array
    {
        return [
            'nullable',
            'string',
            'max:5000',
        ];
    }

    /**
     * Get validation rules for the terms field.
     *
     * @return array<mixed>
     */
    protected function termsRules(): array
    {
        return [
            'nullable',
            'string',
            'max:10000',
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
     * Get validation rules for the ordered_at field.
     *
     * @return array<mixed>
     */
    protected function orderedAtRules(): array
    {
        return [
            'nullable',
            'date',
        ];
    }

    /**
     * Get validation rules for the expected_at field.
     *
     * @return array<mixed>
     */
    protected function expectedAtRules(): array
    {
        return [
            'nullable',
            'date',
            'after_or_equal:ordered_at',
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
