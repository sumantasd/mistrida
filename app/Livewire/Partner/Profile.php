<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Services\Media\MediaStorageService;
use App\Services\Partner\PartnerOnboardingService;
use App\Support\CustomerAvatar;
use App\Support\IndianDate;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.partner')]
class Profile extends Component
{
    use ResolvesPartnerProfile;
    use WithFileUploads;

    public string $name = '';
    public string $displayName = '';
    public string $email = '';
    public string $phone = '';
    public string $alternatePhone = '';
    public string $gender = 'male';
    public string $dob = '';
    public string $preferredLanguage = 'en';

    public string $headline = '';
    public int $experienceYears = 0;
    public string $bio = '';
    public string $workDescription = '';
    public string $workHistory = '';
    public string $languagesText = '';

    public string $addressLine = '';
    public string $serviceAreaSummary = '';
    public string $city = '';
    public string $state = '';
    public string $pincode = '';

    /** @var UploadedFile|null */
    public $photo = null;

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile();

        $this->name = (string) $user->name;
        $this->displayName = (string) ($profile->display_name ?? '');
        $this->email = (string) ($user->email ?? '');
        $this->phone = (string) ($user->phone ?? '');
        $this->alternatePhone = (string) ($profile->alternate_phone ?? '');
        $this->gender = (string) ($profile->gender ?: 'other');
        $this->dob = IndianDate::formatForDisplay($profile->dob);
        $this->preferredLanguage = (string) ($profile->preferred_language ?: 'en');

        $this->headline = (string) ($profile->headline ?? '');
        $this->experienceYears = (int) ($profile->experience_years ?? 0);
        $this->bio = (string) ($profile->bio ?? '');
        $this->workDescription = (string) ($profile->work_description ?? '');
        $this->workHistory = (string) ($profile->work_history ?? '');
        $this->languagesText = is_array($profile->languages) ? implode(', ', $profile->languages) : '';

        $this->addressLine = (string) ($profile->address_line ?? '');
        $this->serviceAreaSummary = (string) ($profile->service_area_summary ?? '');
        $this->city = (string) ($profile->city ?? '');
        $this->state = (string) ($profile->state ?? '');
        $this->pincode = (string) ($profile->pincode ?? '');
    }

    public function save(MediaStorageService $media, PartnerOnboardingService $onboarding): void
    {
        $this->resetErrorBag();
        $this->flashMessage = null;

        $user = $this->partnerUser();
        $profile = $this->partnerProfile();

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'displayName' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'alternatePhone' => ['nullable', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'dob' => ['nullable', 'string', 'max:10'],
            'preferredLanguage' => ['required', Rule::in(['en', 'hi', 'bn'])],
            'headline' => ['nullable', 'string', 'max:160'],
            'experienceYears' => ['required', 'integer', 'min:0', 'max:60'],
            'bio' => ['nullable', 'string', 'max:1500'],
            'workDescription' => ['nullable', 'string', 'max:2000'],
            'workHistory' => ['nullable', 'string', 'max:2000'],
            'languagesText' => ['nullable', 'string', 'max:250'],
            'addressLine' => ['nullable', 'string', 'max:255'],
            'serviceAreaSummary' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'alternatePhone.regex' => 'Alternate phone must be a valid 10-digit Indian mobile number.',
            'pincode.regex' => 'PIN code must be a valid 6-digit number.',
            'photo.max' => 'Profile photo must not exceed 5 MB.',
        ]);

        $newAvatarPath = null;
        $oldAvatarPath = $user->avatar_path;

        if ($this->photo instanceof UploadedFile) {
            $mime = strtolower((string) ($this->photo->getMimeType() ?? ''));
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw ValidationException::withMessages(['photo' => 'Only JPEG, PNG, and WebP images are allowed.']);
            }
            $newAvatarPath = $media->storeOptimizedImage($this->photo, 'profile')['path'];
        }

        $cleanAltPhone = trim((string) ($validated['alternatePhone'] ?? '')) !== ''
            ? $onboarding->normalizePhone((string) $validated['alternatePhone'])
            : null;

        $languages = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['languagesText'] ?? '')))));

        DB::transaction(function () use ($user, $profile, $validated, $newAvatarPath, $oldAvatarPath, $cleanAltPhone, $languages, $media): void {
            $userUpdates = [
                'name' => trim(strip_tags($validated['name'])),
                'email' => trim((string) ($validated['email'] ?? '')) !== '' ? strtolower(trim((string) $validated['email'])) : null,
            ];
            if ($newAvatarPath !== null) {
                $userUpdates['avatar_path'] = $newAvatarPath;
            }

            // Registered mobile (`phone`) is intentionally excluded from profile updates.
            $user->forceFill($userUpdates)->save();

            $storageDob = IndianDate::parseDobToStorage($validated['dob'] ?? null, 'dob');

            $profile->update([
                'display_name' => trim(strip_tags((string) ($validated['displayName'] ?? ''))) ?: null,
                'gender' => $validated['gender'],
                'dob' => $storageDob,
                'alternate_phone' => $cleanAltPhone,
                'preferred_language' => $validated['preferredLanguage'],
                'headline' => trim(strip_tags((string) ($validated['headline'] ?? ''))) ?: null,
                'experience_years' => $validated['experienceYears'],
                'bio' => trim(strip_tags((string) ($validated['bio'] ?? ''))) ?: null,
                'work_description' => trim(strip_tags((string) ($validated['workDescription'] ?? ''))) ?: null,
                'work_history' => trim(strip_tags((string) ($validated['workHistory'] ?? ''))) ?: null,
                'languages' => $languages !== [] ? $languages : null,
                'address_line' => trim(strip_tags((string) ($validated['addressLine'] ?? ''))) ?: null,
                'service_area_summary' => trim(strip_tags((string) ($validated['serviceAreaSummary'] ?? ''))) ?: null,
                'city' => trim(strip_tags((string) ($validated['city'] ?? ''))) ?: null,
                'state' => trim(strip_tags((string) ($validated['state'] ?? ''))) ?: null,
                'pincode' => trim((string) ($validated['pincode'] ?? '')) ?: null,
            ]);

            if ($newAvatarPath !== null && $oldAvatarPath && $oldAvatarPath !== $newAvatarPath) {
                DB::afterCommit(static function () use ($media, $oldAvatarPath): void {
                    $media->deleteIfUnreferenced($oldAvatarPath);
                });
            }
        });

        Auth::guard('web')->setUser($user->fresh());
        $this->photo = null;
        $this->alternatePhone = $cleanAltPhone ?? '';
        $this->flashMessage = 'Profile updated successfully.';
    }

    public function removeProfilePhoto(MediaStorageService $media): void
    {
        $user = $this->partnerUser();
        $oldPath = $user->avatar_path;
        $this->photo = null;

        if ($oldPath) {
            DB::transaction(function () use ($user, $oldPath, $media): void {
                $user->forceFill(['avatar_path' => null])->save();
                DB::afterCommit(static function () use ($media, $oldPath): void {
                    $media->deleteIfUnreferenced($oldPath);
                });
            });
            Auth::guard('web')->setUser($user->fresh());
        }

        $this->flashMessage = 'Profile photo removed.';
    }

    public function render(PartnerOnboardingService $onboarding): View
    {
        $user = $this->partnerUser()->fresh();
        $profile = $this->partnerProfile()->load(['skills:id,name']);

        return view('livewire.partner.profile', [
            'user' => $user,
            'profile' => $profile,
            'uploadedPhotoUrl' => CustomerAvatar::url($user),
            'completion' => $onboarding->completionSummary($profile),
        ])->title('Partner Profile | Mistri Da');
    }
}
