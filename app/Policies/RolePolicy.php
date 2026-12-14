<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\User;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    /**
     * @var list<string>
     */
    public const SYSTEM_ROLES = [
        'super_admin',
        'admin',
        'staff',
        'customer',
        'mistri',
    ];

    /**
     * Roles that cannot be edited, renamed, or deleted via the Admin UI.
     *
     * @var list<string>
     */
    public const LOCKED_ROLES = [
        'super_admin',
        'customer',
        'mistri',
    ];

    /**
     * Permissions that only a Super Admin may grant to roles.
     *
     * @var list<string>
     */
    public const CRITICAL_PERMISSIONS = [
        'roles.manage',
        'users.manage',
        'auth.settings.manage',
        'audit_logs.view',
    ];

    public function viewAny(User $actor): bool
    {
        return $actor->status === UserStatus::Active
            && $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            && $actor->can('roles.manage');
    }

    public function view(User $actor, Role $role): bool
    {
        return $this->viewAny($actor) && $role->guard_name === 'web';
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function updatePermissions(User $actor, Role $role): bool
    {
        return $this->view($actor, $role)
            && ! in_array($role->name, self::LOCKED_ROLES, true);
    }

    public function rename(User $actor, Role $role): bool
    {
        return $this->view($actor, $role)
            && ! in_array($role->name, self::SYSTEM_ROLES, true);
    }

    public function delete(User $actor, Role $role): bool
    {
        return $this->view($actor, $role)
            && ! in_array($role->name, self::SYSTEM_ROLES, true);
    }
}
