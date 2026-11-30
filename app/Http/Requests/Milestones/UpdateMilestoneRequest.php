<?php

declare(strict_types=1);

namespace App\Http\Requests\Milestones;

use App\Models\Project;
use App\Services\Milestones\ActiveCheckerService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class UpdateMilestoneRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $this->user()->can('update', $this->route('milestone'))
            && $project instanceof Project
            && $this->user()->can('view', $project);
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
            'due_date' => $this->dueDateRules(),
            'position' => $this->positionRules(),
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
            'description.max' => 'The description may not exceed 5000 characters.',
            'due_date.required' => 'The due date is required.',
            'due_date.date' => 'The due date must be a valid date.',
            'position.integer' => 'The position must be a whole number.',
            'position.min' => 'The position may not be negative.',
            'position.max' => 'The position may not exceed 65535.',
        ];
    }

    /**
     * Get validation rules for the title field.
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
     * Get validation rules for the due_date field.
     *
     * The due date must fall inside the parent project's start and due dates
     * when those are set.
     *
     * @return array<mixed>
     */
    protected function dueDateRules(): array
    {
        return [
            'bail',
            'sometimes',
            'required',
            'date',
            function (string $attribute, mixed $value, Closure $fail): void {
                $project = $this->route('project');

                if (! $project instanceof Project) {
                    return;
                }

                $checker = app(ActiveCheckerService::class);

                if (! $checker->dueDateIsWithinProject($project, Carbon::parse((string) $value)->toDateString())) {
                    $fail($checker->projectWindowMessage($project));
                }
            },
        ];
    }

    /**
     * Get validation rules for the position field.
     *
     * @return array<mixed>
     */
    protected function positionRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            'min:0',
            'max:65535',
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
