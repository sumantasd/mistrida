<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class CustomerManagementService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly AuthAuditService $auditService,
    ) {}

    public function authorizeActor(User $actor): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || ! $actor->can('customers.manage')
        ) {
            throw new AuthorizationException('Unauthorized to manage customers.');
        }
    }

    public function paginateCustomers(
        User $actor,
        string $search = '',
        string $statusFilter = '',
        string $dateFrom = '',
        string $dateTo = '',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorizeActor($actor);

        $query = User::query()
            ->select(['id', 'name', 'email', 'phone', 'status', 'last_login_at', 'created_at'])
            ->whereHas('roles', fn ($q) => $q->where('name', 'customer'))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', EnsureActiveAdminUser::ADMIN_ROLES))
            ->with(['customerProfile:id,user_id,alternate_phone,gender,dob,notes'])
            ->withCount('devices');

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $query->where(function ($q) use ($trimmed): void {
                $q->where('name', 'like', '%'.$trimmed.'%')
                    ->orWhere('phone', 'like', '%'.$trimmed.'%')
                    ->orWhere('email', 'like', '%'.$trimmed.'%');
            });
        }

        $statusEnum = UserStatus::tryFrom($statusFilter);
        if ($statusEnum !== null) {
            $query->where('status', $statusEnum->value);
        }

        if ($dateFrom !== '') {
            $fromUtc = CarbonImmutable::parse($dateFrom, self::TIMEZONE)->startOfDay()->utc();
            $query->where('created_at', '>=', $fromUtc);
        }

        if ($dateTo !== '') {
            $toUtc = CarbonImmutable::parse($dateTo, self::TIMEZONE)->endOfDay()->utc();
            $query->where('created_at', '<=', $toUtc);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findCustomerForActor(User $actor, int $userId): User
    {
        $this->authorizeActor($actor);

        $customer = User::query()
            ->select(['id', 'name', 'email', 'phone', 'status', 'phone_verified_at', 'email_verified_at', 'last_login_at', 'created_at'])
            ->with(['customerProfile', 'roles:id,name'])
            ->withCount('devices')
            ->findOrFail($userId);

        if (! $customer->hasRole('customer') || $customer->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
            throw new AuthorizationException('Target user is not a manageable customer account.');
        }

        return $customer;
    }

    /**
     * @param  array{name: string, phone: string, email?: ?string, alternate_phone?: ?string, gender?: ?string, dob?: ?string, notes?: ?string, status?: ?string}  $data
     */
    public function createCustomer(User $actor, array $data): User
    {
        $this->authorizeActor($actor);

        $normalizedPhone = PhoneNumber::normalize((string) $data['phone']);
        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Please provide a valid phone number.',
            ]);
        }

        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? mb_strtolower(trim((string) $data['email']))
            : null;

        $status = UserStatus::tryFrom((string) ($data['status'] ?? 'active')) ?? UserStatus::Active;

        return DB::transaction(function () use ($actor, $data, $normalizedPhone, $email, $status): User {
            Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

            $user = User::create([
                'name' => trim((string) $data['name']),
                'phone' => $normalizedPhone,
                'email' => $email,
                'status' => $status,
            ]);

            $user->assignRole('customer');

            CustomerProfile::create([
                'user_id' => $user->id,
                'alternate_phone' => isset($data['alternate_phone']) && trim((string) $data['alternate_phone']) !== ''
                    ? trim((string) $data['alternate_phone'])
                    : null,
                'gender' => isset($data['gender']) && trim((string) $data['gender']) !== ''
                    ? trim((string) $data['gender'])
                    : null,
                'dob' => isset($data['dob']) && trim((string) $data['dob']) !== ''
                    ? $data['dob']
                    : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
            ]);

            $user->refresh()->load('customerProfile');

            $this->activityLogger->log(
                action: 'customer.created',
                summary: 'Created customer account',
                actor: $actor,
                subject: $user,
                newValues: [
                    'name' => $user->name,
                    'phone_masked' => $this->auditService->maskIdentifier($user->phone ?? ''),
                    'status' => $user->status?->value,
                ],
            );

            return $user;
        });
    }

    /**
     * @param  array{name: string, email?: ?string, alternate_phone?: ?string, gender?: ?string, dob?: ?string, notes?: ?string}  $data
     */
    public function updateCustomer(User $actor, int $userId, array $data): User
    {
        $this->authorizeActor($actor);

        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? mb_strtolower(trim((string) $data['email']))
            : null;

        return DB::transaction(function () use ($actor, $userId, $data, $email): User {
            $customer = User::query()->lockForUpdate()->findOrFail($userId);
            if (! $customer->hasRole('customer') || $customer->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
                throw new AuthorizationException('Target user is not a manageable customer account.');
            }

            $oldName = $customer->name;
            $oldEmail = $customer->email;

            $customer->forceFill([
                'name' => trim((string) $data['name']),
                'email' => $email,
            ])->save();

            $profile = CustomerProfile::firstOrCreate(['user_id' => $customer->id]);
            $profile->forceFill([
                'alternate_phone' => isset($data['alternate_phone']) && trim((string) $data['alternate_phone']) !== ''
                    ? trim((string) $data['alternate_phone'])
                    : null,
                'gender' => isset($data['gender']) && trim((string) $data['gender']) !== ''
                    ? trim((string) $data['gender'])
                    : null,
                'dob' => isset($data['dob']) && trim((string) $data['dob']) !== ''
                    ? $data['dob']
                    : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
            ])->save();

            $customer->refresh()->load('customerProfile');

            $this->activityLogger->log(
                action: 'customer.updated',
                summary: 'Updated customer profile',
                actor: $actor,
                subject: $customer,
                oldValues: [
                    'name' => $oldName,
                    'email_masked' => $oldEmail ? $this->auditService->maskIdentifier($oldEmail) : null,
                ],
                newValues: [
                    'name' => $customer->name,
                    'email_masked' => $customer->email ? $this->auditService->maskIdentifier($customer->email) : null,
                ],
            );

            return $customer;
        });
    }

    public function changeStatus(User $actor, int $userId, UserStatus $newStatus): User
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $userId, $newStatus): User {
            $customer = User::query()->lockForUpdate()->findOrFail($userId);
            if (! $customer->hasRole('customer') || $customer->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
                throw new AuthorizationException('Target user is not a manageable customer account.');
            }

            $oldStatus = $customer->status;
            if ($oldStatus !== $newStatus) {
                $customer->forceFill(['status' => $newStatus])->save();
            }

            if ($newStatus !== UserStatus::Active) {
                $customer->tokens()->delete();
                if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $customer->id)->delete();
                }
            }

            $customer->refresh()->load('customerProfile');

            $this->activityLogger->log(
                action: 'customer.status_changed',
                summary: "Changed customer status to {$newStatus->value}",
                actor: $actor,
                subject: $customer,
                oldValues: ['status' => $oldStatus?->value],
                newValues: ['status' => $customer->status?->value],
            );

            return $customer;
        });
    }

    /**
     * @return array{available: bool, items: list<array<string, mixed>>}
     */
    public function getBookingHistory(User $customer): array
    {
        if (! Schema::hasTable('bookings')) {
            return [
                'available' => false,
                'items' => [],
            ];
        }

        $rows = DB::table('bookings')
            ->where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        return [
            'available' => true,
            'items' => $rows,
        ];
    }
}
