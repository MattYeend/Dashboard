<?php

declare(strict_types=1);

namespace App\Http\Requests\Suppliers;

use App\Rules\TenantRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('supplier'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules(),
            'phone' => $this->phoneRules(),
            'website' => $this->websiteRules(),
            'vat_number' => $this->vatNumberRules(),
            'registration_number' => $this->registrationNumberRules(),
            'account_reference' => $this->accountReferenceRules(),
            'payment_terms_days' => $this->paymentTermsDaysRules(),
            'currency' => $this->currencyRules(),
            'account_manager_id' => $this->accountManagerIdRules(),
            'is_active' => $this->isActiveRules(),
            'notes' => $this->notesRules(),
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
            'name.required' => 'The supplier name is required.',
            'name.max' => 'The supplier name may not exceed 255 characters.',
            'website.url' => 'The website must be an http or https address.',
            'currency.in' => 'Please select a valid currency.',
            'account_manager_id.exists' => 'The selected account manager does not exist.',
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
            'sometimes',
            'required',
            'string',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the email field.
     *
     * @return array<mixed>
     */
    protected function emailRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'email:rfc',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the phone field.
     *
     * @return array<mixed>
     */
    protected function phoneRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'max:50',
        ];
    }

    /**
     * Get validation rules for the website field.
     *
     * @return array<mixed>
     */
    protected function websiteRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'url:http,https',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the vat_number field.
     *
     * @return array<mixed>
     */
    protected function vatNumberRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'max:32',
        ];
    }

    /**
     * Get validation rules for the registration_number field.
     *
     * @return array<mixed>
     */
    protected function registrationNumberRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'max:32',
        ];
    }

    /**
     * Get validation rules for the account_reference field.
     *
     * @return array<mixed>
     */
    protected function accountReferenceRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'max:64',
        ];
    }

    /**
     * Get validation rules for the payment_terms_days field.
     *
     * @return array<mixed>
     */
    protected function paymentTermsDaysRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            'min:0',
            'max:365',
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
            Rule::in(config('currencies.allowed')),
        ];
    }

    /**
     * Get validation rules for the account_manager_id field.
     *
     * @return array<mixed>
     */
    protected function accountManagerIdRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            TenantRules::activeMember(),
        ];
    }

    /**
     * Get validation rules for the is_active field.
     *
     * @return array<mixed>
     */
    protected function isActiveRules(): array
    {
        return [
            'sometimes',
            'required',
            'boolean',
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
