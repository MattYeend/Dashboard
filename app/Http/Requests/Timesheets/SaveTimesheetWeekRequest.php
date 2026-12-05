<?php

declare(strict_types=1);

namespace App\Http\Requests\Timesheets;

use App\Models\Timesheet;
use App\Services\TimeEntries\TimeableTypeRegistryService;
use App\Services\TimeEntries\TimeEntryLimitService;
use App\Services\Timesheets\WeekBuilderService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTimesheetWeekRequest extends FormRequest
{
    /**
     * The user must be able to update their sheet for the week, or create one.
     */
    public function authorize(): bool
    {
        $timesheet = Timesheet::query()
            ->where('user_id', $this->user()->id)
            ->where('week_start', app(WeekBuilderService::class)->weekStart($this->route('date'))->toDateString())
            ->first();

        return $timesheet === null
            ? $this->user()->can('create', Timesheet::class)
            : $this->user()->can('update', $timesheet);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rows' => $this->rowsRules(),
            'rows.*.type' => $this->typeRules(),
            'rows.*.id' => $this->idRules(),
            'rows.*.cells' => $this->cellsRules(),
            'rows.*.cells.*' => $this->cellRules(),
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
            'rows.max' => 'A week can have at most 100 rows.',
            'rows.*.type.in' => 'The work item type is not recognised.',
            'rows.*.id.integer' => 'The work item must be a valid selection.',
            'rows.*.cells.max' => 'A row can have at most seven days.',
            'rows.*.cells.*.integer' => 'Time must be a whole number of minutes.',
            'rows.*.cells.*.min' => 'Time cannot be negative.',
            'rows.*.cells.*.max' => 'A cell cannot be more than 24 hours.',
        ];
    }

    /**
     * Get validation rules for the rows field.
     *
     * @return array<mixed>
     */
    protected function rowsRules(): array
    {
        return [
            'present', 
            'array', 
            'max:100'
            ];
    }

    /**
     * Get validation rules for each row's type.
     *
     * @return array<mixed>
     */
    protected function typeRules(): array
    {
        return [
            'required', 
            'string', 
            Rule::in(
                TimeableTypeRegistryService::keysList()
                )
                ];
    }

    /**
     * Get validation rules for each row's work item id.
     *
     * Existence and visibility are checked when time is first added.
     *
     * @return array<mixed>
     */
    protected function idRules(): array
    {
        return [
            'required', 
            'integer', 
            'min:1'
        ];
    }

    /**
     * Get validation rules for each row's cells.
     *
     * @return array<mixed>
     */
    protected function cellsRules(): array
    {
        return [
            'required', 
            'array', 
            'max:7'
        ];
    }

    /**
     * Get validation rules for a single cell, in minutes.
     *
     * @return array<mixed>
     */
    protected function cellRules(): array
    {
        return [
            'nullable', 
            'integer', 
            'min:0', 
            'max:'.TimeEntryLimitService::MAX_MINUTES
        ];
    }
}