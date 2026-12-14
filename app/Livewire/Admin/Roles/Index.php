<?php

namespace App\Livewire\Admin\Roles;

use App\Models\User;
use App\Policies\RolePolicy;
use App\Services\Admin\RbacManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Index extends Component
{
    public string $search = '';

    public string $typeFilter = '';

    public bool $showFormModal = false;

    public ?int $editingRoleId = null;

    public string $name = '';

    public bool $isSystemRole = false;

    /** @var list<string> */
    public array $selectedPermissions = [];

    public bool $showDetailModal = false;

    /** @var array<string, mixed>|null */
    public ?array $detailRole = null;

    public bool $showDeleteConfirmModal = false;

    public ?int $deleteRoleId = null;

    public string $deleteRoleName = '';

    public ?string $flashSuccess = null;

    public ?string $flashError = null;

    public function mount(RolePolicy $policy): void
    {
        if (! $policy->viewAny($this->actor())) {
            abort(403, 'Unauthorized.');
        }
    }

    public function openCreate(RolePolicy $policy): void
    {
        if (! $policy->create($this->actor())) {
            abort(403, 'Unauthorized.');
        }

        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEdit(int $roleId, RbacManagementService $service, RolePolicy $policy): void
    {
        $actor = $this->actor();
        $role = $service->findRoleForActor($actor, $roleId);

        if (! $policy->updatePermissions($actor, $role)) {
            $this->flashError = "Role [{$role->name}] is protected and cannot be edited.";

            return;
        }

        $this->resetErrorBag();
        $this->flashError = null;
        $this->editingRoleId = $role->id;
        $this->name = $role->name;
        $this->isSystemRole = in_array($role->name, RolePolicy::SYSTEM_ROLES, true);
        $this->selectedPermissions = $role->permissions->pluck('name')->sort()->values()->all();
        $this->showFormModal = true;
    }

    public function openDetail(int $roleId, RbacManagementService $service): void
    {
        $role = $service->findRoleForActor($this->actor(), $roleId);

        $this->detailRole = [
            'id' => $role->id,
            'name' => $role->name,
            'guard_name' => $role->guard_name,
            'is_system' => in_array($role->name, RolePolicy::SYSTEM_ROLES, true),
            'is_locked' => in_array($role->name, RolePolicy::LOCKED_ROLES, true),
            'users_count' => $role->users_count,
            'permissions_count' => $role->permissions_count,
            'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
        ];
        $this->showDetailModal = true;
    }

    public function saveRole(RbacManagementService $service, RolePolicy $policy): void
    {
        $actor = $this->actor();
        $this->flashError = null;

        if ($this->editingRoleId === null) {
            if (! $policy->create($actor)) {
                throw new AuthorizationException('Unauthorized.');
            }

            $role = $service->createCustomRole($actor, $this->name, $this->selectedPermissions);
            $this->flashSuccess = "Custom role [{$role->name}] created successfully.";
        } else {
            $existing = $service->findRoleForActor($actor, $this->editingRoleId);
            if (! $policy->updatePermissions($actor, $existing)) {
                throw new AuthorizationException('This role is protected and cannot be modified.');
            }

            $newName = $policy->rename($actor, $existing) ? $this->name : null;
            $role = $service->updateRole($actor, $this->editingRoleId, $newName, $this->selectedPermissions);
            $this->flashSuccess = "Role [{$role->name}] updated successfully.";
        }

        $this->resetForm();
        $this->showFormModal = false;
    }

    public function confirmDelete(int $roleId, RbacManagementService $service, RolePolicy $policy): void
    {
        $actor = $this->actor();
        $role = $service->findRoleForActor($actor, $roleId);

        if (! $policy->delete($actor, $role)) {
            $this->flashError = "System role [{$role->name}] cannot be deleted.";

            return;
        }

        $this->flashError = null;
        $this->deleteRoleId = $role->id;
        $this->deleteRoleName = $role->name;
        $this->showDeleteConfirmModal = true;
    }

    public function executeDelete(RbacManagementService $service): void
    {
        if ($this->deleteRoleId === null) {
            return;
        }

        $deletedName = $this->deleteRoleName;
        $service->deleteCustomRole($this->actor(), $this->deleteRoleId);

        $this->flashSuccess = "Custom role [{$deletedName}] deleted successfully.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showFormModal = false;
        $this->showDetailModal = false;
        $this->showDeleteConfirmModal = false;
        $this->detailRole = null;
        $this->deleteRoleId = null;
        $this->deleteRoleName = '';
        $this->resetForm();
    }

    public function render(RbacManagementService $service): View
    {
        $actor = $this->actor();

        return view('livewire.admin.roles.index', [
            'roles' => $service->listRoles($actor, $this->search, $this->typeFilter),
            'groupedPermissions' => $service->groupedPermissions(),
            'systemRoles' => RolePolicy::SYSTEM_ROLES,
            'lockedRoles' => RolePolicy::LOCKED_ROLES,
            'criticalPermissions' => RolePolicy::CRITICAL_PERMISSIONS,
            'isSuperAdmin' => $actor->hasRole('super_admin'),
        ]);
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editingRoleId = null;
        $this->name = '';
        $this->isSystemRole = false;
        $this->selectedPermissions = [];
    }

    private function actor(): User
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();

        if ($user === null) {
            abort(403, 'Unauthorized.');
        }

        return $user;
    }
}
