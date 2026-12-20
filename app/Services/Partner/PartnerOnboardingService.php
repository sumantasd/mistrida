<?php

namespace App\Services\Partner;

use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Models\MistriBankAccount;
use App\Models\MistriProfile;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class PartnerOnboardingService
{
    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    public function normalizePhone(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone)) ?? '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        return '+91'.$last10;
    }

    /**
     * @return list<string>
     */
    public function phoneCandidates(string $rawPhone): array
    {
        $trimmed = trim($rawPhone);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        return array_values(array_unique(array_filter([
            $trimmed,
            $digits,
            $last10,
            $last10 !== '' ? '+91'.$last10 : null,
            $last10 !== '' ? '91'.$last10 : null,
        ])));
    }

    public function phoneExists(string $rawPhone): bool
    {
        return User::withTrashed()
            ->whereIn('phone', $this->phoneCandidates($rawPhone))
            ->exists();
    }

    /**
     * Create a new Partner account in draft onboarding state.
     *
     * @param  array{name: string, phone: string, email?: string|null, password: string}  $data
     * @return array{user: User, profile: MistriProfile}
     */
    public function registerAccount(array $data): array
    {
        $normalizedPhone = $this->normalizePhone($data['phone']);
        if ($this->phoneExists($normalizedPhone)) {
            throw ValidationException::withMessages([
                'phone' => 'An account with this mobile number already exists. Please sign in instead.',
            ]);
        }

        return DB::transaction(function () use ($data, $normalizedPhone): array {
            Role::findOrCreate('mistri', 'web');

            $user = User::create([
                'name' => trim(strip_tags($data['name'])),
                'phone' => $normalizedPhone,
                'email' => isset($data['email']) && trim((string) $data['email']) !== ''
                    ? strtolower(trim((string) $data['email']))
                    : null,
                'password' => Hash::make($data['password']),
                'status' => UserStatus::Active,
                'phone_verified_at' => null,
            ]);

            $user->assignRole('mistri');

            $profile = MistriProfile::create([
                'user_id' => $user->id,
                'provider_code' => 'MST-'.strtoupper(Str::random(6)),
                'verification_status' => MistriVerificationStatus::Pending,
                'application_status' => PartnerApplicationStatus::Draft,
                'onboarding_step' => 2,
                'is_available' => false,
            ]);

            $this->activityLogger->log(
                action: 'partner.account_registered',
                summary: "Partner account registered [{$profile->provider_code}]",
                actor: $user,
                subject: $profile,
                newValues: ['application_status' => PartnerApplicationStatus::Draft->value]
            );

            return ['user' => $user, 'profile' => $profile];
        });
    }

    /**
     * @param  array{account_holder_name: string, bank_name: string, account_number: string, ifsc_code: string, account_type?: string|null, upi_id?: string|null}  $data
     */
    public function saveBankDetails(MistriProfile $profile, array $data): MistriBankAccount
    {
        $rawAccount = preg_replace('/\s+/', '', trim($data['account_number'])) ?? '';
        $ifsc = strtoupper(trim($data['ifsc_code']));

        return DB::transaction(function () use ($profile, $data, $rawAccount, $ifsc): MistriBankAccount {
            $bank = MistriBankAccount::query()->updateOrCreate(
                ['mistri_profile_id' => $profile->id],
                [
                    'account_holder_name' => trim(strip_tags($data['account_holder_name'])),
                    'bank_name' => trim(strip_tags($data['bank_name'])),
                    'account_number_encrypted' => $rawAccount,
                    'account_number_masked' => MistriBankAccount::maskAccountNumber($rawAccount),
                    'ifsc_code' => $ifsc,
                    'account_type' => in_array($data['account_type'] ?? 'savings', ['savings', 'current'], true)
                        ? (string) $data['account_type']
                        : 'savings',
                    'upi_id' => isset($data['upi_id']) && trim((string) $data['upi_id']) !== ''
                        ? trim((string) $data['upi_id'])
                        : null,
                    'is_verified' => false,
                ]
            );

            if ($profile->onboarding_step < 9) {
                $profile->forceFill([
                    'onboarding_step' => 9,
                    'application_status' => $profile->effectiveApplicationStatus()->isIncomplete()
                        ? PartnerApplicationStatus::ProfileIncomplete
                        : $profile->application_status,
                ])->save();
            }

            return $bank;
        });
    }

    /**
     * Validate completeness and submit partner application for Admin review.
     */
    public function submitApplication(MistriProfile $profile, User $actor): MistriProfile
    {
        $currentStatus = $profile->effectiveApplicationStatus();
        if (in_array($currentStatus, [PartnerApplicationStatus::PendingReview, PartnerApplicationStatus::UnderReview, PartnerApplicationStatus::Approved], true)) {
            throw ValidationException::withMessages([
                'application' => 'Your application has already been submitted and is '.$currentStatus->label().'.',
            ]);
        }

        $missing = $this->missingSections($profile);
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'application' => 'Please complete the following sections before submitting: '.implode(', ', $missing).'.',
            ]);
        }

        return DB::transaction(function () use ($profile, $actor): MistriProfile {
            $profile->forceFill([
                'application_status' => PartnerApplicationStatus::PendingReview,
                'verification_status' => MistriVerificationStatus::Pending,
                'onboarding_step' => 9,
                'application_submitted_at' => now(),
                'kyc_submitted_at' => $profile->kyc_submitted_at ?? now(),
                'kyc_rejection_reason' => null,
            ])->save();

            $this->activityLogger->log(
                action: 'partner.application_submitted',
                summary: "Partner submitted onboarding application [{$profile->provider_code}]",
                actor: $actor,
                subject: $profile,
                newValues: ['application_status' => PartnerApplicationStatus::PendingReview->value]
            );

            return $profile->fresh();
        });
    }

    /**
     * @return list<string>
     */
    public function missingSections(MistriProfile $profile): array
    {
        $profile->loadMissing(['user']);
        $missing = [];

        if (! $profile->user || trim((string) $profile->user->name) === '' || trim((string) ($profile->gender ?? '')) === '') {
            $missing[] = 'Personal Profile';
        }
        if ((int) $profile->experience_years <= 0 || trim((string) ($profile->bio ?? '')) === '') {
            $missing[] = 'Professional Details';
        }
        if (! $profile->categories()->exists()) {
            $missing[] = 'Service Selection';
        }
        if (! $profile->serviceAreas()->exists()) {
            $missing[] = 'Service Areas';
        }
        if (! $profile->documents()->exists()) {
            $missing[] = 'KYC Documents';
        }
        if (! $profile->bankAccount()->exists()) {
            $missing[] = 'Bank Details';
        }

        return $missing;
    }

    /**
     * Compute real profile completion across all 8 sections without fabricating verification.
     *
     * @return array{percentage: int, completed_count: int, total_count: int, sections: array<string, array{label: string, completed: bool, status_note: string}>}
     */
    public function completionSummary(MistriProfile $profile): array
    {
        $profile->loadMissing(['user', 'bankAccount']);

        $hasPersonal = $profile->user !== null
            && trim((string) $profile->user->name) !== ''
            && trim((string) ($profile->gender ?? '')) !== '';

        $hasProfessional = (int) $profile->experience_years > 0
            && (trim((string) ($profile->bio ?? '')) !== '' || trim((string) ($profile->headline ?? '')) !== '');

        $hasCategories = $profile->categories_count !== null
            ? $profile->categories_count > 0
            : $profile->categories()->exists();

        $hasSkills = $profile->skills_count !== null
            ? $profile->skills_count > 0
            : $profile->skills()->exists();

        $hasPricing = $profile->servicePrices()->where('is_active', true)->exists();

        $hasServices = $hasCategories && ($hasSkills || $hasPricing);

        $hasAreas = ($profile->service_areas_count !== null ? $profile->service_areas_count > 0 : $profile->serviceAreas()->exists())
            || (is_array($profile->service_pincodes) && count($profile->service_pincodes) > 0);

        $hasAvailability = $profile->availabilities()->where('is_active', true)->exists();

        $hasKyc = $profile->documents_count !== null
            ? $profile->documents_count > 0
            : $profile->documents()->exists();
        $kycVerified = $profile->isVerified();

        $bank = $profile->bankAccount;
        $hasBank = $bank !== null;
        $bankVerified = $bank?->is_verified ?? false;

        $sections = [
            'personal' => [
                'label' => 'Personal Details',
                'completed' => $hasPersonal,
                'status_note' => $hasPersonal ? 'Completed' : 'Incomplete',
            ],
            'professional' => [
                'label' => 'Professional Details',
                'completed' => $hasProfessional,
                'status_note' => $hasProfessional ? 'Completed' : 'Incomplete',
            ],
            'services' => [
                'label' => 'Categories & Services',
                'completed' => $hasServices,
                'status_note' => $hasServices ? 'Completed' : 'Incomplete',
            ],
            'pricing' => [
                'label' => 'Service Pricing',
                'completed' => $hasPricing,
                'status_note' => $hasPricing ? 'Completed' : 'Incomplete',
            ],
            'areas' => [
                'label' => 'Service Areas',
                'completed' => $hasAreas,
                'status_note' => $hasAreas ? 'Completed' : 'Incomplete',
            ],
            'availability' => [
                'label' => 'Weekly Availability',
                'completed' => $hasAvailability,
                'status_note' => $hasAvailability ? 'Completed' : 'Incomplete',
            ],
            'kyc' => [
                'label' => 'KYC Documents',
                'completed' => $hasKyc,
                'status_note' => $kycVerified ? 'Verified' : ($hasKyc ? 'Uploaded (Pending Verification)' : 'Missing'),
            ],
            'bank' => [
                'label' => 'Bank Details',
                'completed' => $hasBank,
                'status_note' => $bankVerified ? 'Verified' : ($hasBank ? 'Saved (Pending Verification)' : 'Missing'),
            ],
        ];

        $total = count($sections);
        $completed = collect($sections)->where('completed', true)->count();

        return [
            'percentage' => (int) round(($completed / $total) * 100),
            'completed_count' => $completed,
            'total_count' => $total,
            'sections' => $sections,
        ];
    }
}
