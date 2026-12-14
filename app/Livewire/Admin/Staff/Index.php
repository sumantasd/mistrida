<?php

namespace App\Livewire\Admin\Staff;

use App\Enums\UserStatus;
use App\Models\User;
use App\Policies\StaffPolicy;
use App\Services\Admin\StaffManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    public bool $showFormModal = false;

    public ?int $editingStaffId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'staff';

    public string $status = 'active';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $showDetailModal = false;

    /** @var array<string, mixed>|null */
    public ?array $detailStaff = null;

    public bool $showStatusConfirmModal = false;

    public ?int $statusTargetId = null;

    public string $statusTargetName = '';

    public string $statusTargetValue = '';

    public ?string $flashSuccess = null;

    public ?string $flashError = null;

    public function mount(StaffPolicy $policy): void
    {
        $actor = $this->actor();
        if (! $policy->viewAny($actor)) {
            abort(403, 'Unauthorized.');
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreate(StaffPolicy $policy): void
    {
        $actor = $this->actor();
        if (! $policy->create($actor)) {
            abort(403, 'Unauthorized.');
        }

        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEdit(int $staffId, StaffManagementService $service, StaffPolicy $policy): void
    {
        $actor = $this->actor();
        $target = $service->findStaffForActor($actor, $staffId);

        if (! $policy->update($actor, $target)) {
            abort(403, 'Unauthorized.');
        }

        $this->resetErrorBag();
        $this->flashError = null;
        $this->editingStaffId = $target->id;
        $this->name = (string) $target->name;
        $this->email = (string) $target->email;
        $this->role = (string) ($target->getRoleNames()->first() ?? 'staff');
        $this->status = $target->status?->value ?? UserStatus::Active->value;
        $this->password = '';
        $this->password_confirmation = '';
        $this->showFormModal = true;
    }

    public function openDetail(int $staffId, StaffManagementService $service): void
    {
        $target = $service->findStaffForActor($this->actor(), $staffId);

        $this->detailStaff = [
            'id' => $target->id,
            'name' => $target->name,
            'email' => $target->email,
            'role' => $target->getRoleNames()->first() ?? 'staff',
            'status' => $target->status?->value ?? 'inactive',
            'last_login_at' => $target->last_login_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'Never logged in',
            'created_at' => $target->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—',
        ];
        $this->showDetailModal = true;
    }

    public function saveStaff(StaffManagementService $service, StaffPolicy $policy): void
    {
        $actor = $this->actor();
        $this->email = $service->normalizeEmail($this->email);
        $this->name = trim($this->name);
        $this->flashError = null;

        $allowedRoles = $service->assignableRolesFor($actor);

        if ($this->editingStaffId === null) {
            if (! $policy->create($actor, $this->role)) {
                throw new AuthorizationException('Unauthorized to create staff with this role.');
            }
        } else {
            $target = $service->findStaffForActor($actor, $this->editingStaffId);
            if (! $policy->update($actor, $target, $this->role)) {
                throw new AuthorizationException('Unauthorized to update this staff account.');
            }
        }

        $passwordRules = $this->editingStaffId === null
            ? ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()]
            : ['nullable', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()];

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingStaffId),
            ],
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'status' => ['required', 'string', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
            'password' => $passwordRules,
        ]);

        if ($this->editingStaffId === null) {
            $created = $service->createStaff($actor, $validated);
            $this->flashSuccess = "Staff account [{$created->name}] created successfully.";
        } else {
            $updated = $service->updateStaff($actor, $this->editingStaffId, $validated);
            $this->flashSuccess = "Staff account [{$updated->name}] updated successfully.";
        }

        $this->resetForm();
        $this->showFormModal = false;
    }

    public function confirmStatusChange(int $staffId, string $targetStatus, StaffManagementService $service, StaffPolicy $policy): void
    {
        $statusEnum = UserStatus::tryFrom($targetStatus);
        if ($statusEnum === null) {
            return;
        }

        $actor = $this->actor();
        $target = $service->findStaffForActor($actor, $staffId);

        if (! $policy->changeStatus($actor, $target, $statusEnum)) {
            $this->flashError = 'You cannot perform this status change on the selected account.';

            return;
        }

        $this->flashError = null;
        $this->statusTargetId = $target->id;
        $this->statusTargetName = (string) $target->name;
        $this->statusTargetValue = $statusEnum->value;
        $this->showStatusConfirmModal = true;
    }

    public function executeStatusChange(StaffManagementService $service): void
    {
        if ($this->statusTargetId === null) {
            return;
        }

        $statusEnum = UserStatus::from($this->statusTargetValue);
        $updated = $service->changeStatus($this->actor(), $this->statusTargetId, $statusEnum);

        $this->flashSuccess = "Staff account [{$updated->name}] is now {$statusEnum->value}.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showFormModal = false;
        $this->showDetailModal = false;
        $this->showStatusConfirmModal = false;
        $this->detailStaff = null;
        $this->statusTargetId = null;
        $this->statusTargetName = '';
        $this->statusTargetValue = '';
        $this->resetForm();
    }

    public function render(StaffManagementService $service): View
    {
        $actor = $this->actor();

        return view('livewire.admin.staff.index', [
            'staffMembers' => $service->paginateStaff(
                actor: $actor,
                search: $this->search,
                roleFilter: $this->roleFilter,
                statusFilter: $this->statusFilter,
                perPage: 10,
            ),
            'assignableRoles' => $service->assignableRolesFor($actor),
            'statuses' => UserStatus::cases(),
        ]);
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editingStaffId = null;
        $this->name = '';
        $this->email = '';
        $this->role = 'staff';
        $this->status = UserStatus::Active->value;
        $this->password = '';
        $this->password_confirmation = '';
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
