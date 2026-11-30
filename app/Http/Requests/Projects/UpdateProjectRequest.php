<?php

declare(strict_types=1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Multitenancy\Models\Tenant;

class UpdateProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('project'));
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
            'description' => $this->descriptionRules(),
            'owner_id' => $this->ownerIdRules(),
            'company_id' => $this->companyIdRules(),
            'start_date' => $this->startDateRules(),
            'due_date' => $this->dueDateRules(),
            'budget_hours' => $this->budgetHoursRules(),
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
            'name.required' => 'The name is required.',
            'name.string' => 'The name must be a string.',
            'name.max' => 'The name may not exceed 255 characters.',
            'description.max' => 'The description may not exceed 10000 characters.',
            'owner_id.required' => 'An owner is required.',
            'owner_id.exists' => 'The selected owner is not a member of this organisation.',
            'company_id.exists' => 'The selected company does not exist.',
            'start_date.date' => 'The start date must be a valid date.',
            'due_date.date' => 'The due date must be a valid date.',
            'due_date.after_or_equal' => 'The due date must be on or after the start date.',
            'budget_hours.numeric' => 'The budget hours must be a number.',
            'budget_hours.min' => 'The budget hours may not be negative.',
            'budget_hours.max' => 'The budget hours may not exceed 999999.99.',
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
            'max:10000',
        ];
    }

    /**
     * Get validation rules for the owner_id field.
     *
     * The owner must belong to the current organisation.
     *
     * @return array<mixed>
     */
    protected function ownerIdRules(): array
    {
        return [
            'sometimes',
            'required',
            'integer',
            Rule::exists('organisation_user', 'user_id')
                ->where('organisation_id', Tenant::current()?->id),
        ];
    }

    /**
     * Get validation rules for the company_id field.
     *
     * The company must belong to the current organisation.
     *
     * @return array<mixed>
     */
    protected function companyIdRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            Rule::exists('companies', 'id')
                ->where('organisation_id', Tenant::current()?->id)
                ->whereNull('deleted_at'),
        ];
    }

    /**
     * Get validation rules for the start_date field.
     *
     * @return array<mixed>
     */
    protected function startDateRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'date',
        ];
    }

    /**
     * Get validation rules for the due_date field.
     *
     * The due date must be on or after the submitted start date, or the
     * stored start date when none is submitted.
     *
     * @return array<mixed>
     */
    protected function dueDateRules(): array
    {
        $rules = [
            'sometimes',
            'nullable',
            'date',
        ];

        if ($this->filled('start_date')) {
            $rules[] = 'after_or_equal:start_date';

            return $rules;
        }

        $project = $this->route('project');
        $storedStart = $project instanceof Project ? $project->start_date : null;

        if (! $this->has('start_date') && $storedStart !== null) {
            $rules[] = 'after_or_equal:'.$storedStart->format('Y-m-d');
        }

        return $rules;
    }

    /**
     * Get validation rules for the budget_hours field.
     *
     * @return array<mixed>
     */
    protected function budgetHoursRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'numeric',
            'min:0',
            'max:999999.99',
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
