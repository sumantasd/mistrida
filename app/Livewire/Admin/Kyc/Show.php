<?php

namespace App\Livewire\Admin\Kyc;

use App\Models\User;
use App\Services\Admin\KycManagementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Show extends Component
{
    use WithFileUploads;

    public int $profileId;

    public string $approvalNotes = '';

    public string $rejectionReason = '';

    public bool $showRejectModal = false;

    public string $documentType = 'nid_front';

    public string $documentNumber = '';

    public $documentFile = null;

    public ?string $flashSuccess = null;

    public function mount(int $profileId, KycManagementService $service): void
    {
        $this->profileId = $profileId;
        $service->findProfileForVerification($this->actor(), $this->profileId);
    }

    public function uploadDocument(KycManagementService $service): void
    {
        $actor = $this->actor();
        $service->authorizeActor($actor);

        $this->validate([
            'documentType' => ['required', 'string', Rule::in(KycManagementService::ALLOWED_DOCUMENT_TYPES)],
            'documentNumber' => ['nullable', 'string', 'max:60'],
            'documentFile' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $service->uploadDocument(
            actor: $actor,
            profileId: $this->profileId,
            file: $this->documentFile,
            documentType: $this->documentType,
            rawNumber: $this->documentNumber,
        );

        $this->documentNumber = '';
        $this->documentFile = null;
        $this->flashSuccess = 'KYC document uploaded securely to private storage.';
    }

    public function approveKyc(KycManagementService $service): void
    {
        $service->approveKyc($this->actor(), $this->profileId, $this->approvalNotes);
        $this->approvalNotes = '';
        $this->flashSuccess = 'Mistri KYC application approved.';
    }

    public function openRejectModal(): void
    {
        $this->resetErrorBag();
        $this->showRejectModal = true;
    }

    public function rejectKyc(KycManagementService $service): void
    {
        $this->validate([
            'rejectionReason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $service->rejectKyc($this->actor(), $this->profileId, $this->rejectionReason);
        $this->rejectionReason = '';
        $this->showRejectModal = false;
        $this->flashSuccess = 'Mistri KYC application rejected.';
    }

    public function closeModals(): void
    {
        $this->showRejectModal = false;
    }

    public function render(KycManagementService $service): View
    {
        return view('livewire.admin.kyc.show', [
            'profile' => $service->findProfileForVerification($this->actor(), $this->profileId),
            'documentTypes' => KycManagementService::ALLOWED_DOCUMENT_TYPES,
        ]);
    }

    private function actor(): User
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if ($user === null) {
            abort(403, 'Unauthorized.');
        }

        return $user;
    }
}
