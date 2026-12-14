<?php

namespace App\Services\Admin;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\MistriVerificationLog;
use App\Models\User;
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
    ): LengthAwarePaginator {
        $this->authorizeActor($actor);

        $query = MistriProfile::query()
            ->with([
                'user:id,name,phone,email,status',
                'verifiedBy:id,name',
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
                'user:id,name,phone,email,status,created_at',
                'verifiedBy:id,name',
                'documents.reviewer:id,name',
                'verificationLogs.actor:id,name',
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
            $oldStatus = $profile->verification_status?->value ?? 'pending';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Verified,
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
            $oldStatus = $profile->verification_status?->value ?? 'pending';

            $profile->forceFill([
                'verification_status' => MistriVerificationStatus::Rejected,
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
