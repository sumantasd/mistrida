<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\User;
use App\Policies\StaffPolicy;
use App\Services\Auth\AuthAuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class StaffManagementService
{
    public function __construct(
        private readonly StaffPolicy $policy,
        private readonly ActivityLogger $activityLogger,
        private readonly AuthAuditService $auditService,
    ) {}

    /**
     * @return list<string>
     */
    public function assignableRolesFor(User $actor): array
    {
        if ($actor->hasRole('super_admin')) {
            return ['super_admin', 'admin', 'staff'];
        }

        return ['admin', 'staff'];
    }

    public function paginateStaff(
        User $actor,
        string $search = '',
        string $roleFilter = '',
        string $statusFilter = '',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorize($this->policy->viewAny($actor));

        $query = User::query()
            ->select(['id', 'name', 'email', 'status', 'last_login_at', 'created_at'])
            ->whereHas('roles', fn ($q) => $q->whereIn('name', EnsureActiveAdminUser::ADMIN_ROLES))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))
            ->with(['roles:id,name']);

        if (! $actor->hasRole('super_admin')) {
            $query->whereDoesntHave('roles', fn ($q) => $q->where('name', 'super_admin'));
        }

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $query->where(function ($q) use ($trimmedSearch): void {
                $q->where('name', 'like', '%'.$trimmedSearch.'%')
                    ->orWhere('email', 'like', '%'.$trimmedSearch.'%');
            });
        }

        if ($roleFilter !== '' && in_array($roleFilter, $this->assignableRolesFor($actor), true)) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $roleFilter));
        }

        $statusEnum = UserStatus::tryFrom($statusFilter);
        if ($statusEnum !== null) {
            $query->where('status', $statusEnum->value);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findStaffForActor(User $actor, int $targetId): User
    {
        $target = User::query()
            ->select(['id', 'name', 'email', 'status', 'last_login_at', 'created_at'])
            ->with(['roles:id,name'])
            ->findOrFail($targetId);

        $this->authorize($this->policy->view($actor, $target));

        return $target;
    }

    /**
     * @param  array{name: string, email: string, password: string, role: string, status: string}  $data
     */
    public function createStaff(User $actor, array $data): User
    {
        $role = (string) ($data['role'] ?? '');
        $status = UserStatus::from((string) ($data['status'] ?? UserStatus::Active->value));
        $email = $this->normalizeEmail((string) $data['email']);
        $name = trim((string) $data['name']);

        $this->authorize($this->policy->create($actor, $role));

        return DB::transaction(function () use ($actor, $name, $email, $data, $role, $status): User {
            Role::firstOrCreate([
                'name' => $role,
                'guard_name' => 'web',
            ]);

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => (string) $data['password'],
                'status' => $status,
            ]);

            $user->syncRoles([$role]);
            $user->refresh();
            $user->load('roles:id,name');

            $this->activityLogger->log(
                action: 'staff.created',
                summary: "Created staff account ({$role})",
                actor: $actor,
                subject: $user,
                newValues: [
                    'name' => $user->name,
                    'email_masked' => $this->auditService->maskIdentifier($user->email ?? ''),
                    'status' => $user->status?->value,
                    'roles' => [$role],
                ],
            );

            return $user;
        });
    }

    /**
     * @param  array{name: string, email: string, password?: ?string, role: string, status: string}  $data
     */
    public function updateStaff(User $actor, int $targetId, array $data): User
    {
        $newRole = (string) ($data['role'] ?? '');
        $newStatus = UserStatus::from((string) ($data['status'] ?? UserStatus::Active->value));
        $newEmail = $this->normalizeEmail((string) $data['email']);
        $newName = trim((string) $data['name']);
        $newPassword = isset($data['password']) && is_string($data['password']) && $data['password'] !== ''
            ? $data['password']
            : null;

        return DB::transaction(function () use ($actor, $targetId, $newName, $newEmail, $newPassword, $newRole, $newStatus): User {
            $target = User::query()->lockForUpdate()->findOrFail($targetId);
            $target->load('roles:id,name');

            $this->authorize($this->policy->update($actor, $target, $newRole));

            $oldRoles = $target->getRoleNames()->values()->all();
            $oldStatus = $target->status;
            $oldName = $target->name;
            $oldEmail = $target->email;

            $this->guardSelfLockout($actor, $target, $newRole, $newStatus);
            $this->guardLastActiveSuperAdmin($target, $newRole, $newStatus);

            Role::firstOrCreate([
                'name' => $newRole,
                'guard_name' => 'web',
            ]);

            $updates = [
                'name' => $newName,
                'email' => $newEmail,
                'status' => $newStatus,
            ];

            if ($newPassword !== null) {
                $updates['password'] = $newPassword;
            }

            $target->forceFill($updates)->save();
            $target->syncRoles([$newRole]);
            $target->refresh();
            $target->load('roles:id,name');

            if ($newStatus !== UserStatus::Active) {
                $this->invalidateDatabaseSessions($target);
            }

            $this->activityLogger->log(
                action: 'staff.updated',
                summary: 'Updated staff account',
                actor: $actor,
                subject: $target,
                oldValues: [
                    'name' => $oldName,
                    'email_masked' => $this->auditService->maskIdentifier($oldEmail ?? ''),
                    'status' => $oldStatus?->value,
                    'roles' => $oldRoles,
                ],
                newValues: [
                    'name' => $target->name,
                    'email_masked' => $this->auditService->maskIdentifier($target->email ?? ''),
                    'status' => $target->status?->value,
                    'roles' => [$newRole],
                ],
            );

            return $target;
        });
    }

    public function changeStatus(User $actor, int $targetId, UserStatus $newStatus): User
    {
        return DB::transaction(function () use ($actor, $targetId, $newStatus): User {
            $target = User::query()->lockForUpdate()->findOrFail($targetId);
            $target->load('roles:id,name');

            $this->authorize($this->policy->changeStatus($actor, $target, $newStatus));

            $oldStatus = $target->status;
            $currentRole = $target->getRoleNames()->first() ?? 'staff';

            $this->guardLastActiveSuperAdmin($target, $currentRole, $newStatus);

            if ($oldStatus !== $newStatus) {
                $target->forceFill(['status' => $newStatus])->save();
            }

            if ($newStatus !== UserStatus::Active) {
                $this->invalidateDatabaseSessions($target);
            }

            $target->refresh();
            $target->load('roles:id,name');

            $this->activityLogger->log(
                action: 'staff.status_changed',
                summary: "Changed staff status to {$newStatus->value}",
                actor: $actor,
                subject: $target,
                oldValues: ['status' => $oldStatus?->value],
                newValues: ['status' => $target->status?->value],
            );

            return $target;
        });
    }

    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function guardSelfLockout(User $actor, User $target, string $newRole, UserStatus $newStatus): void
    {
        if ($actor->id !== $target->id) {
            return;
        }

        if ($newStatus !== UserStatus::Active) {
            throw ValidationException::withMessages([
                'status' => 'You cannot deactivate or suspend your own active account.',
            ]);
        }

        $roleModel = Role::query()->where('name', $newRole)->where('guard_name', 'web')->first();
        if ($roleModel === null || ! $roleModel->hasPermissionTo('users.manage')) {
            throw ValidationException::withMessages([
                'role' => 'You cannot demote your own account to a role without staff management access.',
            ]);
        }
    }

    private function guardLastActiveSuperAdmin(User $target, string $newRole, UserStatus $newStatus): void
    {
        $wasSuperAdmin = $target->hasRole('super_admin');
        $wasActive = $target->status === UserStatus::Active;

        if (! $wasSuperAdmin || ! $wasActive) {
            return;
        }

        $remainsActiveSuperAdmin = $newRole === 'super_admin' && $newStatus === UserStatus::Active;
        if ($remainsActiveSuperAdmin) {
            return;
        }

        $activeSuperAdminCount = User::query()
            ->where('status', UserStatus::Active->value)
            ->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))
            ->lockForUpdate()
            ->count();

        if ($activeSuperAdminCount <= 1) {
            throw ValidationException::withMessages([
                'role' => 'The last active Super Admin account cannot be demoted, deactivated, or suspended.',
            ]);
        }
    }

    private function invalidateDatabaseSessions(User $target): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $target->id)->delete();
        }
    }

    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }
}
