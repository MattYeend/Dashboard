<?php

declare(strict_types=1);

namespace App\Http\Requests\Posts;

use App\Models\Post;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Multitenancy\Models\Tenant;

class UpdatePostRequest extends FormRequest
{
    /**
     * Determine if the user is authorised to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('post'));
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
            'image' => $this->imageRules(),
            'is_faq' => $this->isFaqRules(),
            'visibility' => $this->visibilityRules(),
            'meta' => $this->metaRules(),
            'category_ids' => $this->categoryIdsRules(),
            'category_ids.*' => $this->categoryIdRules(),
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
            'title.required' => 'The post title is required.',
            'title.string' => 'The post title must be a string.',
            'title.max' => 'The post title may not exceed 255 characters.',
            'description.required' => 'The post description is required.',
            'description.string' => 'The post description must be a string.',
            'image.image' => 'The image must be a valid image file.',
            'image.max' => 'The image may not be larger than 5MB.',
            'is_faq.boolean' => 'The FAQ setting must be true or false.',
            'visibility.in' => 'The visibility must be public or internal.',
            'category_ids.array' => 'Categories must be provided as a list.',
            'category_ids.*.exists' => 'One or more selected categories are invalid.',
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
            'required',
            'string',
        ];
    }

    /**
     * Get validation rules for the image field.
     *
     * @return array<mixed>
     */
    protected function imageRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'image',
            'max:5120',
        ];
    }

    /**
     * Get validation rules for the is_faq field.
     *
     * @return array<mixed>
     */
    protected function isFaqRules(): array
    {
        return [
            'sometimes',
            'boolean',
        ];
    }

    /**
     * Get validation rules for the visibility field.
     *
     * The value is applied by ApplyPostVisibility, which checks the
     * publish permission and the category rules.
     *
     * @return array<mixed>
     */
    protected function visibilityRules(): array
    {
        return [
            'sometimes',
            'string',
            Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_INTERNAL]),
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
     * Get validation rules for the category_ids field.
     *
     * @return array<mixed>
     */
    protected function categoryIdsRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'array',
        ];
    }

    /**
     * Get validation rules for each category_ids entry.
     *
     * Restricted to the current organisation so another organisation's
     * (possibly public) category can never be attached.
     *
     * @return array<mixed>
     */
    protected function categoryIdRules(): array
    {
        return [
            'integer',
            Rule::exists('categories', 'id')
                ->where('organisation_id', (int) (Tenant::current()->id ?? 0))
                ->whereNull('deleted_at'),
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
            Rule::exists('tags', 'id'),
        ];
    }
}
