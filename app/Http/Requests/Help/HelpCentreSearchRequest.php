<?php

declare(strict_types=1);

namespace App\Http\Requests\Help;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class HelpCentreSearchRequest extends FormRequest
{
    /**
     * This is a public endpoint. The throttle and the organisation slug
     * protect it, so there is nothing to authorise.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => [
                'required',
                'string',
                'min:2',
                'max:100',
            ],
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
            'q.required' => 'Enter something to search for.',
            'q.min' => 'Enter at least 2 characters.',
            'q.max' => 'The search may not exceed 100 characters.',
        ];
    }

    /**
     * Send a failed search back to the help centre home, not the previous
     * URL, which may be outside the help centre.
     */
    protected function getRedirectUrl(): string
    {
        return route('help.index', [
            'organisation' => (string) $this->route('organisation'),
        ]);
    }
}
