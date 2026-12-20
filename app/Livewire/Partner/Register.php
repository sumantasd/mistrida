<?php

namespace App\Livewire\Partner;

use App\Enums\MistriVerificationStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\MistriVerificationLog;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Services\Admin\KycManagementService;
use App\Services\Admin\MistriOperationsService;
use App\Services\Admin\SystemSettingsService;
use App\Services\Otp\OtpService;
use App\Services\Partner\PartnerOnboardingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Spatie\Permission\Models\Role;

class Register extends Component
{
    use WithFileUploads;

    public int $step = 1;

    // Step 1: Account & OTP / Password
    public string $phone = '';
    public string $otp = '';
    public bool $otpSent = false;
    public bool $phoneVerified = false;
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    // Step 2: Personal Info
    public string $gender = 'male';
    public string $serviceAreaSummary = '';

    // Step 3: Experience & Bio
    public int $experienceYears = 1;
    public string $bio = '';

    // Step 4: Categories & Skills
    /** @var array<int, int|string> */
    public array $selectedCategoryIds = [];
    /** @var array<int, int|string> */
    public array $selectedSkillIds = [];

    // Step 5: Service Areas
    /** @var array<int, int|string> */
    public array $selectedAreaIds = [];

    // Step 6: Service-Specific Pricing
    /** @var array<int, string|float|null> */
    public array $servicePrices = [];

    // Step 7: Weekly Availability
    /** @var array<int, int|string> */
    public array $availabilityDays = [1, 2, 3, 4, 5, 6];
    public string $availabilityStart = '09:00';
    public string $availabilityEnd = '18:00';

    // Step 8: KYC Upload
    public string $documentType = 'aadhaar';
    public string $documentNumber = '';
    public mixed $documentFile = null;

    public ?string $statusMessage = null;

    public function mount(): void
    {
        if (Auth::guard('web')->check() && Auth::guard('web')->user()?->hasRole('mistri')) {
            $this->redirectRoute('partner.dashboard');

            return;
        }

        $draft = session('partner_registration_draft', []);
        if (is_array($draft) && $draft !== []) {
            foreach ($draft as $key => $val) {
                if (property_exists($this, $key) && $key !== 'documentFile') {
                    $this->{$key} = $val;
                }
            }
        }
    }

    public function isOtpMandatory(): bool
    {
        return (bool) (app(SystemSettingsService::class)->getAuthOtpSettings()['otp_mandatory'] ?? false);
    }

    public function registerAccountWithPassword(PartnerOnboardingService $onboarding): void
    {
        $this->resetErrorBag();
        $this->statusMessage = null;

        if ($this->isOtpMandatory()) {
            $this->sendOtp(app(OtpService::class));

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'phone.regex' => 'Please enter a valid 10-digit Indian mobile number.',
        ]);

        $created = $onboarding->registerAccount([
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'password' => $this->password,
        ]);

        Auth::guard('web')->login($created['user'], true);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectRoute('partner.onboarding');
    }

    public function sendOtp(OtpService $otpService): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')],
        ]);

        $normalized = $this->normalizePhone($this->phone);
        if ($normalized === null) {
            $this->addError('phone', 'Please enter a valid 10-digit Indian mobile number.');

            return;
        }

        if ($this->phoneExists($normalized)) {
            $this->addError('phone', 'An account with this mobile number already exists. Please sign in instead.');

            return;
        }

        try {
            $otpService->send(
                identifier: $normalized,
                channel: OtpChannel::Sms,
                purpose: OtpPurpose::Register,
                userId: null,
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            );
        } catch (OtpCooldownException $e) {
            $this->addError('phone', "Please wait {$e->retryAfterSeconds} seconds before requesting another OTP.");

            return;
        } catch (OtpDeliveryException) {
            $this->addError('phone', 'Unable to send OTP right now. Please try again shortly.');

            return;
        }

        $this->phone = $normalized;
        $this->otpSent = true;
        $this->statusMessage = 'OTP sent to '.$normalized.'.';
    }

    public function verifyOtp(OtpService $otpService): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'otp' => ['required', 'string', 'min:4', 'max:8'],
        ]);

        $normalized = $this->normalizePhone($this->phone) ?? trim($this->phone);

        try {
            $otpService->verifyAndConsume(
                identifier: $normalized,
                code: trim($this->otp),
                channel: OtpChannel::Sms,
                purpose: OtpPurpose::Register,
                onVerified: fn () => true,
            );
        } catch (OtpVerificationException $e) {
            $this->addError('otp', $e->getMessage());

            return;
        }

        $this->phone = $normalized;
        $this->phoneVerified = true;
        $this->statusMessage = 'Mobile number verified. Continue completing your partner profile.';
        $this->persistDraft();
    }

    public function nextStep(): void
    {
        $this->validateCurrentStep();

        if ($this->step < 9) {
            $this->step++;
            $this->persistDraft();
        }
    }

    public function previousStep(): void
    {
        if ($this->step > 1) {
            $this->step--;
            $this->persistDraft();
        }
    }

    public function goToStep(int $target): void
    {
        if ($target >= 1 && $target <= $this->step) {
            $this->step = $target;
        }
    }

    public function submit(
        KycManagementService $kycService,
        MistriOperationsService $opsService,
        ActivityLogger $activityLogger,
    ): void {
        if (! $this->phoneVerified) {
            $this->step = 1;
            $this->addError('phone', 'Please verify your mobile number via OTP first.');

            return;
        }

        for ($s = 1; $s <= 8; $s++) {
            $this->validateStep($s);
        }

        $normalized = $this->normalizePhone($this->phone) ?? trim($this->phone);
        if ($this->phoneExists($normalized)) {
            $this->step = 1;
            $this->addError('phone', 'An account with this mobile number already exists.');

            return;
        }

        $user = DB::transaction(function () use ($normalized, $kycService, $opsService, $activityLogger): User {
            Role::findOrCreate('mistri', 'web');

            $user = User::create([
                'name' => trim($this->name),
                'phone' => $normalized,
                'email' => trim($this->email) !== '' ? trim($this->email) : null,
                'password' => Hash::make(Str::random(32)),
                'status' => UserStatus::Active,
                'phone_verified_at' => now(),
            ]);
            $user->assignRole('mistri');

            $profile = MistriProfile::create([
                'user_id' => $user->id,
                'provider_code' => 'MST-'.strtoupper(Str::random(6)),
                'gender' => $this->gender,
                'experience_years' => $this->experienceYears,
                'bio' => trim($this->bio),
                'service_area_summary' => trim($this->serviceAreaSummary) !== '' ? trim($this->serviceAreaSummary) : null,
                'verification_status' => MistriVerificationStatus::Pending,
                'is_available' => true,
            ]);

            $catIds = array_values(array_unique(array_map('intval', $this->selectedCategoryIds)));
            $syncCats = [];
            foreach ($catIds as $cid) {
                $syncCats[$cid] = ['is_active' => true];
            }
            $profile->categories()->sync($syncCats);

            $validSkillIds = Skill::query()
                ->whereIn('id', array_map('intval', $this->selectedSkillIds))
                ->whereIn('service_category_id', $catIds)
                ->pluck('id')
                ->all();
            $syncSkills = [];
            foreach ($validSkillIds as $sid) {
                $syncSkills[$sid] = [
                    'proficiency_level' => 'intermediate',
                    'experience_years' => $this->experienceYears,
                ];
            }
            $profile->skills()->sync($syncSkills);

            $areaIds = array_values(array_unique(array_map('intval', $this->selectedAreaIds)));
            $syncAreas = [];
            foreach ($areaIds as $idx => $aid) {
                $syncAreas[$aid] = ['radius_km' => 10, 'is_primary' => $idx === 0];
            }
            $profile->serviceAreas()->sync($syncAreas);

            foreach ($this->servicePrices as $serviceId => $rawPrice) {
                if ($rawPrice === null || trim((string) $rawPrice) === '') {
                    continue;
                }
                $price = (float) $rawPrice;
                if ($price <= 0) {
                    continue;
                }
                $serviceAllowed = Service::query()
                    ->whereKey((int) $serviceId)
                    ->whereIn('category_id', $catIds)
                    ->where('is_active', true)
                    ->exists();
                if ($serviceAllowed) {
                    MistriServicePrice::updateOrCreate(
                        ['mistri_profile_id' => $profile->id, 'service_id' => (int) $serviceId],
                        ['price' => $price, 'is_active' => true]
                    );
                }
            }

            foreach (array_unique(array_map('intval', $this->availabilityDays)) as $day) {
                if ($day >= 0 && $day <= 6) {
                    $opsService->addAvailabilitySlot(
                        profile: $profile,
                        dayOfWeek: $day,
                        startTime: $this->availabilityStart,
                        endTime: $this->availabilityEnd,
                        isActive: true,
                    );
                }
            }

            if ($this->documentFile !== null) {
                $kycService->uploadDocument(
                    actor: $user,
                    profileId: $profile->id,
                    file: $this->documentFile,
                    documentType: $this->documentType,
                    rawNumber: trim($this->documentNumber) !== '' ? trim($this->documentNumber) : null,
                );
            }

            MistriVerificationLog::create([
                'mistri_profile_id' => $profile->id,
                'actor_id' => $user->id,
                'from_status' => null,
                'to_status' => MistriVerificationStatus::Pending->value,
                'reason' => 'Partner registration submitted via Partner Portal.',
                'created_at' => now(),
            ]);

            $activityLogger->log('partner.registered', 'Submitted Partner Portal registration (Pending Review)', $user, $profile);

            return $user;
        });

        session()->forget('partner_registration_draft');
        Auth::guard('web')->login($user, true);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectRoute('partner.dashboard');
    }

    private function validateCurrentStep(): void
    {
        $this->validateStep($this->step);
    }

    private function validateStep(int $step): void
    {
        match ($step) {
            1 => $this->validateStepOne(),
            2 => $this->validate([
                'gender' => ['required', Rule::in(['male', 'female', 'other'])],
                'serviceAreaSummary' => ['nullable', 'string', 'max:255'],
            ]),
            3 => $this->validate([
                'experienceYears' => ['required', 'integer', 'min:0', 'max:60'],
                'bio' => ['required', 'string', 'min:10', 'max:1500'],
            ]),
            4 => $this->validate([
                'selectedCategoryIds' => ['required', 'array', 'min:1'],
                'selectedCategoryIds.*' => ['integer', Rule::exists('service_categories', 'id')->where('is_active', true)],
                'selectedSkillIds' => ['nullable', 'array'],
                'selectedSkillIds.*' => ['integer', Rule::exists('skills', 'id')->where('is_active', true)],
            ]),
            5 => $this->validate([
                'selectedAreaIds' => ['required', 'array', 'min:1'],
                'selectedAreaIds.*' => ['integer', Rule::exists('service_areas', 'id')->where('is_active', true)],
            ]),
            6 => $this->validate([
                'servicePrices' => ['array'],
                'servicePrices.*' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            ]),
            7 => $this->validate([
                'availabilityDays' => ['required', 'array', 'min:1'],
                'availabilityDays.*' => ['integer', 'min:0', 'max:6'],
                'availabilityStart' => ['required', 'date_format:H:i'],
                'availabilityEnd' => ['required', 'date_format:H:i', 'after:availabilityStart'],
            ]),
            8 => $this->validate([
                'documentType' => ['required', Rule::in(KycManagementService::ALLOWED_DOCUMENT_TYPES)],
                'documentNumber' => ['nullable', 'string', 'max:50'],
                'documentFile' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            ]),
            default => null,
        };
    }

    private function validateStepOne(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')],
        ]);

        if (! $this->phoneVerified) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'otp' => 'Please verify your mobile number with OTP before continuing.',
            ]);
        }
    }

    private function persistDraft(): void
    {
        session(['partner_registration_draft' => [
            'step' => $this->step,
            'phone' => $this->phone,
            'phoneVerified' => $this->phoneVerified,
            'name' => $this->name,
            'email' => $this->email,
            'gender' => $this->gender,
            'serviceAreaSummary' => $this->serviceAreaSummary,
            'experienceYears' => $this->experienceYears,
            'bio' => $this->bio,
            'selectedCategoryIds' => $this->selectedCategoryIds,
            'selectedSkillIds' => $this->selectedSkillIds,
            'selectedAreaIds' => $this->selectedAreaIds,
            'servicePrices' => $this->servicePrices,
            'availabilityDays' => $this->availabilityDays,
            'availabilityStart' => $this->availabilityStart,
            'availabilityEnd' => $this->availabilityEnd,
            'documentType' => $this->documentType,
            'documentNumber' => $this->documentNumber,
        ]]);
    }

    private function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) !== 10) {
            return null;
        }

        return $digits;
    }

    private function phoneExists(string $digits): bool
    {
        return User::query()
            ->whereIn('phone', [$digits, '+91'.$digits, '91'.$digits])
            ->exists();
    }

    public function render(): View
    {
        $categories = ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        $selectedCatIds = array_map('intval', $this->selectedCategoryIds);

        $skills = $selectedCatIds !== []
            ? Skill::query()->where('is_active', true)->whereIn('service_category_id', $selectedCatIds)->orderBy('name')->get(['id', 'name', 'service_category_id'])
            : collect();

        $services = $selectedCatIds !== []
            ? Service::query()->where('is_active', true)->whereIn('category_id', $selectedCatIds)->orderBy('name')->get(['id', 'name', 'category_id'])
            : collect();

        $serviceAreas = ServiceArea::query()
            ->where('is_active', true)
            ->with('city:id,name')
            ->orderBy('name')
            ->get(['id', 'city_id', 'name', 'pincode']);

        return view('livewire.partner.register', [
            'categories' => $categories,
            'skills' => $skills,
            'services' => $services,
            'serviceAreas' => $serviceAreas,
            'otpMandatory' => $this->isOtpMandatory(),
        ]);
    }
}
