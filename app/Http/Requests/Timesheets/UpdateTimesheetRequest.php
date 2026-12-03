<?php

declare(strict_types=1);

namespace App\Http\Requests\Timesheets;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTimesheetRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('timesheet'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'week_start' => $this->weekStartRules(),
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
            'week_start.required' => 'The week start date is required.',
            'week_start.date' => 'The week start must be a valid date.',
            'week_start.after_or_equal' => 'The week start must not be before 2000-01-01.',
            'week_start.before_or_equal' => 'The week start must not be after 2100-12-31.',
        ];
    }

    /**
     * Get validation rules for the week_start field.
     *
     * Any date in the week is accepted and normalised to that week's Monday.
     *
     * @return array<mixed>
     */
    protected function weekStartRules(): array
    {
        return [
            'sometimes',
            'required',
            'date',
            'after_or_equal:2000-01-01',
            'before_or_equal:2100-12-31',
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
        ];
    }
}
