<?php

declare(strict_types=1);

namespace App\Http\Requests\PurchaseOrderItems;

use App\Models\PurchaseOrderItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Multitenancy\Models\Tenant;

class StorePurchaseOrderItemRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', PurchaseOrderItem::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => $this->productIdRules(),
            'position' => $this->positionRules(),
            'name' => $this->nameRules(),
            'description' => $this->descriptionRules(),
            'unit' => $this->unitRules(),
            'quantity' => $this->quantityRules(),
            'unit_price' => $this->unitPriceRules(),
            'tax_rate' => $this->taxRateRules(),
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
            'name.required_without' => 'The name is required unless a product is selected.',
            'unit_price.required_without' => 'The unit price is required unless a product is selected.',
            'quantity.required' => 'The quantity is required.',
            'quantity.min' => 'The quantity must be greater than zero.',
            'tax_rate.max' => 'The tax rate must be between 0 and 100.',
        ];
    }

    /**
     * Get validation rules for the product_id field.
     *
     * @return array<mixed>
     */
    protected function productIdRules(): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('products', 'id')
                ->where('organisation_id', Tenant::current()?->id)
                ->whereNull('deleted_at'),
        ];
    }

    /**
     * Get validation rules for the position field.
     *
     * @return array<mixed>
     */
    protected function positionRules(): array
    {
        return [
            'nullable',
            'integer',
            'min:0',
            'max:9999',
        ];
    }

    /**
     * Get validation rules for the name field.
     *
     * @return array<mixed>
     */
    protected function nameRules(): array
    {
        return [
            'required_without:product_id',
            'nullable',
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
            'max:2000',
        ];
    }

    /**
     * Get validation rules for the unit field.
     *
     * @return array<mixed>
     */
    protected function unitRules(): array
    {
        return [
            'nullable',
            'string',
            'max:32',
        ];
    }

    /**
     * Get validation rules for the quantity field.
     *
     * @return array<mixed>
     */
    protected function quantityRules(): array
    {
        return [
            'required',
            'numeric',
            'min:0.01',
            'max:99999999.99',
        ];
    }

    /**
     * Get validation rules for the unit_price field.
     *
     * @return array<mixed>
     */
    protected function unitPriceRules(): array
    {
        return [
            'required_without:product_id',
            'nullable',
            'numeric',
            'min:0',
            'max:99999999.99',
        ];
    }

    /**
     * Get validation rules for the tax_rate field.
     *
     * @return array<mixed>
     */
    protected function taxRateRules(): array
    {
        return [
            'nullable',
            'numeric',
            'min:0',
            'max:100',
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
        ];
    }
}
