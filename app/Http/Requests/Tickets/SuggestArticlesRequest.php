<?php

declare(strict_types=1);

namespace App\Http\Requests\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class SuggestArticlesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('linkArticle', $this->route('ticket')) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'q' => [
                'nullable', 
                'string', 
                'max:200'
                ],
        ];
    }
}