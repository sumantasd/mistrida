<?php

namespace App\Services\Admin;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\MistriProfile;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MistriManagementService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly AuthAuditService $auditService,
    ) {}

    public function authorizeActor(User $actor): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || ! $actor->can('mistris.manage')
        ) {
            throw new AuthorizationException('Unauthorized to manage Mistris.');
        }
    }

    public function paginateMistris(
        User $actor,
        string $search = '',
        string $verificationFilter = '',
        string $statusFilter = '',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorizeActor($actor);

        $query = User::query()
            ->select(['id', 'name', 'email', 'phone', 'status', 'last_login_at', 'created_at'])
            ->whereHas('roles', fn ($q) => $q->where('name', 'mistri'))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', EnsureActiveAdminUser::ADMIN_ROLES))
            ->with(['mistriProfile' => fn ($q) => $q->withCount('documents')]);

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $query->where(function ($q) use ($trimmed): void {
                $q->where('name', 'like', '%'.$trimmed.'%')
                    ->orWhere('phone', 'like', '%'.$trimmed.'%')
                    ->orWhere('email', 'like', '%'.$trimmed.'%')
                    ->orWhereHas('mistriProfile', fn ($m) => $m->where('provider_code', 'like', '%'.$trimmed.'%'));
            });
        }

        $verificationEnum = MistriVerificationStatus::tryFrom($verificationFilter);
        if ($verificationEnum !== null) {
            $query->whereHas('mistriProfile', fn ($m) => $m->where('verification_status', $verificationEnum->value));
        }

        $statusEnum = UserStatus::tryFrom($statusFilter);
        if ($statusEnum !== null) {
            $query->where('status', $statusEnum->value);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findMistriForActor(User $actor, int $userId): User
    {
        $this->authorizeActor($actor);

        $mistri = User::query()
            ->select(['id', 'name', 'email', 'phone', 'status', 'phone_verified_at', 'email_verified_at', 'last_login_at', 'created_at'])
            ->with([
                'mistriProfile.verifiedBy:id,name',
                'mistriProfile.documents.reviewer:id,name',
                'mistriProfile.verificationLogs.actor:id,name',
                'mistriProfile.categories:id,name',
                'mistriProfile.skills.category:id,name',
                'mistriProfile.availabilities',
                'mistriProfile.unavailableDates',
                'mistriProfile.serviceAreas.city:id,name,state',
                'roles:id,name',
            ])
            ->withCount('devices')
            ->findOrFail($userId);

        if (! $mistri->hasRole('mistri') || $mistri->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
            throw new AuthorizationException('Target user is not a manageable Mistri account.');
        }

        return $mistri;
    }

    /**
     * @param  array{name: string, email?: ?string, bio?: ?string, experience_years?: int|string, service_area_summary?: ?string, is_available?: bool}  $data
     */
    public function updateMistri(User $actor, int $userId, array $data): User
    {
        $this->authorizeActor($actor);

        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? mb_strtolower(trim((string) $data['email']))
            : null;

        return DB::transaction(function () use ($actor, $userId, $data, $email): User {
            $mistri = User::query()->lockForUpdate()->findOrFail($userId);
            if (! $mistri->hasRole('mistri') || $mistri->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
                throw new AuthorizationException('Target user is not a manageable Mistri account.');
            }

            $profile = MistriProfile::query()->where('user_id', $mistri->id)->lockForUpdate()->firstOrFail();

            $oldName = $mistri->name;
            $oldExperience = $profile->experience_years;
            $oldArea = $profile->service_area_summary;

            $mistri->forceFill([
                'name' => trim((string) $data['name']),
                'email' => $email,
            ])->save();

            // Unverified or inactive/suspended Mistris can never be marked available to accept jobs
            $requestedAvailable = (bool) ($data['is_available'] ?? false);
            $effectiveAvailable = $requestedAvailable
                && $profile->isVerified()
                && $mistri->status === UserStatus::Active;

            $profile->forceFill([
                'bio' => isset($data['bio']) && trim((string) $data['bio']) !== '' ? trim((string) $data['bio']) : null,
                'experience_years' => max(0, (int) ($data['experience_years'] ?? 0)),
                'service_area_summary' => isset($data['service_area_summary']) && trim((string) $data['service_area_summary']) !== ''
                    ? trim((string) $data['service_area_summary'])
                    : null,
                'is_available' => $effectiveAvailable,
            ])->save();

            $mistri->refresh()->load('mistriProfile');

            $this->activityLogger->log(
                action: 'mistri.updated',
                summary: "Updated Mistri profile ({$profile->provider_code})",
                actor: $actor,
                subject: $mistri,
                oldValues: [
                    'name' => $oldName,
                    'experience_years' => $oldExperience,
                    'service_area_summary' => $oldArea,
                ],
                newValues: [
                    'name' => $mistri->name,
                    'experience_years' => $profile->experience_years,
                    'service_area_summary' => $profile->service_area_summary,
                    'is_available' => $profile->is_available,
                ],
            );

            return $mistri;
        });
    }

    public function changeAccountStatus(User $actor, int $userId, UserStatus $newStatus): User
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $userId, $newStatus): User {
            $mistri = User::query()->lockForUpdate()->findOrFail($userId);
            if (! $mistri->hasRole('mistri') || $mistri->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
                throw new AuthorizationException('Target user is not a manageable Mistri account.');
            }

            $oldStatus = $mistri->status;
            if ($oldStatus !== $newStatus) {
                $mistri->forceFill(['status' => $newStatus])->save();
            }

            $profile = MistriProfile::query()->where('user_id', $mistri->id)->lockForUpdate()->first();
            if ($profile !== null && $newStatus !== UserStatus::Active) {
                $profile->forceFill(['is_available' => false])->save();
            }

            if ($newStatus !== UserStatus::Active) {
                $mistri->tokens()->delete();
                if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $mistri->id)->delete();
                }
            }

            $mistri->refresh()->load('mistriProfile');

            $this->activityLogger->log(
                action: 'mistri.status_changed',
                summary: "Changed Mistri account status to {$newStatus->value}",
                actor: $actor,
                subject: $mistri,
                oldValues: ['status' => $oldStatus?->value],
                newValues: ['status' => $mistri->status?->value],
            );

            return $mistri;
        });
    }

    /**
     * @return array{available: bool, items: list<array<string, mixed>>}
     */
    public function getBookingSummary(User $mistri): array
    {
        if (! Schema::hasTable('bookings')) {
            return [
                'available' => false,
                'items' => [],
            ];
        }

        $rows = DB::table('bookings')
            ->where('mistri_id', $mistri->id)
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
