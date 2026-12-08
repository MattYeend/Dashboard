<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Models\Post;
use App\Models\User;
use App\Services\Concerns\ChecksOrganisationBoundary;
use App\Services\UserRoleCheckerService;

class PolicyAuthorisationService
{
    use ChecksOrganisationBoundary;

    /**
     * Inject the required services into the policy authorisation service.
     */
    public function __construct(
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly UserRoleCheckerService $roleChecker
    ) {}

    /**
     * Check if user is a regular user, admin, or super admin.
     */
    public function isUser(User $user): bool
    {
        return $this->roleChecker->isUser($user);
    }

    /**
     * Check if user is admin or super admin.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleChecker->isAdmin($user);
    }

    /**
     * Check if post is active (not soft-deleted).
     */
    public function isActive(Post $post): bool
    {
        return $this->activeChecker->isActive($post);
    }

    /**
     * Check if post is soft-deleted.
     */
    public function isTrashed(Post $post): bool
    {
        return $this->activeChecker->isTrashed($post);
    }

    /**
     * Determine whether the user can view any posts.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any posts');
    }

    /**
     * Determine whether the user can create posts.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create posts');
    }

    /**
     * Determine whether the user can view the post.
     */
    public function canView(User $actor, Post $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view posts')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the post.
     */
    public function canUpdate(User $actor, Post $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit posts')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can delete the post.
     */
    public function canDelete(User $actor, Post $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete posts')
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can restore the post.
     */
    public function canRestore(User $actor, Post $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore posts')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the post.
     */
    public function canForceDelete(User $actor, Post $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $this->activeChecker->canUserPerformAction(
            $actor,
            'restoreOrForceDelete',
            $target
        );
    }

    /**
     * Determine whether the user can import posts.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import posts');
    }

    /**
     * Determine whether the user can export posts.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export posts');
    }

    /**
     * Determine whether the user can publish or unpublish the post as a
     * knowledge base article.
     */
    public function canPublish(User $actor, Post $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('publish knowledge base')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the post was created by a user who outranks the actor.
     *
     * Prevents admins from managing posts created by super admins.
     */
    private function targetOutranksActor(User $actor, Post $target): bool
    {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        $creator = $target->loadmissing('creator')->creator;

        if (! $creator instanceof User) {
            return false;
        }

        return $this->roleChecker->isSuperAdmin($creator);
    }
}
