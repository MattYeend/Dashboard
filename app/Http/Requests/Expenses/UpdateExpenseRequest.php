<?php

declare(strict_types=1);

namespace App\Http\Requests\Expenses;

use App\Rules\TenantRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExpenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('expense'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Status, totals, the claimant, workflow timestamps and audit columns are
     * deliberately absent, so none of them can be set from a request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'description' => $this->descriptionRules(),
            'category' => $this->categoryRules(),
            'supplier_id' => $this->supplierIdRules(),
            'purchase_order_id' => $this->purchaseOrderIdRules(),
            'incurred_on' => $this->incurredOnRules(),
            'amount' => $this->amountRules(),
            'tax_amount' => $this->taxAmountRules(),
            'currency' => $this->currencyRules(),
            'payment_method' => $this->paymentMethodRules(),
            'is_reimbursable' => $this->isReimbursableRules(),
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
            'description.required' => 'The description is required.',
            'description.max' => 'The description may not exceed 255 characters.',
            'category.required' => 'The category is required.',
            'category.in' => 'The selected category is not valid.',
            'incurred_on.required' => 'The date incurred is required.',
            'incurred_on.before_or_equal' => 'The date incurred cannot be in the future.',
            'amount.required' => 'The amount is required.',
            'amount.decimal' => 'The amount may not have more than 2 decimal places.',
            'tax_amount.decimal' => 'The tax amount may not have more than 2 decimal places.',
            'currency.in' => 'The selected currency is not supported.',
            'payment_method.in' => 'The selected payment method is not valid.',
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
            'sometimes',
            'required',
            'string',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the category field.
     *
     * @return array<mixed>
     */
    protected function categoryRules(): array
    {
        return [
            'sometimes',
            'required',
            'string',
            Rule::in(array_keys(config('expenses.categories'))),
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
            'sometimes',
            'nullable',
            'integer',
            TenantRules::exists('suppliers'),
        ];
    }

    /**
     * Get validation rules for the purchase_order_id field.
     *
     * @return array<mixed>
     */
    protected function purchaseOrderIdRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            TenantRules::exists('purchase_orders'),
        ];
    }

    /**
     * Get validation rules for the incurred_on field.
     *
     * @return array<mixed>
     */
    protected function incurredOnRules(): array
    {
        return [
            'sometimes',
            'required',
            'date',
            'before_or_equal:today',
        ];
    }

    /**
     * Get validation rules for the amount field.
     *
     * @return array<mixed>
     */
    protected function amountRules(): array
    {
        return [
            'sometimes',
            'required',
            'numeric',
            'decimal:0,2',
            'min:0',
            'max:9999999.99',
        ];
    }

    /**
     * Get validation rules for the tax_amount field.
     *
     * @return array<mixed>
     */
    protected function taxAmountRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'numeric',
            'decimal:0,2',
            'min:0',
            'max:9999999.99',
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
            'sometimes',
            'nullable',
            'string',
            'size:3',
            Rule::in(config('currencies.allowed')),
        ];
    }

    /**
     * Get validation rules for the payment_method field.
     *
     * @return array<mixed>
     */
    protected function paymentMethodRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            Rule::in(array_keys(config('expenses.payment_methods'))),
        ];
    }

    /**
     * Get validation rules for the is_reimbursable field.
     *
     * @return array<mixed>
     */
    protected function isReimbursableRules(): array
    {
        return [
            'sometimes',
            'boolean',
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
            'sometimes',
            'nullable',
            'array',
            'max:50',
        ];
    }
}
