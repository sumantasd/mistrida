<?php

namespace App\Livewire\Admin\Kyc;

use App\Models\User;
use App\Services\Admin\KycManagementService;
use App\Services\Partner\PartnerOnboardingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    public bool $showChangesModal = false;

    public string $correctionSection = 'General';

    public string $correctionReason = '';

    public string $documentType = 'nid_front';

    public string $documentNumber = '';

    public $documentFile = null;

    public array $docRejectionReasons = [];

    public string $bankRejectionReason = '';

    public string $suspensionReason = '';

    public ?string $flashSuccess = null;

    public ?string $flashError = null;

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
        $this->flashError = null;
        $service->approveKyc($this->actor(), $this->profileId, $this->approvalNotes);
        $this->approvalNotes = '';
        $this->flashSuccess = 'Mistri KYC application approved.';
    }

    public function approveApplication(KycManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->approveApplication($this->actor(), $this->profileId, $this->approvalNotes);
            $this->approvalNotes = '';
            $this->flashSuccess = 'Partner application approved and activated.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function verifyDocument(int $documentId, KycManagementService $service): void
    {
        $this->flashError = null;
        $service->verifyDocument($this->actor(), $this->profileId, $documentId);
        $this->flashSuccess = 'KYC document verified.';
    }

    public function rejectDocument(int $documentId, KycManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->rejectDocument($this->actor(), $this->profileId, $documentId, $this->docRejectionReasons[$documentId] ?? '');
            unset($this->docRejectionReasons[$documentId]);
            $this->flashSuccess = 'KYC document rejected.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function verifyBankAccount(KycManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->verifyBankAccount($this->actor(), $this->profileId);
            $this->flashSuccess = 'Bank account verified.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function rejectBankAccount(KycManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->rejectBankAccount($this->actor(), $this->profileId, $this->bankRejectionReason);
            $this->bankRejectionReason = '';
            $this->flashSuccess = 'Bank account verification rejected.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function suspendPartner(KycManagementService $service): void
    {
        $this->flashError = null;
        try {
            $service->suspendPartner($this->actor(), $this->profileId, $this->suspensionReason);
            $this->suspensionReason = '';
            $this->flashSuccess = 'Partner suspended.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function reactivatePartner(KycManagementService $service): void
    {
        $this->flashError = null;
        $service->reactivatePartner($this->actor(), $this->profileId);
        $this->flashSuccess = 'Partner reactivated.';
    }

    public function openRejectModal(): void
    {
        $this->resetErrorBag();
        $this->showRejectModal = true;
    }

    public function openChangesModal(): void
    {
        $this->resetErrorBag();
        $this->showChangesModal = true;
    }

    public function requestChanges(KycManagementService $service): void
    {
        $this->flashError = null;
        $this->validate([
            'correctionSection' => ['required', 'string', 'max:80'],
            'correctionReason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $service->requestChanges($this->actor(), $this->profileId, $this->correctionSection, $this->correctionReason);
            $this->correctionReason = '';
            $this->correctionSection = 'General';
            $this->showChangesModal = false;
            $this->flashSuccess = 'Application returned to Partner for correction.';
        } catch (ValidationException $e) {
            $this->flashError = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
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
        $this->showChangesModal = false;
    }

    public function render(KycManagementService $service, PartnerOnboardingService $onboarding): View
    {
        $profile = $service->findProfileForVerification($this->actor(), $this->profileId);

        return view('livewire.admin.kyc.show', [
            'profile' => $profile,
            'completion' => $onboarding->completionSummary($profile),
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
