<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Services\Admin\KycManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.partner')]
class Kyc extends Component
{
    use ResolvesPartnerProfile;
    use WithFileUploads;

    public string $documentType = 'aadhaar';
    public string $documentNumber = '';
    public mixed $documentFile = null;
    public ?string $flashMessage = null;

    public function uploadDocument(KycManagementService $kycService): void
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile();

        $this->validate([
            'documentType' => ['required', Rule::in(KycManagementService::ALLOWED_DOCUMENT_TYPES)],
            'documentNumber' => ['nullable', 'string', 'max:50'],
            'documentFile' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $kycService->uploadDocument(
            actor: $user,
            profileId: $profile->id,
            file: $this->documentFile,
            documentType: $this->documentType,
            rawNumber: trim($this->documentNumber) !== '' ? trim($this->documentNumber) : null,
        );

        $this->reset(['documentNumber', 'documentFile']);
        $this->flashMessage = 'KYC document uploaded securely and queued for admin review.';
    }

    public function render(): View
    {
        $profile = $this->partnerProfile()->load(['documents', 'verificationLogs']);

        return view('livewire.partner.kyc', [
            'profile' => $profile,
        ])->title('KYC & Documents | Mistri Da');
    }
}
