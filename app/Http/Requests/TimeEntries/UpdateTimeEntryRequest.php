<?php

declare(strict_types=1);

namespace App\Http\Requests\TimeEntries;

use App\Models\TimeEntry;
use App\Services\TimeEntries\TimeableTypeRegistryService;
use App\Services\TimeEntries\TimeEntryLimitService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTimeEntryRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('time_entry'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'timeable_type' => $this->timeableTypeRules(),
            'timeable_id' => $this->timeableIdRules(),
            'entry_date' => $this->entryDateRules(),
            'duration_minutes' => $this->durationRules(),
            'description' => $this->descriptionRules(),
            'is_billable' => $this->isBillableRules(),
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
            'timeable_type.required' => 'The work item type is required.',
            'timeable_type.required_with' => 'The work item type is required when the work item is changed.',
            'timeable_type.in' => 'The work item type must be one of: '
                .implode(', ', TimeableTypeRegistryService::keysList()).'.',
            'timeable_id.required' => 'The work item is required.',
            'timeable_id.required_with' => 'The work item is required when the work item type is changed.',
            'timeable_id.integer' => 'The work item must be a valid selection.',
            'entry_date.required' => 'The entry date is required.',
            'entry_date.date' => 'The entry date must be a valid date.',
            'entry_date.after_or_equal' => 'The entry date must not be before 2000-01-01.',
            'entry_date.before_or_equal' => 'The entry date must not be after 2100-12-31.',
            'duration_minutes.required' => 'The duration is required.',
            'duration_minutes.integer' => 'The duration must be a whole number of minutes.',
            'duration_minutes.min' => 'The duration must be at least 1 minute.',
            'duration_minutes.max' => 'The duration must not be more than 1440 minutes (24 hours).',
        ];
    }

        /**
     * Get the after-validation hooks for the request.
     *
     * Fast-fail check only. The authoritative, race-safe check runs
     * inside the ManagementService transaction.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! $this->hasAny(['entry_date', 'duration_minutes'])) {
                    return;
                }

                /** @var TimeEntry $timeEntry */
                $timeEntry = $this->route('time_entry');

                $date = $this->has('entry_date')
                    ? $this->date('entry_date')->toDateString()
                    : Carbon::parse($timeEntry->entry_date)->toDateString();

                $minutes = $this->has('duration_minutes')
                    ? $this->integer('duration_minutes')
                    : (int) $timeEntry->duration_minutes;

                $limits = app(TimeEntryLimitService::class);
                $userId = (int) $timeEntry->user_id;

                if ($limits->exceedsDailyLimit($userId, $date, $minutes, $timeEntry->id)) {
                    $validator->errors()->add(
                        'duration_minutes',
                        $limits->limitMessage($userId, $date, $timeEntry->id),
                    );
                }
            },
        ];
    }

    /**
     * Get validation rules for the timeable_type field.
     *
     * @return array<mixed>
     */
    protected function timeableTypeRules(): array
    {
        return [
            'sometimes',
            'required_with:timeable_id',
            'string',
            Rule::in(TimeableTypeRegistryService::keysList()),
        ];
    }

    /**
     * Get validation rules for the timeable_id field.
     *
     * @return array<mixed>
     */
    protected function timeableIdRules(): array
    {
        return [
            'sometimes',
            'required_with:timeable_type',
            'integer',
            'min:1',
        ];
    }

    /**
     * Get validation rules for the entry_date field.
     *
     * @return array<mixed>
     */
    protected function entryDateRules(): array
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
     * Get validation rules for the duration_minutes field.
     *
     * @return array<mixed>
     */
    protected function durationRules(): array
    {
        return [
            'sometimes',
            'required',
            'integer',
            'min:'.TimeEntryLimitService::MIN_MINUTES,
            'max:'.TimeEntryLimitService::MAX_MINUTES,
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
            'max:2000',
        ];
    }

    /**
     * Get validation rules for the is_billable field.
     *
     * @return array<mixed>
     */
    protected function isBillableRules(): array
    {
        return [
            'sometimes',
            'boolean',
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
