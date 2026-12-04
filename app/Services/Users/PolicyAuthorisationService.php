<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Models\OrganisationMembership;
use App\Models\User;
use App\Services\UserRoleCheckerService;
use Illuminate\Auth\Access\AuthorizationException;

class PolicyAuthorisationService
{
    /**
     * Valid tier roles in normalised form.
     *
     * @var array<int, string>
     */
    private const TIERS = ['user', 'admin', 'super_admin'];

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
     * Check if user is active (not soft-deleted).
     */
    public function isActive(User $user): bool
    {
        return $this->activeChecker->isActive($user);
    }

    /**
     * Check if user is soft-deleted.
     */
    public function isTrashed(User $user): bool
    {
        return $this->activeChecker->isTrashed($user);
    }

    /**
     * Determine whether the actor can view any users.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view users');
    }

    /**
     * Determine whether the actor can create users.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create users');
    }

    /**
     * Determine whether the actor can view the target user.
     */
    public function canView(User $actor, User $target): bool
    {
        if ($this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view users')
            && $this->activeChecker->isActive($target)
            && ($actor->is($target) || $this->sharesActiveOrganisation($actor, $target));
    }

    /**
     * Determine whether the actor can update the target user.
     */
    public function canUpdate(User $actor, User $target): bool
    {
        if ($this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit users')
            && $this->activeChecker->isActive($target)
            && ($actor->is($target) || $this->sharesActiveOrganisation($actor, $target));
    }

    /**
     * Determine whether the actor can delete the target user.
     *
     * Self-deletion is handled by the "delete own profile" permission.
     */
    public function canDelete(User $actor, User $target): bool
    {
        if ($this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete users')
            && $this->activeChecker->canBeModified($target)
            && ! $actor->is($target)
            && $this->sharesActiveOrganisation($actor, $target);
    }

    /**
     * Determine whether the actor can restore the target user.
     */
    public function canRestore(User $actor, User $target): bool
    {
        if ($this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore users')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target)
            && $this->sharesActiveOrganisation($actor, $target);
    }

    /**
     * Determine whether the actor can permanently delete the target user.
     */
    public function canForceDelete(User $actor, User $target): bool
    {
        if ($this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete users')
            && ! $actor->is($target)
            && $this->sharesActiveOrganisation($actor, $target)
            && $this->activeChecker->canUserPerformAction(
                $actor,
                'restoreOrForceDelete',
                $target
            );
    }

    /**
     * Determine whether the actor can start a bulk delete.
     *
     * Each target must still be authorised individually with canDelete().
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete users');
    }

    /**
     * Determine whether the actor can start a bulk restore.
     *
     * Each target must still be authorised individually with canRestore().
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore users');
    }

    /**
     * Determine whether the actor can impersonate the target user.
     *
     * Only a Super Admin may start an impersonation session, and
     * never against themselves, a trashed user, or a user who
     * outranks them.
     */
    public function canImpersonate(User $actor, User $target): bool
    {
        if ($actor->is($target) || $this->activeChecker->isTrashed($target)) {
            return false;
        }

        if ($this->roleChecker->isSuperAdmin($target)) {
            return false;
        }

        return $actor->can('impersonate users')
            && $this->roleChecker->isSuperAdmin($actor);
    }

    /**
     * Determine whether the actor can import users.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import users');
    }

    /**
     * Determine whether the actor can export users.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export users');
    }

    /**
     * Determine whether the actor may assign the given tier role and
     * additional functional roles to the target user.
     *
     * @param  array<int, string>  $functionalRoles
     *
     * @throws AuthorizationException
     */
    public function authoriseRoleAssignment(
        User $actor,
        User $target,
        string $tierRole,
        array $functionalRoles = []
    ): void {
        if (! $actor->can('assign roles')) {
            throw new AuthorizationException('You are not permitted to assign roles.');
        }

        if ($actor->is($target)) {
            throw new AuthorizationException('You cannot change your own roles.');
        }

        if ($this->targetOutranksActor($actor, $target)) {
            throw new AuthorizationException('You cannot modify the roles of a user who outranks you.');
        }

        $this->assertValidTierAndFunctionalRoles($actor, $tierRole, $functionalRoles);
    }

    /**
     * Determine whether the actor may create a new user with the given
     * tier role and additional functional roles. No target user exists
     * yet, so there is no outranking check.
     *
     * @param  array<int, string>  $functionalRoles
     *
     * @throws AuthorizationException
     */
    public function authoriseRoleAssignmentOnCreate(
        User $actor,
        string $tierRole,
        array $functionalRoles = []
    ): void {
        if (! $actor->can('create users')) {
            throw new AuthorizationException('You are not permitted to create users.');
        }

        $this->assertValidTierAndFunctionalRoles($actor, $tierRole, $functionalRoles);
    }

    /**
     * Determine whether the user can view their own profile.
     */
    public function canViewOwnProfile(User $user, User $target): bool
    {
        return $user->id === $target->id && $user->can('view own profile');
    }

    /**
     * Determine whether the user can edit their own profile.
     */
    public function canEditOwnProfile(User $user, User $target): bool
    {
        return $user->id === $target->id && $user->can('edit own profile');
    }

    /**
     * Determine whether the user can delete their own profile.
     */
    public function canDeleteOwnProfile(User $user, User $target): bool
    {
        return $user->id === $target->id && $user->can('delete own profile');
    }

    /**
     * Determine whether the user can change their own password.
     */
    public function canChangeOwnPassword(User $user, User $target): bool
    {
        return $user->id === $target->id && $user->can('change own password');
    }

    /**
     * Determine whether the user can view another user's profile.
     */
    public function canViewOtherProfile(User $user, User $target): bool
    {
        return ! $user->is($target)
            && ! $this->targetOutranksActor($user, $target)
            && $user->can('view other profiles')
            && $this->sharesActiveOrganisation($user, $target);
    }

    /**
     * Shared tier/functional role validation used by both the create
     * and update authorisation entry points.
     *
     * @param  array<int, string>  $functionalRoles
     *
     * @throws AuthorizationException
     */
    private function assertValidTierAndFunctionalRoles(
        User $actor,
        string $tierRole,
        array $functionalRoles
    ): void {
        $tier = strtolower(str_replace(' ', '_', $tierRole));

        if (! in_array($tier, self::TIERS, true)) {
            throw new AuthorizationException("\"{$tierRole}\" is not a valid tier role.");
        }

        if ($tier === 'super_admin' && ! $this->roleChecker->isSuperAdmin($actor)) {
            throw new AuthorizationException('Only a Super Admin can grant the Super Admin role.');
        }

        if ($tier === 'admin' && ! $this->roleChecker->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin or Super Admin can grant the Admin role.');
        }

        foreach ($functionalRoles as $role) {
            if (! in_array($role, User::FUNCTIONAL_ROLES, true)) {
                throw new AuthorizationException("\"{$role}\" is not a valid functional role.");
            }
        }
    }

    /**
     * Determine whether the target user outranks the acting user.
     *
     * A Super Admin can only be managed by another Super Admin, and an
     * Admin can only be managed by an Admin or Super Admin.
     */
    private function targetOutranksActor(User $actor, User $target): bool
    {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        if ($this->roleChecker->isAdmin($actor)) {
            return $this->roleChecker->isSuperAdmin($target);
        }

        return $this->roleChecker->isAdmin($target);
    }

    /**
     * Determine whether the actor and target share at least one active
     * organisation membership.
     */
    private function sharesActiveOrganisation(User $actor, User $target): bool
    {
        $actorOrganisationIds = OrganisationMembership::query()
            ->where('user_id', $actor->id)
            ->where('status', OrganisationMembership::STATUS_ACTIVE)
            ->select('organisation_id');

        return OrganisationMembership::query()
            ->where('user_id', $target->id)
            ->where('status', OrganisationMembership::STATUS_ACTIVE)
            ->whereIn('organisation_id', $actorOrganisationIds)
            ->exists();
    }
}
