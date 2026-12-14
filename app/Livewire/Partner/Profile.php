<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Profile extends Component
{
    use ResolvesPartnerProfile;

    public string $name = '';
    public string $email = '';
    public string $gender = 'male';
    public int $experienceYears = 0;
    public string $bio = '';
    public string $serviceAreaSummary = '';
    public ?string $flashMessage = null;

    public function mount(): void
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile();

        $this->name = (string) $user->name;
        $this->email = (string) ($user->email ?? '');
        $this->gender = (string) ($profile->gender ?: 'other');
        $this->experienceYears = (int) ($profile->experience_years ?? 0);
        $this->bio = (string) ($profile->bio ?? '');
        $this->serviceAreaSummary = (string) ($profile->service_area_summary ?? '');
    }

    public function save(): void
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile();

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'experienceYears' => ['required', 'integer', 'min:0', 'max:60'],
            'bio' => ['nullable', 'string', 'max:1500'],
            'serviceAreaSummary' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($user, $profile, $validated): void {
            $user->update([
                'name' => trim($validated['name']),
                'email' => trim((string) ($validated['email'] ?? '')) !== '' ? trim((string) $validated['email']) : null,
            ]);

            $profile->update([
                'gender' => $validated['gender'],
                'experience_years' => $validated['experienceYears'],
                'bio' => trim((string) ($validated['bio'] ?? '')) ?: null,
                'service_area_summary' => trim((string) ($validated['serviceAreaSummary'] ?? '')) ?: null,
            ]);
        });

        $this->flashMessage = 'Profile updated successfully.';
    }

    public function render(): View
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile()->load(['skills:id,name']);

        return view('livewire.partner.profile', [
            'user' => $user,
            'profile' => $profile,
        ])->title('Partner Profile | Mistri Da');
    }
}
