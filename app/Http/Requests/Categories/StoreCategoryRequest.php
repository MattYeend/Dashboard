<?php

declare(strict_types=1);

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Multitenancy\Models\Tenant;

class StoreCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Category::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'parent_id' => $this->parentIdRules(),
            'name' => $this->nameRules(),
            'slug' => $this->slugRules(),
            'description' => $this->descriptionRules(),
            'visibility' => $this->visibilityRules(),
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
            'parent_id.exists' => 'The selected parent category does not exist.',
            'name.required' => 'The name is required.',
            'name.string' => 'The name must be a string.',
            'name.max' => 'The name may not exceed 255 characters.',
            'slug.string' => 'The slug must be a string.',
            'slug.max' => 'The slug may not exceed 255 characters.',
            'slug.unique' => 'This slug is already in use.',
            'visibility.in' => 'The visibility must be public or internal.',
        ];
    }

    /**
     * Get validation rules for the parent_id field.
     *
     * The parent must belong to the current organisation and not be deleted.
     *
     * @return array<mixed>
     */
    protected function parentIdRules(): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('categories', 'id')
                ->where('organisation_id', (int) (Tenant::current()->id ?? 0))
                ->whereNull('deleted_at'),
        ];
    }

    /**
     * Get validation rules for the name field.
     *
     * @return array<mixed>
     */
    protected function nameRules(): array
    {
        return [
            'required',
            'string',
            'max:255',
        ];
    }

    /**
     * Get validation rules for the slug field.
     *
     * @return array<mixed>
     */
    protected function slugRules(): array
    {
        return [
            'nullable',
            'string',
            'max:255',
            'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'unique:categories,slug',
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
        ];
    }

    /**
     * Get validation rules for the visibility field.
     *
     * Applied by SetCategoryVisibility, never by mass assignment.
     *
     * @return array<mixed>
     */
    protected function visibilityRules(): array
    {
        return [
            'sometimes',
            'string',
            Rule::in([
                Category::VISIBILITY_PUBLIC,
                Category::VISIBILITY_INTERNAL,
            ]),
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
