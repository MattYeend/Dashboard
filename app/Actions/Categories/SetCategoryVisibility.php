<?php

declare(strict_types=1);

namespace App\Actions\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class SetCategoryVisibility
{
    public function __invoke(Category $category, User $actor, ?string $visibility): Category
    {
        $current = (string) $category->refresh()->visibility;

        if ($visibility === null || $visibility === $current) {
            return $category;
        }

        Gate::forUser($actor)->authorize('setVisibility', $category);

        $category->forceFill([
            'visibility' => $visibility,
            'updated_by' => $actor->id,
        ])->save();

        return $category;
    }
}
