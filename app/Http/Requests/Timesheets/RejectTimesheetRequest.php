<?php

declare(strict_types=1);

namespace App\Http\Requests\Timesheets;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RejectTimesheetRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('reject', $this->route('timesheet'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => $this->rejectionReasonRules(),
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
            'rejection_reason.required' => 'Give a reason for rejecting the timesheet.',
            'rejection_reason.max' => 'The reason must not be longer than 2000 characters.',
        ];
    }

    /**
     * Get validation rules for the rejection_reason field.
     *
     * Stored and displayed as plain text.
     *
     * @return array<mixed>
     */
    protected function rejectionReasonRules(): array
    {
        return [
            'required', 
            'string', 
            'max:2000'
            ];
    }
}