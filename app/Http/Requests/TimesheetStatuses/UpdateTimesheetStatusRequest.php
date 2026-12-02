<?php

declare(strict_types=1);

namespace App\Http\Requests\TimesheetStatuses;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Multitenancy\Models\Tenant;

class UpdateTimesheetStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('timesheet_status'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => $this->titleRules(),
            'description' => $this->descriptionRules(),
            'background_colour' => $this->backgroundColourRules(),
            'text_colour' => $this->textColourRules(),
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
            'title.required' => 'The title is required.',
            'title.string' => 'The title must be a string.',
            'title.max' => 'The title may not exceed 255 characters.',
            'title.unique' => 'A timesheet status with this title already exists.',
            'description.max' => 'The description may not exceed 5000 characters.',
            'background_colour.regex' => 'The background colour must be a valid hex colour (e.g. #ffffff).',
            'background_colour.max' => 'The background colour may not exceed 7 characters.',
            'text_colour.regex' => 'The text colour must be a valid hex colour (e.g. #000000).',
            'text_colour.max' => 'The text colour may not exceed 7 characters.',
        ];
    }

    /**
     * Get validation rules for the title field.
     *
     * The title must be unique within the current organisation,
     * ignoring soft-deleted rows and the status being updated.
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
            Rule::unique('timesheet_statuses', 'title')
                ->where('organisation_id', Tenant::current()?->id)
                ->whereNull('deleted_at')
                ->ignore($this->route('timesheet_status')),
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
     * Get validation rules for the background_colour field.
     *
     * @return array<mixed>
     */
    protected function backgroundColourRules(): array
    {
        return [
            'sometimes',
            'string',
            'max:7',
            'regex:/^#[0-9A-Fa-f]{6}\z/D',
        ];
    }

    /**
     * Get validation rules for the text_colour field.
     *
     * @return array<mixed>
     */
    protected function textColourRules(): array
    {
        return [
            'sometimes',
            'string',
            'max:7',
            'regex:/^#[0-9A-Fa-f]{6}\z/D',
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
