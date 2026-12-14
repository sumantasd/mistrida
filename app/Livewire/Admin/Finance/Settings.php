<?php

namespace App\Livewire\Admin\Finance;

use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Settings extends Component
{
    public string $currency = 'INR';
    public bool $cashOnServiceEnabled = true;
    public bool $onlineGatewayEnabled = false;
    public string $minimumPayoutAmount = '100.00';
    public string $payoutScheduleNote = '';
    public int $refundWindowDays = 7;
    public ?string $flashMessage = null;

    public function mount(FinanceService $financeService): void
    {
        $settings = $financeService->getFinanceSettings();
        $this->currency = $settings['currency'];
        $this->cashOnServiceEnabled = $settings['cash_on_service_enabled'];
        $this->onlineGatewayEnabled = $settings['online_gateway_enabled'];
        $this->minimumPayoutAmount = number_format((float) $settings['minimum_payout_amount'], 2, '.', '');
        $this->payoutScheduleNote = $settings['payout_schedule_note'];
        $this->refundWindowDays = (int) $settings['refund_window_days'];
    }

    public function save(FinanceService $financeService): void
    {
        $this->validate([
            'currency' => ['required', 'string', 'size:3'],
            'minimumPayoutAmount' => ['required', 'numeric', 'min:0'],
            'payoutScheduleNote' => ['required', 'string', 'max:500'],
            'refundWindowDays' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        $financeService->updateFinanceSettings([
            'currency' => $this->currency,
            'cash_on_service_enabled' => $this->cashOnServiceEnabled,
            'online_gateway_enabled' => $this->onlineGatewayEnabled,
            'minimum_payout_amount' => (float) $this->minimumPayoutAmount,
            'payout_schedule_note' => $this->payoutScheduleNote,
            'refund_window_days' => $this->refundWindowDays,
        ], auth()->user());

        $this->flashMessage = 'Financial settings updated.';
    }

    public function render(): View
    {
        return view('livewire.admin.finance.settings');
    }
}
