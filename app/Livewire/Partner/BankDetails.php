<?php

namespace App\Livewire\Partner;

use App\Models\User;
use App\Services\Partner\PartnerOnboardingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class BankDetails extends Component
{
    public string $account_holder_name = '';
    public string $bank_name = '';
    public string $account_number = '';
    public string $ifsc_code = '';
    public string $account_type = 'savings';
    public string $upi_id = '';
    public ?string $flashSuccess = null;

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $bank = $user->mistriProfile?->bankAccount;

        if ($bank) {
            $this->account_holder_name = $bank->account_holder_name;
            $this->bank_name = $bank->bank_name;
            $this->ifsc_code = $bank->ifsc_code;
            $this->account_type = $bank->account_type;
            $this->upi_id = (string) ($bank->upi_id ?? '');
        }
    }

    public function save(PartnerOnboardingService $onboarding): void
    {
        $this->resetErrorBag();
        $this->flashSuccess = null;

        $this->validate([
            'account_holder_name' => ['required', 'string', 'min:2', 'max:120'],
            'bank_name' => ['required', 'string', 'min:2', 'max:120'],
            'account_number' => ['required', 'string', 'regex:/^\d{9,18}$/'],
            'ifsc_code' => ['required', 'string', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'account_type' => ['required', 'in:savings,current'],
            'upi_id' => ['nullable', 'string', 'max:120'],
        ]);

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $profile = $user->mistriProfile()->firstOrFail();

        $onboarding->saveBankDetails($profile, [
            'account_holder_name' => $this->account_holder_name,
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'ifsc_code' => $this->ifsc_code,
            'account_type' => $this->account_type,
            'upi_id' => $this->upi_id,
        ]);

        $this->account_number = '';
        $this->flashSuccess = 'Bank details saved securely.';
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();

        return view('livewire.partner.bank-details', [
            'bank' => $user->mistriProfile?->bankAccount,
        ])->layout('layouts.partner');
    }
}
