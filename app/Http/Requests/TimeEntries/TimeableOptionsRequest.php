<?php

declare(strict_types=1);

namespace App\Http\Requests\TimeEntries;

use App\Models\TimeEntry;
use App\Services\TimeEntries\TimeableTypeRegistryService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TimeableOptionsRequest extends FormRequest
{
    /**
     * Only someone who can fill in the time entry form may search work items.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', TimeEntry::class)
            || $this->user()->can('edit time entry');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => $this->typeRules(),
            'search' => $this->searchRules(),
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
            'type.required' => 'The work item type is required.',
            'type.in' => 'The work item type is not recognised.',
            'search.max' => 'The search must not be longer than 100 characters.',
        ];
    }

    /**
     * Get validation rules for the type field.
     *
     * @return array<mixed>
     */
    protected function typeRules(): array
    {
        return [
            'required',
            'string',
            Rule::in(TimeableTypeRegistryService::keysList()),
        ];
    }

    /**
     * Get validation rules for the search field.
     *
     * @return array<mixed>
     */
    protected function searchRules(): array
    {
        return [
            'nullable',
            'string',
            'max:100',
        ];
    }
}
