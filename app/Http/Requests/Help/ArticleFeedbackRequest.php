<?php

declare(strict_types=1);

namespace App\Http\Requests\Help;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ArticleFeedbackRequest extends FormRequest
{
    /**
     * This is a public endpoint. The throttle, the CSRF token and the
     * per visitor de-duplication protect it.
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
            'helpful' => [
                'required',
                'boolean',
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
            'helpful.required' => 'Say whether the article was helpful.',
            'helpful.boolean' => 'The helpful value must be true or false.',
        ];
    }
}
