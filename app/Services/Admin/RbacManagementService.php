<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Policies\RolePolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RbacManagementService
{
    /**
     * @var array<string, list<string>>
     */
    private const PERMISSION_GROUPS = [
        'Access & Security' => [
            'users.manage',
            'roles.manage',
            'auth.settings.manage',
            'audit_logs.view',
        ],
        'Customers & Mistris' => [
            'customers.manage',
            'mistris.manage',
            'mistris.verify',
        ],
        'Bookings & Operations' => [
            'bookings.view',
            'bookings.manage',
            'bookings.assign',
        ],
        'Growth, Support & Reports' => [
            'subscriptions.manage',
            'offers.manage',
            'reviews.manage',
            'support.manage',
            'reports.view',
        ],
    ];

    public function __construct(
        private readonly RolePolicy $policy,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @return Collection<int, Role>
     */
    public function listRoles(User $actor, string $search = '', string $typeFilter = ''): Collection
    {
        $this->authorize($this->policy->viewAny($actor));

        $query = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['permissions', 'users'])
            ->with(['permissions:id,name']);

        $trimmed = mb_strtolower(trim($search));
        if ($trimmed !== '') {
            $query->where('name', 'like', '%'.$trimmed.'%');
        }

        if ($typeFilter === 'system') {
            $query->whereIn('name', RolePolicy::SYSTEM_ROLES);
        } elseif ($typeFilter === 'custom') {
            $query->whereNotIn('name', RolePolicy::SYSTEM_ROLES);
        }

        return $query->orderBy('id')->get();
    }

    public function findRoleForActor(User $actor, int $roleId): Role
    {
        $role = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['permissions', 'users'])
            ->with(['permissions:id,name'])
            ->findOrFail($roleId);

        $this->authorize($this->policy->view($actor, $role));

        return $role;
    }

    /**
     * @return array<string, list<string>>
     */
    public function groupedPermissions(): array
    {
        $all = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $grouped = [];
        $assigned = [];

        foreach (self::PERMISSION_GROUPS as $groupLabel => $groupPermissions) {
            $matched = array_values(array_intersect($groupPermissions, $all));
            if ($matched !== []) {
                $grouped[$groupLabel] = $matched;
                $assigned = array_merge($assigned, $matched);
            }
        }

        $remaining = array_values(array_diff($all, $assigned));
        if ($remaining !== []) {
            $grouped['Other Permissions'] = $remaining;
        }

        return $grouped;
    }

    /**
     * @param  list<string>  $permissionNames
     */
    public function createCustomRole(User $actor, string $name, array $permissionNames): Role
    {
        $this->authorize($this->policy->create($actor));

        $normalizedName = $this->normalizeRoleName($name);
        $this->validateRoleName($normalizedName);
        $validPermissions = $this->validatePermissionNames($permissionNames);

        if (! $actor->hasRole('super_admin')) {
            $forbidden = array_intersect($validPermissions, RolePolicy::CRITICAL_PERMISSIONS);
            if ($forbidden !== []) {
                throw new AuthorizationException('Only Super Admin may assign critical system permissions.');
            }
        }

        return DB::transaction(function () use ($actor, $normalizedName, $validPermissions): Role {
            $role = Role::create([
                'name' => $normalizedName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($validPermissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $role->refresh()->loadCount(['permissions', 'users'])->load('permissions:id,name');

            $this->activityLogger->log(
                action: 'role.created',
                summary: "Created custom role [{$role->name}]",
                actor: $actor,
                subject: $role,
                newValues: [
                    'name' => $role->name,
                    'permissions' => $validPermissions,
                ],
            );

            return $role;
        });
    }

    /**
     * @param  list<string>  $permissionNames
     */
    public function updateRole(User $actor, int $roleId, ?string $newName, array $permissionNames): Role
    {
        $validPermissions = $this->validatePermissionNames($permissionNames);

        return DB::transaction(function () use ($actor, $roleId, $newName, $validPermissions): Role {
            $role = Role::query()
                ->where('guard_name', 'web')
                ->lockForUpdate()
                ->findOrFail($roleId);

            $this->authorize($this->policy->updatePermissions($actor, $role));

            $oldName = $role->name;
            $oldPermissions = $role->permissions()->pluck('name')->sort()->values()->all();
            sort($validPermissions);

            $targetName = $oldName;
            if ($newName !== null) {
                $normalized = $this->normalizeRoleName($newName);
                if ($normalized !== $oldName) {
                    $this->authorize($this->policy->rename($actor, $role));
                    $this->validateRoleName($normalized, $role->id);
                    $targetName = $normalized;
                }
            }

            if (! $actor->hasRole('super_admin')) {
                $newlyAdded = array_diff($validPermissions, $oldPermissions);
                $forbiddenAdded = array_intersect($newlyAdded, RolePolicy::CRITICAL_PERMISSIONS);
                if ($forbiddenAdded !== []) {
                    throw new AuthorizationException('Only Super Admin may grant critical system permissions.');
                }
            }

            $this->guardSelfLockout($actor, $role, $oldPermissions, $validPermissions);

            if ($targetName !== $oldName) {
                $role->forceFill(['name' => $targetName])->save();
            }

            $role->syncPermissions($validPermissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $role->refresh()->loadCount(['permissions', 'users'])->load('permissions:id,name');

            if ($targetName !== $oldName) {
                $this->activityLogger->log(
                    action: 'role.updated',
                    summary: "Renamed custom role [{$oldName}] to [{$targetName}]",
                    actor: $actor,
                    subject: $role,
                    oldValues: ['name' => $oldName],
                    newValues: ['name' => $targetName],
                );
            }

            if ($oldPermissions !== $validPermissions) {
                $this->activityLogger->log(
                    action: 'role.permissions_updated',
                    summary: "Updated permissions for role [{$role->name}]",
                    actor: $actor,
                    subject: $role,
                    oldValues: ['permissions' => $oldPermissions],
                    newValues: ['permissions' => $validPermissions],
                );
            }

            return $role;
        });
    }

    public function deleteCustomRole(User $actor, int $roleId): void
    {
        DB::transaction(function () use ($actor, $roleId): void {
            $role = Role::query()
                ->where('guard_name', 'web')
                ->lockForUpdate()
                ->findOrFail($roleId);

            $this->authorize($this->policy->delete($actor, $role));

            if ($role->users()->count() > 0) {
                throw ValidationException::withMessages([
                    'role' => 'Cannot delete a role while users are still assigned to it.',
                ]);
            }

            $oldName = $role->name;
            $oldPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

            $role->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->activityLogger->log(
                action: 'role.deleted',
                summary: "Deleted custom role [{$oldName}]",
                actor: $actor,
                oldValues: [
                    'name' => $oldName,
                    'permissions' => $oldPermissions,
                ],
            );
        });
    }

    public function normalizeRoleName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    private function validateRoleName(string $name, ?int $ignoreId = null): void
    {
        if (in_array($name, RolePolicy::SYSTEM_ROLES, true)) {
            throw ValidationException::withMessages([
                'name' => 'System role names are reserved and cannot be used.',
            ]);
        }

        Validator::make(
            ['name' => $name],
            [
                'name' => [
                    'required',
                    'string',
                    'min:2',
                    'max:60',
                    'regex:/^[a-z0-9_]+$/',
                    Rule::unique('roles', 'name')
                        ->where('guard_name', 'web')
                        ->ignore($ignoreId),
                ],
            ],
            [
                'name.regex' => 'Role name must contain only lowercase letters, numbers, and underscores.',
            ]
        )->validate();
    }

    /**
     * @param  array<mixed>  $permissionNames
     * @return list<string>
     */
    private function validatePermissionNames(array $permissionNames): array
    {
        $normalized = array_values(array_unique(array_map(
            fn ($item) => is_string($item) ? trim($item) : '',
            $permissionNames
        )));

        $validWebPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->all();

        foreach ($normalized as $perm) {
            if ($perm === '' || ! in_array($perm, $validWebPermissions, true)) {
                throw ValidationException::withMessages([
                    'selectedPermissions' => 'One or more selected permissions are invalid.',
                ]);
            }
        }

        sort($normalized);

        return $normalized;
    }

    /**
     * @param  list<string>  $oldPermissions
     * @param  list<string>  $newPermissions
     */
    private function guardSelfLockout(User $actor, Role $role, array $oldPermissions, array $newPermissions): void
    {
        if (! $actor->hasRole($role->name)) {
            return;
        }

        if (in_array('roles.manage', $oldPermissions, true) && ! in_array('roles.manage', $newPermissions, true)) {
            $hasOtherRolesManage = $actor->getDirectPermissions()->contains('name', 'roles.manage')
                || $actor->roles()
                    ->where('roles.id', '!=', $role->id)
                    ->whereHas('permissions', fn ($q) => $q->where('name', 'roles.manage'))
                    ->exists();

            if (! $hasOtherRolesManage) {
                throw ValidationException::withMessages([
                    'selectedPermissions' => 'You cannot remove roles.manage from the role that grants your own access.',
                ]);
            }
        }
    }

    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }
}
