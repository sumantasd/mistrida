<?php

namespace App\Livewire\Partner;

use App\Enums\PartnerApplicationStatus;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Admin\KycManagementService;
use App\Services\Partner\PartnerOnboardingService;
use App\Support\IndianDate;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;

class Onboarding extends Component
{
    use WithFileUploads;

    public int $step = 2;

    // Step 2: Personal Profile
    public string $name = '';
    public string $email = '';
    public string $gender = 'male';
    public string $dob = '';
    public string $display_name = '';

    // Step 3: Professional Information
    public int $experience_years = 1;
    public string $bio = '';
    public string $work_description = '';
    public string $languages_text = '';

    // Step 4: Service Selection
    /** @var array<int, int|string> */
    public array $selectedCategoryIds = [];
    /** @var array<int, int|string> */
    public array $selectedSkillIds = [];

    // Step 5: Pricing Setup
    /** @var array<int, string|float|null> */
    public array $servicePrices = [];

    // Step 6: Service Areas & Location
    public string $state = '';
    public string $city = '';
    public string $pincode = '';
    public ?int $service_radius_km = 10;
    /** @var array<int, int|string> */
    public array $selectedAreaIds = [];

    // Step 7: KYC Documents
    public string $documentType = 'aadhaar';
    public string $documentNumber = '';
    public mixed $documentFile = null;

    // Step 8: Bank Details
    public string $account_holder_name = '';
    public string $bank_name = '';
    public string $account_number = '';
    public string $ifsc_code = '';
    public string $account_type = 'savings';
    public string $upi_id = '';

    public ?string $statusMessage = null;

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $profile = MistriProfile::query()
            ->with(['categories:id', 'skills:id', 'serviceAreas:id', 'servicePrices', 'bankAccount', 'documents'])
            ->firstOrCreate(
                ['user_id' => $user->id],
                ['provider_code' => 'MST-'.strtoupper(substr(md5((string) $user->id), 0, 6))]
            );

        $appStatus = $profile->effectiveApplicationStatus();
        if ($appStatus === PartnerApplicationStatus::Approved) {
            $this->redirectRoute('partner.dashboard');

            return;
        }

        $this->step = max(2, min(9, (int) ($profile->onboarding_step ?: 2)));
        $this->name = (string) $user->name;
        $this->email = (string) ($user->email ?? '');
        $this->gender = (string) ($profile->gender ?: 'male');
        $this->dob = IndianDate::formatForDisplay($profile->dob);
        $this->display_name = (string) ($profile->display_name ?? '');
        $this->experience_years = max(1, (int) ($profile->experience_years ?: 1));
        $this->bio = (string) ($profile->bio ?? '');
        $this->work_description = (string) ($profile->work_description ?? '');
        $this->languages_text = is_array($profile->languages) ? implode(', ', $profile->languages) : '';

        $this->selectedCategoryIds = $profile->categories->pluck('id')->all();
        $this->selectedSkillIds = $profile->skills->pluck('id')->all();
        $this->selectedAreaIds = $profile->serviceAreas->pluck('id')->all();

        foreach ($profile->servicePrices as $sp) {
            $this->servicePrices[$sp->service_id] = (string) $sp->price;
        }

        $this->state = (string) ($profile->state ?? '');
        $this->city = (string) ($profile->city ?? '');
        $this->pincode = (string) ($profile->pincode ?? '');
        $this->service_radius_km = $profile->service_radius_km ?? 10;

        if ($profile->bankAccount) {
            $this->account_holder_name = $profile->bankAccount->account_holder_name;
            $this->bank_name = $profile->bankAccount->bank_name;
            $this->ifsc_code = $profile->bankAccount->ifsc_code;
            $this->account_type = $profile->bankAccount->account_type;
            $this->upi_id = (string) ($profile->bankAccount->upi_id ?? '');
        }
    }

    public function goToStep(int $target): void
    {
        $this->resetErrorBag();
        $this->step = max(2, min(9, $target));
    }

    public function saveAndNext(KycManagementService $kycService, PartnerOnboardingService $onboarding): void
    {
        $this->resetErrorBag();
        $this->statusMessage = null;

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $profile = $user->mistriProfile()->firstOrFail();

        if ($this->step === 2) {
            $this->validate([
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'email' => ['nullable', 'email', 'max:160', 'unique:users,email,'.$user->id],
                'gender' => ['required', 'in:male,female,other'],
                'dob' => ['nullable', 'string', 'max:10'],
                'display_name' => ['nullable', 'string', 'max:120'],
            ]);

            $storageDob = IndianDate::parseDobToStorage($this->dob, 'dob');

            DB::transaction(function () use ($user, $profile, $storageDob): void {
                $user->forceFill([
                    'name' => trim(strip_tags($this->name)),
                    'email' => trim($this->email) !== '' ? strtolower(trim($this->email)) : null,
                ])->save();

                $profile->forceFill([
                    'gender' => $this->gender,
                    'dob' => $storageDob,
                    'display_name' => trim(strip_tags($this->display_name)) ?: null,
                    'onboarding_step' => max((int) $profile->onboarding_step, 3),
                    'application_status' => PartnerApplicationStatus::ProfileIncomplete,
                ])->save();
            });

            $this->step = 3;
            $this->statusMessage = 'Personal profile saved.';

            return;
        }

        if ($this->step === 3) {
            $this->validate([
                'experience_years' => ['required', 'integer', 'min:1', 'max:60'],
                'bio' => ['required', 'string', 'min:15', 'max:1000'],
                'work_description' => ['nullable', 'string', 'max:1500'],
                'languages_text' => ['nullable', 'string', 'max:200'],
            ]);

            $languages = array_values(array_filter(array_map('trim', explode(',', $this->languages_text))));

            $profile->forceFill([
                'experience_years' => (int) $this->experience_years,
                'bio' => trim(strip_tags($this->bio)),
                'work_description' => trim(strip_tags($this->work_description)) ?: null,
                'languages' => $languages !== [] ? $languages : null,
                'onboarding_step' => max((int) $profile->onboarding_step, 4),
                'application_status' => PartnerApplicationStatus::ProfileIncomplete,
            ])->save();

            $this->step = 4;
            $this->statusMessage = 'Professional details saved.';

            return;
        }

        if ($this->step === 4) {
            $this->validate([
                'selectedCategoryIds' => ['required', 'array', 'min:1'],
                'selectedCategoryIds.*' => ['integer', 'exists:service_categories,id'],
                'selectedSkillIds' => ['nullable', 'array'],
                'selectedSkillIds.*' => ['integer', 'exists:skills,id'],
            ], [
                'selectedCategoryIds.required' => 'Please select at least one service category.',
            ]);

            DB::transaction(function () use ($profile): void {
                $catSync = [];
                foreach (array_map('intval', $this->selectedCategoryIds) as $cid) {
                    $catSync[$cid] = ['is_active' => true];
                }
                $profile->categories()->sync($catSync);

                $skillSync = [];
                foreach (array_map('intval', $this->selectedSkillIds) as $sid) {
                    $skillSync[$sid] = ['proficiency_level' => 'intermediate', 'experience_years' => $this->experience_years];
                }
                $profile->skills()->sync($skillSync);

                $profile->forceFill([
                    'onboarding_step' => max((int) $profile->onboarding_step, 5),
                    'application_status' => PartnerApplicationStatus::ProfileIncomplete,
                ])->save();
            });

            $this->step = 5;
            $this->statusMessage = 'Services & skills saved.';

            return;
        }

        if ($this->step === 5) {
            DB::transaction(function () use ($profile): void {
                foreach ($this->servicePrices as $serviceId => $rawPrice) {
                    if ($rawPrice !== null && $rawPrice !== '' && is_numeric($rawPrice) && (float) $rawPrice > 0) {
                        MistriServicePrice::query()->updateOrCreate(
                            ['mistri_profile_id' => $profile->id, 'service_id' => (int) $serviceId],
                            ['price' => round((float) $rawPrice, 2), 'pricing_type' => 'fixed', 'is_active' => true]
                        );
                    }
                }

                $profile->forceFill([
                    'onboarding_step' => max((int) $profile->onboarding_step, 6),
                ])->save();
            });

            $this->step = 6;
            $this->statusMessage = 'Service pricing saved.';

            return;
        }

        if ($this->step === 6) {
            $this->validate([
                'state' => ['nullable', 'string', 'max:100'],
                'city' => ['nullable', 'string', 'max:100'],
                'pincode' => ['nullable', 'string', 'regex:/^\d{6}$/'],
                'service_radius_km' => ['nullable', 'integer', 'min:1', 'max:100'],
                'selectedAreaIds' => ['required', 'array', 'min:1'],
                'selectedAreaIds.*' => ['integer', 'exists:service_areas,id'],
            ], [
                'selectedAreaIds.required' => 'Please select at least one service area.',
            ]);

            DB::transaction(function () use ($profile): void {
                $areaSync = [];
                foreach (array_values(array_map('intval', $this->selectedAreaIds)) as $idx => $aid) {
                    $areaSync[$aid] = ['radius_km' => $this->service_radius_km ?? 10, 'is_primary' => $idx === 0];
                }
                $profile->serviceAreas()->sync($areaSync);

                $profile->forceFill([
                    'state' => trim(strip_tags($this->state)) ?: null,
                    'city' => trim(strip_tags($this->city)) ?: null,
                    'pincode' => trim($this->pincode) ?: null,
                    'service_radius_km' => $this->service_radius_km,
                    'onboarding_step' => max((int) $profile->onboarding_step, 7),
                ])->save();
            });

            $this->step = 7;
            $this->statusMessage = 'Service areas saved.';

            return;
        }

        if ($this->step === 7) {
            if ($this->documentFile instanceof UploadedFile) {
                $this->validate([
                    'documentType' => ['required', 'in:aadhaar,pan,driving_license,voter_id,trade_license'],
                    'documentNumber' => ['nullable', 'string', 'max:40'],
                    'documentFile' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
                ]);

                $kycService->uploadDocument(
                    actor: $user,
                    profileId: $profile->id,
                    file: $this->documentFile,
                    documentType: $this->documentType,
                    rawNumber: trim($this->documentNumber) !== '' ? trim($this->documentNumber) : null,
                );
                $this->documentFile = null;
            } elseif (! $profile->documents()->exists()) {
                $this->addError('documentFile', 'Please upload at least one KYC document to continue.');

                return;
            }

            $profile->forceFill(['onboarding_step' => max((int) $profile->onboarding_step, 8)])->save();
            $this->step = 8;
            $this->statusMessage = 'KYC document saved securely.';

            return;
        }

        if ($this->step === 8) {
            if ($this->account_number !== '' || ! $profile->bankAccount()->exists()) {
                $this->validate([
                    'account_holder_name' => ['required', 'string', 'min:2', 'max:120'],
                    'bank_name' => ['required', 'string', 'min:2', 'max:120'],
                    'account_number' => ['required', 'string', 'regex:/^\d{9,18}$/'],
                    'ifsc_code' => ['required', 'string', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
                    'account_type' => ['required', 'in:savings,current'],
                    'upi_id' => ['nullable', 'string', 'max:120'],
                ], [
                    'account_number.regex' => 'Account number must be 9 to 18 digits.',
                    'ifsc_code.regex' => 'Enter a valid 11-character IFSC code (e.g. HDFC0001234).',
                ]);

                $onboarding->saveBankDetails($profile, [
                    'account_holder_name' => $this->account_holder_name,
                    'bank_name' => $this->bank_name,
                    'account_number' => $this->account_number,
                    'ifsc_code' => $this->ifsc_code,
                    'account_type' => $this->account_type,
                    'upi_id' => $this->upi_id,
                ]);
                $this->account_number = '';
            }

            $this->step = 9;
            $this->statusMessage = 'Bank details saved securely.';
        }
    }

    public function submitApplication(PartnerOnboardingService $onboarding): void
    {
        $this->resetErrorBag();
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $profile = $user->mistriProfile()->firstOrFail();

        $onboarding->submitApplication($profile, $user);

        $this->redirectRoute('partner.landing');
    }

    public function render(PartnerOnboardingService $onboarding): View
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $profile = $user->mistriProfile()->with(['documents', 'bankAccount', 'categories:id,name', 'serviceAreas:id,name'])->firstOrFail();

        $categories = ServiceCategory::query()->whereNull('parent_id')->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']);
        $selectedCatIds = array_map('intval', $this->selectedCategoryIds);

        $skills = $selectedCatIds !== []
            ? Skill::query()->where('is_active', true)->whereIn('service_category_id', $selectedCatIds)->orderBy('name')->get(['id', 'name'])
            : collect();

        $services = $selectedCatIds !== []
            ? Service::query()->where('is_active', true)->whereIn('category_id', $selectedCatIds)->orderBy('name')->get(['id', 'name'])
            : collect();

        $serviceAreas = ServiceArea::query()->where('is_active', true)->with('city:id,name')->orderBy('name')->get(['id', 'city_id', 'name', 'pincode']);

        return view('livewire.partner.onboarding', [
            'user' => $user,
            'profile' => $profile,
            'categories' => $categories,
            'skills' => $skills,
            'services' => $services,
            'serviceAreas' => $serviceAreas,
            'missingSections' => $onboarding->missingSections($profile),
        ])->layout('layouts.partner');
    }
}
