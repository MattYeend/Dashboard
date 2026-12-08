<?php

declare(strict_types=1);

namespace App\Http\Requests\Tickets;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('linkArticle', $this->route('ticket')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $organisationId = $this->user()?->organisation_id;

        return [
            'post_id' => [
                'required',
                'integer',
                Rule::exists('posts', 'id')
                    ->where('organisation_id', $organisationId)
                    ->whereNull('deleted_at'),
            ],
        ];
    }
}
