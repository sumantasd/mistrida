<?php

namespace App\Services\Admin;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\MistriBankAccount;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\MistriVerificationLog;
use App\Models\User;
use App\Notifications\PartnerApplicationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KycManagementService
{
    public const ALLOWED_DOCUMENT_TYPES = [
        'nid_front',
        'nid_back',
        'aadhaar',
        'pan',
        'trade_license',
        'certificate',
        'profile_photo',
    ];

    public const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'application/pdf',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function authorizeActor(User $actor): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || ! $actor->can('mistris.verify')
        ) {
            throw new AuthorizationException('Unauthorized to verify Mistri KYC applications.');
        }
    }

    public function paginateApplications(
        User $actor,
        string $search = '',
        string $statusFilter = '',
        int $perPage = 10,
        string $applicationFilter = '',
    ): LengthAwarePaginator {
        $this->authorizeActor($actor);

        $query = MistriProfile::query()
            ->with([
                'user:id,name,phone,email,status',
                'verifiedBy:id,name',
                'bankAccount:id,mistri_profile_id,bank_name,account_number_masked,is_verified',
                'servicePrices.service:id,name,is_active',
            ])
            ->withCount('documents');

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $query->where(function ($q) use ($trimmed): void {
                $q->where('provider_code', 'like', '%'.$trimmed.'%')
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$trimmed.'%')
                        ->orWhere('phone', 'like', '%'.$trimmed.'%'));
            });
        }

        $statusEnum = MistriVerificationStatus::tryFrom($statusFilter);
        if ($statusEnum !== null) {
            $query->where('verification_status', $statusEnum->value);
        }

        if ($applicationFilter === 'incomplete') {
            $query->whereIn('application_status', [
                PartnerApplicationStatus::Draft->value,
                PartnerApplicationStatus::ProfileIncomplete->value,
            ]);
        } else {
            $appEnum = PartnerApplicationStatus::tryFrom($applicationFilter);
            if ($appEnum !== null) {
                $query->where('application_status', $appEnum->value);
            }
        }

        return $query
            ->orderByRaw("CASE WHEN verification_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findProfileForVerification(User $actor, int $profileId): MistriProfile
    {
        $this->authorizeActor($actor);

        return MistriProfile::query()
            ->with([
                'user:id,name,phone,email,avatar_path,status,created_at',
                'verifiedBy:id,name',
                'documents.reviewer:id,name',
                'verificationLogs.actor:id,name',
                'categories:id,name',
                'skills:id,name,service_category_id',
                'servicePrices.service:id,name,category_id,pricing_type,base_price,is_active',
                'servicePrices.service.category:id,name',
                'serviceAreas.city:id,name,state',
                'availabilities',
                'bankAccount:id,mistri_profile_id,account_holder_name,bank_name,account_number_masked,ifsc_code,account_type,upi_id,is_verified,updated_at',
            ])
            ->findOrFail($profileId);
    }

    public function authorizeAdminOrOwner(User $actor, int $profileId): void
    {
        if ($actor->status !== UserStatus::Active) {
            throw new AuthorizationException('Inactive user cannot access KYC documents.');
        }

        if ($actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES) && $actor->can('mistris.verify')) {
            return;
        }

        if ($actor->hasRole('mistri') && MistriProfile::query()->whereKey($profileId)->where('user_id', $actor->id)->exists()) {
            return;
        }

        throw new AuthorizationException('Unauthorized to access this KYC profile.');
    }

    public function uploadDocument(
        User $actor,
        int $profileId,
        UploadedFile $file,
        string $documentType,
        ?string $rawNumber = null,
    ): MistriDocument {
        $this->authorizeAdminOrOwner($actor, $profileId);

        if (! in_array($documentType, self::ALLOWED_DOCUMENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'documentType' => 'Invalid KYC document type.',
            ]);
        }

        $mime = $file->getMimeType() ?? '';
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true) || ! in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
            throw ValidationException::withMessages([
                'documentFile' => 'Only JPG, PNG, and PDF files are allowed.',
            ]);
        }

        $maskedNumber = $this->maskDocumentNumber($rawNumber);

        return DB::transaction(function () use ($actor, $profileId, $file, $documentType, $maskedNumber, $mime, $ext): MistriDocument {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);

            $media = app(\App\Services\Media\MediaStorageService::class);
            $originalPath = $media->storePrivateOriginal($file, "kyc/originals/{$profile->id}");
            $previewPath = $mime !== 'application/pdf'
                ? $media->storePrivatePreview($file, "kyc/previews/{$profile->id}")
                : null;

            $document = MistriDocument::create([
                'mistri_profile_id' => $profile->id,
                'document_type' => $documentType,
                'document_number_masked' => $maskedNumber,
                'disk' => $media->privateDisk(),
                'file_path' => $originalPath,
                'preview_path' => $previewPath,
                'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                'mime_type' => $mime,
                'file_size' => (int) ($file->getSize() ?? 0),
                'status' => 'pending',
            ]);

            $wasRejected = $profile->verification_status === MistriVerificationStatus::Rejected;
            if ($wasRejected) {
                $profile->forceFill([
                    'verification_status' => MistriVerificationStatus::Pending,
                    'kyc_rejection_reason' => null,
                    'kyc_submitted_at' => now(),
                ])->save();

                MistriVerificationLog::create([
                    'mistri_profile_id' => $profile->id,
                    'actor_id' => $actor->id,
                    'from_status' => MistriVerificationStatus::Rejected->value,
                    'to_status' => MistriVerificationStatus::Pending->value,
                    'reason' => 'Resubmitted KYC document for review',
                    'created_at' => now(),
                ]);

                $this->activityLogger->log(
                    action: 'kyc.resubmitted',
                    summary: "Resubmitted KYC ({$profile->provider_code})",
                    actor: $actor,
                    subject: $profile,
                    oldValues: ['verification_status' => 'rejected'],
                    newValues: ['verification_status' => 'pending'],
                );
            } else {
                if ($profile->kyc_submitted_at === null) {
                    $profile->forceFill(['kyc_submitted_at' => now()])->save();
                }

                $this->activityLogger->log(
                    action: 'kyc.document_uploaded',
                    summary: "Uploaded KYC document ({$documentType}) for {$profile->provider_code}",
                    actor: $actor,
                    subject: $profile,
                    newValues: ['provider_code' => $profile->provider_code],
                );
            }

            return $document;
        });
    }

    public function approveKyc(User $actor, int $profileId, ?string $notes = null): MistriProfile
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $profileId, $notes): MistriProfile {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);
            if ($profile->verification_status === MistriVerificationStatus::Verified && $profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
                throw ValidationException::withMessages(['kyc' => 'KYC and Partner application are already approved.']);
            }
            $oldStatus = $profile->verification_status?->value ?? 'pending';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Verified,
                'application_status' => PartnerApplicationStatus::Approved,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'kyc_rejection_reason' => null,
            ])->save();

            MistriDocument::query()
                ->where('mistri_profile_id', $profile->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'verified',
                    'rejection_reason' => null,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                ]);

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => MistriVerificationStatus::Verified->value,
                'reason' => $notes !== null && trim($notes) !== '' ? Str::limit(trim($notes), 500, '') : 'KYC verified',
                'created_at' => now(),
            ]);

            $profile->refresh()->load(['user', 'verifiedBy', 'documents.reviewer', 'verificationLogs.actor']);

            $this->activityLogger->log(
                action: 'kyc.approved',
                summary: "Approved Mistri KYC ({$profile->provider_code})",
                actor: $actor,
                subject: $profile,
                oldValues: ['verification_status' => $oldStatus],
                newValues: [
                    'verification_status' => MistriVerificationStatus::Verified->value,
                    'provider_code' => $profile->provider_code,
                ],
            );

            return $profile;
        });
    }

    public function rejectKyc(User $actor, int $profileId, string $reason): MistriProfile
    {
        $this->authorizeActor($actor);

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'rejectionReason' => 'A rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use ($actor, $profileId, $trimmedReason): MistriProfile {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);
            if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
                throw ValidationException::withMessages(['rejectionReason' => 'Approved partners cannot be rejected via KYC; suspend the partner instead.']);
            }
            $oldStatus = $profile->verification_status?->value ?? 'pending';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Rejected,
                'application_status' => PartnerApplicationStatus::Rejected,
                'is_available' => false,
                'kyc_rejection_reason' => Str::limit($trimmedReason, 500, ''),
            ])->save();

            MistriDocument::query()
                ->where('mistri_profile_id', $profile->id)
                ->whereIn('status', ['pending', 'verified'])
                ->update([
                    'status' => 'rejected',
                    'rejection_reason' => Str::limit($trimmedReason, 500, ''),
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                ]);

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => MistriVerificationStatus::Rejected->value,
                'reason' => Str::limit($trimmedReason, 500, ''),
                'created_at' => now(),
            ]);

            $profile->refresh()->load(['user', 'verifiedBy', 'documents.reviewer', 'verificationLogs.actor']);

            $this->activityLogger->log(
                action: 'kyc.rejected',
                summary: "Rejected Mistri KYC ({$profile->provider_code})",
                actor: $actor,
                subject: $profile,
                oldValues: ['verification_status' => $oldStatus],
                newValues: [
                    'verification_status' => MistriVerificationStatus::Rejected->value,
                    'provider_code' => $profile->provider_code,
                    'reason' => Str::limit($trimmedReason, 255, ''),
                ],
            );

            return $profile;
        });
    }

    public function verifyDocument(User $actor, int $profileId, int $documentId): MistriDocument
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $profileId, $documentId): MistriDocument {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);
            $doc = MistriDocument::query()
                ->where('mistri_profile_id', $profile->id)
                ->lockForUpdate()
                ->findOrFail($documentId);

            $oldStatus = $doc->status;
            $doc->forceFill([
                'status' => 'verified',
                'rejection_reason' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => 'document_verified',
                'reason' => "Verified {$doc->document_type}",
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'kyc.document_verified',
                summary: "Verified {$doc->document_type} for {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
                oldValues: ['document_status' => $oldStatus],
                newValues: ['document_status' => 'verified', 'document_type' => $doc->document_type],
            );

            return $doc->fresh('reviewer');
        });
    }

    public function rejectDocument(User $actor, int $profileId, int $documentId, string $reason): MistriDocument
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['documentRejectionReason' => 'A rejection reason is required.']);
        }

        return DB::transaction(function () use ($actor, $profileId, $documentId, $trimmed): MistriDocument {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);
            $doc = MistriDocument::query()
                ->where('mistri_profile_id', $profile->id)
                ->lockForUpdate()
                ->findOrFail($documentId);

            $oldStatus = $doc->status;
            $doc->forceFill([
                'status' => 'rejected',
                'rejection_reason' => Str::limit($trimmed, 500, ''),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => 'document_rejected',
                'reason' => "{$doc->document_type}: ".Str::limit($trimmed, 400, ''),
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'kyc.document_rejected',
                summary: "Rejected {$doc->document_type} for {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
                oldValues: ['document_status' => $oldStatus],
                newValues: ['document_status' => 'rejected', 'document_type' => $doc->document_type, 'reason' => Str::limit($trimmed, 255, '')],
            );

            return $doc->fresh('reviewer');
        });
    }

    public function verifyBankAccount(User $actor, int $profileId): MistriBankAccount
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $profileId): MistriBankAccount {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);
            $bank = MistriBankAccount::query()->where('mistri_profile_id', $profile->id)->lockForUpdate()->first();
            if ($bank === null) {
                throw ValidationException::withMessages(['bank' => 'No bank account submitted for this partner.']);
            }

            $oldVerified = (bool) $bank->is_verified;
            $bank->forceFill(['is_verified' => true])->save();

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldVerified ? 'bank_verified' : 'bank_unverified',
                'to_status' => 'bank_verified',
                'reason' => "Verified bank account {$bank->account_number_masked}",
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'partner.bank_verified',
                summary: "Verified bank account ({$bank->account_number_masked}) for {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
                oldValues: ['is_verified' => $oldVerified],
                newValues: ['is_verified' => true, 'masked' => $bank->account_number_masked],
            );

            return $bank->fresh();
        });
    }

    public function rejectBankAccount(User $actor, int $profileId, string $reason): MistriBankAccount
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['bankRejectionReason' => 'A bank rejection reason is required.']);
        }

        return DB::transaction(function () use ($actor, $profileId, $trimmed): MistriBankAccount {
            $profile = MistriProfile::query()->lockForUpdate()->findOrFail($profileId);
            $bank = MistriBankAccount::query()->where('mistri_profile_id', $profile->id)->lockForUpdate()->first();
            if ($bank === null) {
                throw ValidationException::withMessages(['bank' => 'No bank account submitted for this partner.']);
            }

            $oldVerified = (bool) $bank->is_verified;
            $bank->forceFill(['is_verified' => false])->save();

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldVerified ? 'bank_verified' : 'bank_unverified',
                'to_status' => 'bank_rejected',
                'reason' => Str::limit($trimmed, 500, ''),
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'partner.bank_rejected',
                summary: "Rejected bank account ({$bank->account_number_masked}) for {$profile->provider_code}",
                actor: $actor,
                subject: $profile,
                oldValues: ['is_verified' => $oldVerified],
                newValues: ['is_verified' => false, 'reason' => Str::limit($trimmed, 255, '')],
            );

            return $bank->fresh();
        });
    }

    public function approveApplication(User $actor, int $profileId, ?string $notes = null): MistriProfile
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $profileId, $notes): MistriProfile {
            $profile = MistriProfile::query()
                ->with(['user', 'documents', 'bankAccount'])
                ->lockForUpdate()
                ->findOrFail($profileId);

            if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
                throw ValidationException::withMessages(['application' => 'This partner application is already approved.']);
            }

            if ($profile->documents->isEmpty()) {
                throw ValidationException::withMessages(['application' => 'Cannot approve: at least one KYC document must be uploaded and verified.']);
            }

            if ($profile->documents->contains(fn (MistriDocument $d) => $d->status !== 'verified')) {
                throw ValidationException::withMessages(['application' => 'Cannot approve: all submitted KYC documents must be verified first.']);
            }

            if (! $profile->bankAccount || ! $profile->bankAccount->is_verified) {
                throw ValidationException::withMessages(['application' => 'Cannot approve: partner bank account must be verified first.']);
            }

            if (! $profile->categories()->exists() || ! $profile->serviceAreas()->exists() || ! $profile->availabilities()->exists()) {
                throw ValidationException::withMessages(['application' => 'Cannot approve: categories, service areas, and weekly availability must be configured.']);
            }

            $servicePrices = MistriServicePrice::query()
                ->with('service:id,is_active,pricing_type')
                ->where('mistri_profile_id', $profile->id)
                ->get();

            foreach ($servicePrices as $servicePrice) {
                if (! $servicePrice->service || ! $servicePrice->service->is_active) {
                    throw ValidationException::withMessages(['application' => 'Cannot approve: one or more submitted services are inactive or missing.']);
                }

                $pricingType = $servicePrice->pricing_type ?? $servicePrice->service->pricing_type;
                if ($pricingType !== 'quote' && ($servicePrice->price === null || (float) $servicePrice->price <= 0)) {
                    throw ValidationException::withMessages(['application' => 'Cannot approve: fixed-price services must have a valid positive price.']);
                }
            }

            $oldStatus = $profile->application_status?->value ?? $profile->verification_status?->value ?? 'pending';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Verified,
                'application_status' => PartnerApplicationStatus::Approved,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'kyc_rejection_reason' => null,
            ])->save();

            DB::table('mistri_categories')
                ->where('mistri_profile_id', $profile->id)
                ->update(['is_active' => true]);

            DB::table('mistri_skills')
                ->where('mistri_profile_id', $profile->id)
                ->where('verification_status', '!=', 'rejected')
                ->update([
                    'is_verified_claim' => true,
                    'verification_status' => 'verified',
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                ]);

            if ($servicePrices->isNotEmpty()) {
                MistriServicePrice::query()
                    ->where('mistri_profile_id', $profile->id)
                    ->update(['is_active' => true]);
            }

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => PartnerApplicationStatus::Approved->value,
                'reason' => $notes !== null && trim($notes) !== '' ? Str::limit(trim($notes), 500, '') : 'Partner application approved',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'partner.approved',
                summary: "Approved partner application ({$profile->provider_code})",
                actor: $actor,
                subject: $profile,
                oldValues: ['application_status' => $oldStatus],
                newValues: ['application_status' => PartnerApplicationStatus::Approved->value, 'provider_code' => $profile->provider_code],
            );

            $profile->user?->notify(new PartnerApplicationNotification(
                title: 'Application Approved',
                message: 'Your Mistri Da Partner application has been approved. Your services are now active and you can accept bookings.',
                actionUrl: route('partner.dashboard'),
            ));

            return $profile->fresh(['user', 'verifiedBy', 'documents.reviewer', 'verificationLogs.actor', 'bankAccount']);
        });
    }

    public function requestChanges(User $actor, int $profileId, string $section, string $reason): MistriProfile
    {
        $this->authorizeActor($actor);

        $trimmedSection = trim($section) !== '' ? trim($section) : 'General';
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages(['correctionReason' => 'Please provide clear instructions for the requested correction.']);
        }

        return DB::transaction(function () use ($actor, $profileId, $trimmedSection, $trimmedReason): MistriProfile {
            $profile = MistriProfile::query()
                ->with(['user', 'documents', 'bankAccount'])
                ->lockForUpdate()
                ->findOrFail($profileId);

            if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
                throw ValidationException::withMessages(['application' => 'Approved partners cannot be returned for correction. Suspend or manage their profile instead.']);
            }

            $oldStatus = $profile->application_status?->value ?? $profile->verification_status?->value ?? 'pending';
            $formattedNote = Str::limit("[{$trimmedSection}] {$trimmedReason}", 500, '');

            $profile->forceFill([
                'application_status' => PartnerApplicationStatus::ProfileIncomplete,
                'verification_status' => MistriVerificationStatus::Pending,
                'kyc_rejection_reason' => $formattedNote,
            ])->save();

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => PartnerApplicationStatus::ProfileIncomplete->value,
                'reason' => $formattedNote,
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'partner.changes_requested',
                summary: "Requested changes on partner application ({$profile->provider_code}) in {$trimmedSection}",
                actor: $actor,
                subject: $profile,
                oldValues: ['application_status' => $oldStatus],
                newValues: [
                    'application_status' => PartnerApplicationStatus::ProfileIncomplete->value,
                    'section' => $trimmedSection,
                    'reason' => $trimmedReason,
                ],
            );

            $profile->user?->notify(new PartnerApplicationNotification(
                title: 'Application Returned for Correction',
                message: "Please update {$trimmedSection}: {$trimmedReason}",
                actionUrl: route('partner.onboarding'),
            ));

            return $profile->fresh(['user', 'verifiedBy', 'documents.reviewer', 'verificationLogs.actor', 'bankAccount']);
        });
    }

    public function suspendPartner(User $actor, int $profileId, string $reason): MistriProfile
    {
        $this->authorizeActor($actor);
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['suspensionReason' => 'A suspension reason is required.']);
        }

        return DB::transaction(function () use ($actor, $profileId, $trimmed): MistriProfile {
            $profile = MistriProfile::query()->with('user')->lockForUpdate()->findOrFail($profileId);
            $oldStatus = $profile->application_status?->value ?? $profile->verification_status?->value ?? 'approved';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Suspended,
                'application_status' => PartnerApplicationStatus::Suspended,
                'is_available' => false,
                'kyc_rejection_reason' => Str::limit($trimmed, 500, ''),
            ])->save();

            if ($profile->user) {
                $profile->user->forceFill(['status' => UserStatus::Suspended])->save();
            }

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => PartnerApplicationStatus::Suspended->value,
                'reason' => Str::limit($trimmed, 500, ''),
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'partner.suspended',
                summary: "Suspended partner ({$profile->provider_code})",
                actor: $actor,
                subject: $profile,
                oldValues: ['application_status' => $oldStatus],
                newValues: ['application_status' => PartnerApplicationStatus::Suspended->value, 'reason' => Str::limit($trimmed, 255, '')],
            );

            return $profile->fresh(['user', 'verifiedBy', 'documents.reviewer', 'verificationLogs.actor', 'bankAccount']);
        });
    }

    public function reactivatePartner(User $actor, int $profileId, ?string $notes = null): MistriProfile
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $profileId, $notes): MistriProfile {
            $profile = MistriProfile::query()->with('user')->lockForUpdate()->findOrFail($profileId);
            $oldStatus = $profile->application_status?->value ?? $profile->verification_status?->value ?? 'suspended';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Verified,
                'application_status' => PartnerApplicationStatus::Approved,
                'kyc_rejection_reason' => null,
            ])->save();

            if ($profile->user) {
                $profile->user->forceFill(['status' => UserStatus::Active])->save();
            }

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $actor->id,
                'from_status' => $oldStatus,
                'to_status' => PartnerApplicationStatus::Approved->value,
                'reason' => $notes !== null && trim($notes) !== '' ? Str::limit(trim($notes), 500, '') : 'Partner reactivated',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'partner.reactivated',
                summary: "Reactivated partner ({$profile->provider_code})",
                actor: $actor,
                subject: $profile,
                oldValues: ['application_status' => $oldStatus],
                newValues: ['application_status' => PartnerApplicationStatus::Approved->value],
            );

            return $profile->fresh(['user', 'verifiedBy', 'documents.reviewer', 'verificationLogs.actor', 'bankAccount']);
        });
    }

    public function streamDocument(User $actor, int $documentId, bool $download = false, bool $preview = false): StreamedResponse
    {
        $document = MistriDocument::query()->findOrFail($documentId);
        $this->authorizeAdminOrOwner($actor, $document->mistri_profile_id);

        $diskName = $document->disk ?: app(\App\Services\Media\MediaStorageService::class)->privateDisk();
        $usePreview = $preview && ! $download && is_string($document->preview_path) && $document->preview_path !== '';
        $path = $usePreview ? $document->preview_path : $document->file_path;
        $validPrefix = str_starts_with($path, 'kyc/mistris/')
            || str_starts_with($path, 'kyc/originals/')
            || str_starts_with($path, 'kyc/previews/');

        if (
            str_contains($path, '..')
            || str_starts_with($path, '/')
            || ! $validPrefix
            || ! Storage::disk($diskName)->exists($path)
        ) {
            abort(404, 'Document not found.');
        }

        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $document->original_name) ?: 'kyc-document';
        $disposition = $download ? 'attachment' : 'inline';
        $contentType = $usePreview && str_ends_with(strtolower($path), '.webp')
            ? 'image/webp'
            : $document->mime_type;

        return Storage::disk($diskName)->response($path, $safeFilename, [
            'Content-Type' => $contentType,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeFilename}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function maskDocumentNumber(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $len = mb_strlen($trimmed);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).mb_substr($trimmed, -4);
    }
}
