<?php

namespace App\Livewire\Customer;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\Media\MediaStorageService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class EditProfile extends Component
{
    use WithFileUploads;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $gender = '';
    public string $dob = '';
    public string $alternate_phone = '';
    public string $house_number = '';
    public string $street_area = '';
    public string $landmark = '';
    public string $city = '';
    public string $state = '';
    public string $pincode = '';

    /** @var UploadedFile|null */
    public $photo = null;

    public ?string $successMessage = null;

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $profile = CustomerProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['preferred_language' => 'en']
        );

        $this->name = (string) $user->name;
        $this->email = (string) ($user->email ?? '');
        $this->phone = (string) ($user->phone ?? '');
        $this->gender = (string) ($profile->gender ?? '');
        $this->dob = $profile->dob ? $profile->dob->format('Y-m-d') : '';
        $this->alternate_phone = (string) ($profile->alternate_phone ?? '');
        $this->house_number = (string) ($profile->house_number ?? '');
        $this->street_area = (string) ($profile->street_area ?? '');
        $this->landmark = (string) ($profile->landmark ?? '');
        $this->city = (string) ($profile->city ?? '');
        $this->state = (string) ($profile->state ?? '');
        $this->pincode = (string) ($profile->pincode ?? '');
    }

    public function save(MediaStorageService $media): void
    {
        $this->resetErrorBag();
        $this->successMessage = null;

        /** @var User $user */
        $user = Auth::guard('web')->user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [
                'nullable',
                'email',
                'max:160',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'gender' => ['nullable', 'in:male,female,other,prefer_not_to_say'],
            'dob' => ['nullable', 'date', 'after:1900-01-01', 'before_or_equal:today'],
            'alternate_phone' => ['nullable', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'house_number' => ['nullable', 'string', 'max:120'],
            'street_area' => ['nullable', 'string', 'max:200'],
            'landmark' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'alternate_phone.regex' => 'Please enter a valid 10-digit Indian mobile number.',
            'pincode.regex' => 'PIN code must be a valid 6-digit number.',
            'photo.max' => 'Profile photo must not exceed 5 MB.',
        ]);

        $newAvatarPath = null;
        $oldAvatarPath = $user->avatar_path;

        if ($this->photo instanceof UploadedFile) {
            $mime = strtolower((string) ($this->photo->getMimeType() ?? ''));
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw ValidationException::withMessages([
                    'photo' => 'Only JPEG, PNG, and WebP images are allowed.',
                ]);
            }

            $stored = $media->storeOptimizedImage($this->photo, 'profile');
            $newAvatarPath = $stored['path'];
        }

        $cleanName = trim(strip_tags((string) $validated['name']));
        $cleanEmail = isset($validated['email']) && trim((string) $validated['email']) !== ''
            ? strtolower(trim((string) $validated['email']))
            : null;

        $cleanAltPhone = isset($validated['alternate_phone']) && trim((string) $validated['alternate_phone']) !== ''
            ? $this->normalizeIndianPhone((string) $validated['alternate_phone'])
            : null;

        DB::transaction(function () use ($user, $cleanName, $cleanEmail, $cleanAltPhone, $validated, $newAvatarPath, $oldAvatarPath, $media): void {
            $userUpdates = [
                'name' => $cleanName,
                'email' => $cleanEmail,
            ];

            if ($newAvatarPath !== null) {
                $userUpdates['avatar_path'] = $newAvatarPath;
            }

            // Mobile number (`phone`) and `phone_verified_at` are intentionally excluded from normal profile updates.
            $user->forceFill($userUpdates)->save();

            CustomerProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'gender' => ($validated['gender'] ?? '') !== '' ? $validated['gender'] : null,
                    'dob' => ($validated['dob'] ?? '') !== '' ? $validated['dob'] : null,
                    'alternate_phone' => $cleanAltPhone,
                    'house_number' => $this->nullableTrim($validated['house_number'] ?? null),
                    'street_area' => $this->nullableTrim($validated['street_area'] ?? null),
                    'landmark' => $this->nullableTrim($validated['landmark'] ?? null),
                    'city' => $this->nullableTrim($validated['city'] ?? null),
                    'state' => $this->nullableTrim($validated['state'] ?? null),
                    'pincode' => $this->nullableTrim($validated['pincode'] ?? null),
                ]
            );

            if ($newAvatarPath !== null && $oldAvatarPath && $oldAvatarPath !== $newAvatarPath) {
                DB::afterCommit(static function () use ($media, $oldAvatarPath): void {
                    $media->deleteIfUnreferenced($oldAvatarPath);
                });
            }
        });

        Auth::guard('web')->setUser($user->fresh());
        $this->photo = null;
        $this->email = $cleanEmail ?? '';
        $this->alternate_phone = $cleanAltPhone ?? '';
        $this->successMessage = 'Your profile has been updated successfully.';
    }

    public function removeProfilePhoto(MediaStorageService $media): void
    {
        $this->resetErrorBag();
        $this->successMessage = null;

        /** @var User $user */
        $user = Auth::guard('web')->user();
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

        $this->successMessage = 'Profile photo removed. Default initials avatar restored.';
    }

    protected function nullableTrim(?string $value): ?string
    {
        $trimmed = trim(strip_tags((string) ($value ?? '')));

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function normalizeIndianPhone(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone)) ?? '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        return '+91'.$last10;
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::guard('web')->user()->fresh();

        return view('livewire.customer.edit-profile', [
            'initials' => \App\Support\CustomerAvatar::initials($user),
            'existingAvatarUrl' => \App\Support\CustomerAvatar::url($user),
        ]);
    }
}
