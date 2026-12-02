<?php

declare(strict_types=1);

namespace App\Http\Requests\TimesheetStatuses;

use App\Models\TimesheetStatus;
use Illuminate\Foundation\Http\FormRequest;

class ImportTimesheetStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('import', TimesheetStatus::class);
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
