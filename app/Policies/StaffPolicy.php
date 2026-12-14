<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\User;

class StaffPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->status === UserStatus::Active
            && $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            && $actor->can('users.manage');
    }

    public function create(User $actor, ?string $role = null): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        if ($role === null) {
            return true;
        }

        if (! in_array($role, EnsureActiveAdminUser::ADMIN_ROLES, true)) {
            return false;
        }

        if ($role === 'super_admin' && ! $actor->hasRole('super_admin')) {
            return false;
        }

        return true;
    }

    public function view(User $actor, User $target): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        if (! $this->isManageableAdminAccount($target)) {
            return false;
        }

        if ($target->hasRole('super_admin') && ! $actor->hasRole('super_admin')) {
            return false;
        }

        return true;
    }

    public function update(User $actor, User $target, ?string $newRole = null): bool
    {
        if (! $this->view($actor, $target)) {
            return false;
        }

        if ($newRole === null) {
            return true;
        }

        if (! in_array($newRole, EnsureActiveAdminUser::ADMIN_ROLES, true)) {
            return false;
        }

        if ($newRole === 'super_admin' && ! $actor->hasRole('super_admin')) {
            return false;
        }

        return true;
    }

    public function changeStatus(User $actor, User $target, UserStatus $newStatus): bool
    {
        if (! $this->view($actor, $target)) {
            return false;
        }

        if ($actor->id === $target->id && $newStatus !== UserStatus::Active) {
            return false;
        }

        return true;
    }

    private function isManageableAdminAccount(User $target): bool
    {
        return $target->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            && ! $target->hasAnyRole(['customer', 'mistri']);
    }
}
