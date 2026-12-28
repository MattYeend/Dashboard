<?php

declare(strict_types=1);

namespace App\Http\Requests\Expenses;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RejectExpenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('reject', $this->route('expense'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => $this->reasonRules(),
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
            'reason.required' => 'Give a reason for rejecting the expense.',
            'reason.min' => 'The reason must be at least 3 characters.',
            'reason.max' => 'The reason must not be longer than 2000 characters.',
        ];
    }

    /**
     * Get validation rules for the reason field.
     *
     * @return array<mixed>
     */
    protected function reasonRules(): array
    {
        return [
            'required',
            'string',
            'min:3',
            'max:2000',
        ];
    }
}
