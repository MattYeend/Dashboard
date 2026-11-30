<?php

declare(strict_types=1);

namespace App\Http\Requests\Milestones;

use App\Models\Milestone;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

class ImportMilestoneRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $this->user()->can('import', Milestone::class)
            && $project instanceof Project
            && $this->user()->can('view', $project);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'max:5120', // 5MB
            ],
        ];
    }
}
