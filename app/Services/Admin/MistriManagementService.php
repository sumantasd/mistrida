<?php

namespace App\Services\Admin;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\MistriDocument;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
            ->with([
                'mistriProfile' => fn ($q) => $q
                    ->withCount('documents')
                    ->with([
                        'serviceAreas.city:id,name,district,state',
                        'servicePrices.service:id,name,is_active',
                    ]),
            ]);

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
                'mistriProfile.servicePrices.service:id,name,category_id,pricing_type,is_active',
                'mistriProfile.servicePrices.service.category:id,name',
                'mistriProfile.servicePrices.disabledByUser:id,name',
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

    /**
     * Inspect all database-level dependencies (including soft-deleted records).
     *
     * @return array{bookings: int, earnings: int, payouts: int, payments: int, documents: int, other_refs: int, has_history: bool}
     */
    public function inspectMistriDependencies(User $actor, int $userId): array
    {
        $mistri = $this->findMistriForActor($actor, $userId);
        $profileId = $mistri->mistriProfile?->id ?? 0;

        $bookings = 0;
        if (Schema::hasTable('bookings')) {
            if (! Schema::hasColumn('bookings', 'mistri_id')) {
                throw new \RuntimeException('Unsupported bookings schema: missing mistri_id column.');
            }
            $bookings = DB::table('bookings')
                ->where(function ($q) use ($mistri): void {
                    $q->where('mistri_id', $mistri->id);
                    if (Schema::hasColumn('bookings', 'customer_id')) {
                        $q->orWhere('customer_id', $mistri->id);
                    }
                })
                ->count();
        }

        $earnings = 0;
        if (Schema::hasTable('mistri_earnings')) {
            if (! Schema::hasColumn('mistri_earnings', 'mistri_id')) {
                throw new \RuntimeException('Unsupported mistri_earnings schema: missing mistri_id column.');
            }
            $earnings = DB::table('mistri_earnings')->where('mistri_id', $mistri->id)->count();
        }

        $payouts = 0;
        if (Schema::hasTable('mistri_payouts')) {
            if (! Schema::hasColumn('mistri_payouts', 'mistri_id')) {
                throw new \RuntimeException('Unsupported mistri_payouts schema: missing mistri_id column.');
            }
            $payouts = DB::table('mistri_payouts')->where('mistri_id', $mistri->id)->count();
        }

        $payments = 0;
        if (Schema::hasTable('payments') && Schema::hasTable('bookings')) {
            if (! Schema::hasColumn('payments', 'booking_id')) {
                throw new \RuntimeException('Unsupported payments schema: missing booking_id column.');
            }
            $payments = DB::table('payments')
                ->join('bookings', 'payments.booking_id', '=', 'bookings.id')
                ->where(function ($q) use ($mistri): void {
                    $q->where('bookings.mistri_id', $mistri->id);
                    if (Schema::hasColumn('payments', 'mistri_id')) {
                        $q->orWhere('payments.mistri_id', $mistri->id);
                    }
                })
                ->count();
        }

        $documents = 0;
        if ($profileId > 0 && Schema::hasTable('mistri_documents')) {
            if (! Schema::hasColumn('mistri_documents', 'mistri_profile_id')) {
                throw new \RuntimeException('Unsupported mistri_documents schema: missing mistri_profile_id column.');
            }
            $documents = DB::table('mistri_documents')->where('mistri_profile_id', $profileId)->count();
        }

        $otherRefs = 0;
        $protectedUserChecks = [
            ['booking_reassignments', ['from_mistri_id', 'to_mistri_id', 'reassigned_by']],
            ['reviews', ['mistri_id', 'customer_id']],
            ['support_tickets', ['user_id']],
            ['activity_logs', ['actor_id']],
        ];
        foreach ($protectedUserChecks as [$table, $columns]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existingCols = array_values(array_filter($columns, fn (string $c): bool => Schema::hasColumn($table, $c)));
            if ($existingCols === []) {
                continue;
            }
            $otherRefs += DB::table($table)
                ->where(function ($q) use ($existingCols, $mistri): void {
                    foreach ($existingCols as $idx => $col) {
                        $idx === 0
                            ? $q->where($col, $mistri->id)
                            : $q->orWhere($col, $mistri->id);
                    }
                })
                ->count();
        }

        return [
            'bookings' => $bookings,
            'earnings' => $earnings,
            'payouts' => $payouts,
            'payments' => $payments,
            'documents' => $documents,
            'other_refs' => $otherRefs,
            'has_history' => ($bookings + $earnings + $payouts + $payments + $documents + $otherRefs) > 0,
        ];
    }

    /**
     * Safely delete demo/clean Mistri accounts or archive accounts with historical records.
     *
     * @return string 'deleted'|'archived'
     */
    public function safeDeleteOrArchiveMistri(User $actor, int $userId, string $reason): string
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['deleteReason' => 'A deletion/archival reason is required.']);
        }

        if ($actor->id === $userId) {
            throw ValidationException::withMessages(['deleteReason' => 'You cannot delete your own account.']);
        }

        $mistri = $this->findMistriForActor($actor, $userId);
        $deps = $this->inspectMistriDependencies($actor, $userId);

        try {
            return DB::transaction(function () use ($actor, $mistri, $deps, $trimmed): string {
                $profile = $mistri->mistriProfile;

                if ($deps['has_history']) {
                    $mistri->forceFill(['status' => UserStatus::Suspended])->save();
                    if ($profile !== null) {
                        $profile->forceFill([
                            'is_available' => false,
                            'application_status' => PartnerApplicationStatus::Suspended,
                            'kyc_rejection_reason' => Str::limit("[Archived by Admin] {$trimmed}", 500, ''),
                        ])->save();
                        $profile->delete(); // SoftDelete preserves all financial & booking history
                    }
                    $mistri->delete(); // SoftDelete

                    $this->activityLogger->log(
                        action: 'mistri.archived',
                        summary: "Archived Mistri {$mistri->name} (history preserved)",
                        actor: $actor,
                        subject: $mistri,
                        newValues: ['reason' => $trimmed, 'dependencies' => $deps],
                    );

                    return 'archived';
                }

                if ($profile !== null) {
                    $profile->categories()->detach();
                    $profile->skills()->detach();
                    $profile->serviceAreas()->detach();
                    $profile->servicePrices()->delete();
                    $profile->availabilities()->delete();
                    $profile->unavailableDates()->delete();
                    $profile->bankAccount()?->delete();
                    $profile->changeRequests()->delete();
                    $profile->forceDelete();
                }

                $name = $mistri->name;
                $mistri->tokens()->delete();
                $mistri->devices()->delete();
                $mistri->forceDelete();

                $this->activityLogger->log(
                    action: 'mistri.deleted',
                    summary: "Permanently deleted demo/clean Mistri {$name}",
                    actor: $actor,
                    oldValues: ['user_id' => $mistri->id, 'name' => $name],
                    newValues: ['reason' => $trimmed],
                );

                return 'deleted';
            });
        } catch (QueryException $e) {
            $isConstraint = (string) $e->getCode() === '23000'
                || str_contains($e->getMessage(), '1451')
                || str_contains(strtolower($e->getMessage()), 'constraint');

            if ($isConstraint) {
                Log::warning('Mistri permanent deletion blocked by database integrity constraint', [
                    'actor_id' => $actor->id,
                    'mistri_user_id' => $userId,
                    'sql_state' => $e->getCode(),
                    'error' => $e->getMessage(),
                ]);

                throw ValidationException::withMessages([
                    'deleteReason' => 'This Mistri has historical or protected records and cannot be permanently deleted. Please archive the account instead.',
                ]);
            }

            throw $e;
        }
    }

    public function verifySkill(User $actor, int $profileId, int $skillId): void
    {
        $this->authorizeActor($actor);

        $updated = DB::table('mistri_skills')
            ->where('mistri_profile_id', $profileId)
            ->where('skill_id', $skillId)
            ->update([
                'is_verified_claim' => true,
                'verification_status' => 'verified',
                'rejection_reason' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages(['skill' => 'Skill claim not found for this Mistri.']);
        }

        $this->activityLogger->log(
            action: 'mistri.skill_verified',
            summary: "Verified skill #{$skillId} for Mistri profile #{$profileId}",
            actor: $actor,
            newValues: ['mistri_profile_id' => $profileId, 'skill_id' => $skillId],
        );
    }

    public function rejectSkill(User $actor, int $profileId, int $skillId, string $reason): void
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['skillRejectionReason' => 'A skill rejection reason is required.']);
        }

        $updated = DB::table('mistri_skills')
            ->where('mistri_profile_id', $profileId)
            ->where('skill_id', $skillId)
            ->update([
                'is_verified_claim' => false,
                'verification_status' => 'rejected',
                'rejection_reason' => Str::limit($trimmed, 500, ''),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages(['skill' => 'Skill claim not found for this Mistri.']);
        }

        $this->activityLogger->log(
            action: 'mistri.skill_rejected',
            summary: "Rejected skill #{$skillId} for Mistri profile #{$profileId}",
            actor: $actor,
            newValues: ['mistri_profile_id' => $profileId, 'skill_id' => $skillId, 'reason' => $trimmed],
        );
    }

    public function paginateArchivedMistris(
        User $actor,
        string $search = '',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorizeActor($actor);

        $query = User::onlyTrashed()
            ->select(['id', 'name', 'email', 'phone', 'status', 'deleted_at', 'created_at'])
            ->whereHas('roles', fn ($q) => $q->where('name', 'mistri'))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', EnsureActiveAdminUser::ADMIN_ROLES))
            ->with([
                'mistriProfile' => fn ($q) => $q
                    ->withTrashed()
                    ->with(['serviceAreas.city:id,name,district,state', 'verificationLogs' => fn ($l) => $l->latest('id')->limit(1)]),
            ]);

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $query->where(function ($q) use ($trimmed): void {
                $q->where('name', 'like', '%'.$trimmed.'%')
                    ->orWhere('phone', 'like', '%'.$trimmed.'%')
                    ->orWhere('email', 'like', '%'.$trimmed.'%')
                    ->orWhereHas('mistriProfile', fn ($m) => $m->withTrashed()->where('provider_code', 'like', '%'.$trimmed.'%'));
            });
        }

        $paginator = $query->orderByDesc('deleted_at')->paginate($perPage);

        $paginator->getCollection()->each(function (User $mistri): void {
            $profile = $mistri->mistriProfile;
            $reason = $profile?->kyc_rejection_reason ?? '';
            if (str_starts_with($reason, '[Archived by Admin] ')) {
                $reason = substr($reason, strlen('[Archived by Admin] '));
            }
            if ($reason === '' && Schema::hasTable('activity_logs')) {
                $log = ActivityLog::query()
                    ->where('subject_type', User::class)
                    ->where('subject_id', $mistri->id)
                    ->where('action', 'mistri.archived')
                    ->latest('id')
                    ->first();
                $reason = (string) ($log?->new_values['reason'] ?? '—');
            }

            $bookingCount = Schema::hasTable('bookings')
                ? DB::table('bookings')->where('mistri_id', $mistri->id)->count()
                : 0;
            $earningsTotal = Schema::hasTable('mistri_earnings')
                ? (float) DB::table('mistri_earnings')->where('mistri_id', $mistri->id)->sum('net_amount')
                : 0.0;
            $payoutsTotal = Schema::hasTable('mistri_payouts')
                ? (float) DB::table('mistri_payouts')->where('mistri_id', $mistri->id)->where('status', 'processed')->sum('amount')
                : 0.0;

            $mistri->setAttribute('archive_reason', $reason !== '' ? $reason : '—');
            $mistri->setAttribute('booking_count', $bookingCount);
            $mistri->setAttribute('earnings_total', $earningsTotal);
            $mistri->setAttribute('payouts_total', $payoutsTotal);
        });

        return $paginator;
    }

    /**
     * @return array<string, mixed>
     */
    public function findArchivedMistriForActor(User $actor, int $userId): array
    {
        $this->authorizeActor($actor);

        $mistri = User::onlyTrashed()
            ->select(['id', 'name', 'email', 'phone', 'status', 'deleted_at', 'created_at'])
            ->with([
                'mistriProfile' => fn ($q) => $q
                    ->withTrashed()
                    ->with([
                        'verifiedBy:id,name',
                        'documents.reviewer:id,name',
                        'verificationLogs.actor:id,name',
                        'categories:id,name',
                        'skills.category:id,name',
                        'servicePrices.service:id,name',
                        'serviceAreas.city:id,name,district,state',
                        'availabilities',
                        'bankAccount:id,mistri_profile_id,account_holder_name,bank_name,account_number_masked,ifsc_code,account_type,upi_id,is_verified',
                    ]),
                'roles:id,name',
            ])
            ->findOrFail($userId);

        if (! $mistri->hasRole('mistri') || $mistri->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
            throw new AuthorizationException('Target user is not an archived Mistri account.');
        }

        $bookings = Schema::hasTable('bookings')
            ? DB::table('bookings')->where('mistri_id', $mistri->id)->orderByDesc('id')->get()
            : collect();

        $earnings = Schema::hasTable('mistri_earnings')
            ? DB::table('mistri_earnings')->where('mistri_id', $mistri->id)->orderByDesc('id')->get()
            : collect();

        $payouts = Schema::hasTable('mistri_payouts')
            ? DB::table('mistri_payouts')->where('mistri_id', $mistri->id)->orderByDesc('id')->get()
            : collect();

        $payments = Schema::hasTable('payments') && Schema::hasTable('bookings')
            ? DB::table('payments')
                ->join('bookings', 'payments.booking_id', '=', 'bookings.id')
                ->where('bookings.mistri_id', $mistri->id)
                ->select('payments.*', 'bookings.booking_number')
                ->orderByDesc('payments.id')
                ->get()
            : collect();

        $auditLogs = Schema::hasTable('activity_logs')
            ? ActivityLog::query()
                ->with('actor:id,name')
                ->where('subject_type', User::class)
                ->where('subject_id', $mistri->id)
                ->whereIn('action', ['mistri.archived', 'mistri.restored'])
                ->orderByDesc('id')
                ->get()
            : collect();

        $reason = (string) ($mistri->mistriProfile?->kyc_rejection_reason ?? '');
        if (str_starts_with($reason, '[Archived by Admin] ')) {
            $reason = substr($reason, strlen('[Archived by Admin] '));
        }

        return [
            'mistri' => $mistri,
            'archive_reason' => $reason !== '' ? $reason : '—',
            'bookings' => $bookings,
            'earnings' => $earnings,
            'payouts' => $payouts,
            'payments' => $payments,
            'audit_logs' => $auditLogs,
        ];
    }

    public function restoreArchivedMistri(User $actor, int $userId, string $reason = ''): User
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason) !== '' ? trim($reason) : 'Restored by Admin for re-verification';

        return DB::transaction(function () use ($actor, $userId, $trimmed): User {
            $mistri = User::withTrashed()
                ->with('roles:id,name')
                ->lockForUpdate()
                ->findOrFail($userId);

            if (! $mistri->hasRole('mistri') || $mistri->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
                throw new AuthorizationException('Target user is not a manageable Mistri account.');
            }

            if (! $mistri->trashed()) {
                throw ValidationException::withMessages([
                    'restore' => 'This Mistri account is not archived or has already been restored.',
                ]);
            }

            $mistri->restore();
            $mistri->forceFill(['status' => UserStatus::Active])->save();

            $profile = MistriProfile::withTrashed()
                ->where('user_id', $mistri->id)
                ->lockForUpdate()
                ->first();

            if ($profile !== null) {
                if ($profile->trashed()) {
                    $profile->restore();
                }
                $profile->forceFill([
                    'is_available' => false,
                    'verification_status' => MistriVerificationStatus::Pending,
                    'application_status' => PartnerApplicationStatus::PendingReview,
                    'kyc_rejection_reason' => null,
                ])->save();
            }

            $this->activityLogger->log(
                action: 'mistri.restored',
                summary: "Restored archived Mistri {$mistri->name} (pending re-verification)",
                actor: $actor,
                subject: $mistri,
                newValues: [
                    'reason' => Str::limit($trimmed, 300, ''),
                    'is_available' => false,
                    'verification_status' => MistriVerificationStatus::Pending->value,
                    'application_status' => PartnerApplicationStatus::PendingReview->value,
                ],
            );

            return $mistri->fresh('mistriProfile');
        });
    }

    public function disablePartnerService(User $actor, int $userId, int $serviceId, string $reason): \App\Models\MistriServicePrice
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if (mb_strlen($trimmed) < 3) {
            throw ValidationException::withMessages([
                'reason' => 'Please provide a reason (min 3 characters) to disable this service.',
            ]);
        }

        return DB::transaction(function () use ($actor, $userId, $serviceId, $trimmed): \App\Models\MistriServicePrice {
            $mistri = $this->findMistriForActor($actor, $userId);
            $profile = $mistri->mistriProfile;
            if (! $profile) {
                throw ValidationException::withMessages(['service' => 'Mistri profile not found.']);
            }

            $record = \App\Models\MistriServicePrice::query()
                ->with('service:id,name')
                ->where('mistri_profile_id', $profile->id)
                ->where('service_id', $serviceId)
                ->lockForUpdate()
                ->firstOrFail();

            $oldStatus = $record->effectiveStatus();
            $record->forceFill([
                'is_active' => false,
                'status' => \App\Models\MistriServicePrice::STATUS_DISABLED,
                'status_reason' => Str::limit($trimmed, 300, ''),
                'disabled_at' => now(),
                'disabled_by' => $actor->id,
            ])->save();

            $serviceName = $record->service?->name ?? "Service #{$serviceId}";
            $this->activityLogger->log(
                action: 'partner.service_disabled',
                summary: "Disabled service [{$serviceName}] for Mistri {$profile->provider_code}",
                actor: $actor,
                subject: $record,
                oldValues: ['status' => $oldStatus, 'is_active' => true],
                newValues: [
                    'partner_id' => $mistri->id,
                    'mistri_profile_id' => $profile->id,
                    'service_id' => $serviceId,
                    'service_name' => $serviceName,
                    'admin_id' => $actor->id,
                    'status' => \App\Models\MistriServicePrice::STATUS_DISABLED,
                    'reason' => Str::limit($trimmed, 300, ''),
                    'timestamp' => now()->toIso8601String(),
                ],
            );

            return $record->fresh(['service.category', 'disabledByUser']);
        });
    }

    public function enablePartnerService(User $actor, int $userId, int $serviceId, ?string $reason = null): \App\Models\MistriServicePrice
    {
        $this->authorizeActor($actor);
        $trimmed = trim((string) $reason);

        return DB::transaction(function () use ($actor, $userId, $serviceId, $trimmed): \App\Models\MistriServicePrice {
            $mistri = $this->findMistriForActor($actor, $userId);
            $profile = $mistri->mistriProfile;
            if (! $profile) {
                throw ValidationException::withMessages(['service' => 'Mistri profile not found.']);
            }

            $record = \App\Models\MistriServicePrice::query()
                ->with('service:id,name')
                ->where('mistri_profile_id', $profile->id)
                ->where('service_id', $serviceId)
                ->lockForUpdate()
                ->firstOrFail();

            $oldStatus = $record->effectiveStatus();
            $record->forceFill([
                'is_active' => true,
                'status' => \App\Models\MistriServicePrice::STATUS_APPROVED,
                'status_reason' => $trimmed !== '' ? Str::limit($trimmed, 300, '') : null,
                'disabled_at' => null,
                'disabled_by' => null,
            ])->save();

            $serviceName = $record->service?->name ?? "Service #{$serviceId}";
            $this->activityLogger->log(
                action: 'partner.service_enabled',
                summary: "Enabled service [{$serviceName}] for Mistri {$profile->provider_code}",
                actor: $actor,
                subject: $record,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'partner_id' => $mistri->id,
                    'mistri_profile_id' => $profile->id,
                    'service_id' => $serviceId,
                    'service_name' => $serviceName,
                    'admin_id' => $actor->id,
                    'status' => \App\Models\MistriServicePrice::STATUS_APPROVED,
                    'reason' => $trimmed !== '' ? Str::limit($trimmed, 300, '') : 'Re-enabled by Admin',
                    'timestamp' => now()->toIso8601String(),
                ],
            );

            return $record->fresh(['service.category', 'disabledByUser']);
        });
    }

    public function removePartnerService(User $actor, int $userId, int $serviceId, string $reason): \App\Models\MistriServicePrice
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if (mb_strlen($trimmed) < 3) {
            throw ValidationException::withMessages([
                'reason' => 'Please provide a reason (min 3 characters) to remove this service.',
            ]);
        }

        return DB::transaction(function () use ($actor, $userId, $serviceId, $trimmed): \App\Models\MistriServicePrice {
            $mistri = $this->findMistriForActor($actor, $userId);
            $profile = $mistri->mistriProfile;
            if (! $profile) {
                throw ValidationException::withMessages(['service' => 'Mistri profile not found.']);
            }

            $record = \App\Models\MistriServicePrice::query()
                ->with('service:id,name')
                ->where('mistri_profile_id', $profile->id)
                ->where('service_id', $serviceId)
                ->lockForUpdate()
                ->firstOrFail();

            $oldStatus = $record->effectiveStatus();
            $record->forceFill([
                'is_active' => false,
                'status' => \App\Models\MistriServicePrice::STATUS_REMOVED,
                'status_reason' => Str::limit($trimmed, 300, ''),
                'disabled_at' => now(),
                'disabled_by' => $actor->id,
            ])->save();

            $serviceName = $record->service?->name ?? "Service #{$serviceId}";
            $this->activityLogger->log(
                action: 'partner.service_removed',
                summary: "Removed service [{$serviceName}] from Mistri {$profile->provider_code}",
                actor: $actor,
                subject: $record,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'partner_id' => $mistri->id,
                    'mistri_profile_id' => $profile->id,
                    'service_id' => $serviceId,
                    'service_name' => $serviceName,
                    'admin_id' => $actor->id,
                    'status' => \App\Models\MistriServicePrice::STATUS_REMOVED,
                    'reason' => Str::limit($trimmed, 300, ''),
                    'timestamp' => now()->toIso8601String(),
                ],
            );

            return $record->fresh(['service.category', 'disabledByUser']);
        });
    }
}
