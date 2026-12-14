<?php

namespace App\Livewire\Admin\Finance;

use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Reports extends Component
{
    public string $fromDate = '';
    public string $toDate = '';

    public function render(FinanceService $financeService): View
    {
        return view('livewire.admin.finance.reports', [
            'summary' => $financeService->getReportSummary(
                $this->fromDate !== '' ? $this->fromDate : null,
                $this->toDate !== '' ? $this->toDate : null
            ),
            'currency' => $financeService->getFinanceSettings()['currency'],
        ]);
    }
}
