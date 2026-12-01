<?php

declare(strict_types=1);

namespace App\Http\Requests\Tasks;

use App\Models\Task;
use App\Rules\TenantRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('task'));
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
            'assigned_date' => $this->assignedDateRules(),
            'assigned_to' => $this->assignedToRules(),
            'status_id' => $this->statusIdRules(),
            'project_id' => $this->projectIdRules(),
            'milestone_id' => $this->milestoneIdRules(),
            'meta' => $this->metaRules(),
            'tag_ids' => $this->tagIdsRules(),
            'tag_ids.*' => $this->tagIdRules(),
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
            'due_date.date' => 'The due date must be a valid date.',
            'assigned_date.date' => 'The assigned date must be a valid date.',
            'assigned_to.exists' => 'The selected user does not exist.',
            'status_id.exists' => 'The selected status does not exist.',
            'project_id.exists' => 'The selected project does not exist.',
            'milestone_id.exists' => 'The selected milestone does not belong to the selected project.',
            'tag_ids.array' => 'Tags must be provided as a list.',
            'tag_ids.*.exists' => 'One or more selected tags are invalid.',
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
        ];
    }

    /**
     * Get validation rules for the due_date field.
     *
     * @return array<mixed>
     */
    protected function dueDateRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'date',
        ];
    }

    /**
     * Get validation rules for the assigned_date field.
     *
     * @return array<mixed>
     */
    protected function assignedDateRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'date',
        ];
    }

    /**
     * Get validation rules for the assigned_to field.
     *
     * @return array<mixed>
     */
    protected function assignedToRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            TenantRules::activeMember(),
        ];
    }

    /**
     * Get validation rules for the status_id field.
     *
     * @return array<mixed>
     */
    protected function statusIdRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            TenantRules::exists('task_statuses'),
        ];
    }

    /**
     * Get validation rules for the project_id field.
     *
     * @return array<mixed>
     */
    protected function projectIdRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'integer',
            TenantRules::exists('projects'),
        ];
    }

    /**
     * Get validation rules for the milestone_id field.
     *
     * The milestone must belong to the project the task will end up in. When
     * project_id is omitted, the task's current project is used, so a
     * milestone cannot be attached to a different project by omission.
     *
     * @return array<mixed>
     */
    protected function milestoneIdRules(): array
    {
        $task = $this->route('task');

        $projectId = $this->has('project_id')
            ? (int) $this->input('project_id')
            : (int) ($task instanceof Task ? $task->project_id : 0);

        return [
            'sometimes',
            'nullable',
            'integer',
            Rule::exists('milestones', 'id')
                ->where('project_id', $projectId)
                ->whereNull('deleted_at'),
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

    /**
     * Get validation rules for the tag_ids field.
     *
     * @return array<mixed>
     */
    protected function tagIdsRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'array',
        ];
    }

    /**
     * Get validation rules for each tag_ids entry.
     *
     * @return array<mixed>
     */
    protected function tagIdRules(): array
    {
        return [
            'integer',
            TenantRules::exists('tags'),
        ];
    }
}
