<?php

declare(strict_types=1);

namespace App\Http\Requests\TimeEntries;

use App\Models\TimeEntry;
use App\Services\TimeEntries\TimeableTypeRegistryService;
use App\Services\TimeEntries\TimeEntryLimitService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTimeEntryRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', TimeEntry::class);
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
            'timeable_type.in' => 'The work item type must be one of: '
                .implode(', ', TimeableTypeRegistryService::keysList()).'.',
            'timeable_id.required' => 'The work item is required.',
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
     * Runs only when the field level rules have passed, so the
     * date and duration can be trusted. The total is always
     * calculated for the authenticated user, never a client
     * supplied user_id.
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

                $entryDate = $this->date('entry_date');

                if ($entryDate === null) {
                    return;
                }

                $loggedMinutes = (int) TimeEntry::query()
                    ->where('user_id', $this->user()->id)
                    ->whereDate('entry_date', $entryDate->toDateString())
                    ->sum('duration_minutes');

                $remainingMinutes = TimeEntryLimitService::MAX_MINUTES - $loggedMinutes;

                if ($this->integer('duration_minutes') > $remainingMinutes) {
                    $validator->errors()->add(
                        'duration_minutes',
                        sprintf(
                            'You can only log %d more minute(s) on this date (maximum 24 hours per day).',
                            max(0, $remainingMinutes),
                        ),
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
            'required',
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
            'required',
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
            'nullable',
            'array',
        ];
    }
}
