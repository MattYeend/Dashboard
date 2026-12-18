<?php

declare(strict_types=1);

namespace App\Http\Requests\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Rules\TenantRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePurchaseOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('purchaseOrder'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Every field is optional, so a PATCH only changes what it sends.
     * Status, amounts (other than the header discount), workflow timestamps
     * and audit columns are deliberately absent, so they can never be set
     * from a request.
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
            'discount_amount' => $this->discountAmountRules(),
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
            'discount_amount.min' => 'The discount amount cannot be negative.',
            'expected_at.after_or_equal' => 'The expected delivery date cannot be before the order date.',
        ];
    }

    /**
     * Perform additional validation after the standard rules have passed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->validateDiscountWithinSubtotal($validator);
            },
        ];
    }

    /**
     * A header discount cannot exceed the subtotal. The subtotal is derived
     * from the lines, so it is always the stored value, never the request.
     */
    protected function validateDiscountWithinSubtotal(Validator $validator): void
    {
        if (! $this->has('discount_amount')) {
            return;
        }

        /** @var PurchaseOrder $purchaseOrder */
        $purchaseOrder = $this->route('purchaseOrder');

        $discount = (string) ($this->input('discount_amount') ?? '0');

        if (bccomp($discount, (string) $purchaseOrder->subtotal, 2) === 1) {
            $validator->errors()->add('discount_amount', 'The discount cannot exceed the subtotal.');
        }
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
            'sometimes',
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
            'sometimes',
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
            'sometimes',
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
            'sometimes',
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
            'sometimes',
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
            'sometimes',
            'nullable',
            'string',
            'size:3',
            Rule::in(config('currencies.allowed')),
        ];
    }

    /**
     * Get validation rules for the discount_amount field.
     *
     * @return array<mixed>
     */
    protected function discountAmountRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'numeric',
            'min:0',
            'max:99999999.99',
            'decimal:0,2',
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
            'sometimes',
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
            'sometimes',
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
            'sometimes',
            'nullable',
            'array',
            'max:50',
        ];
    }
}
