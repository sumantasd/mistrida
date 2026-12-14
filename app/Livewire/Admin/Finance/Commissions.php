<?php

namespace App\Livewire\Admin\Finance;

use App\Models\CommissionRule;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Commissions extends Component
{
    use WithPagination;

    public string $categoryId = '';
    public string $serviceId = '';
    public string $commissionType = 'percentage';
    public string $commissionValue = '';
    public bool $isActive = true;
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function saveRule(FinanceService $financeService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        $this->validate([
            'commissionType' => ['required', 'in:percentage,fixed'],
            'commissionValue' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $financeService->saveCommissionRule([
                'category_id' => $this->categoryId !== '' ? (int) $this->categoryId : null,
                'service_id' => $this->serviceId !== '' ? (int) $this->serviceId : null,
                'commission_type' => $this->commissionType,
                'commission_value' => (float) $this->commissionValue,
                'is_active' => $this->isActive,
            ], auth()->user());

            $this->commissionValue = '';
            $this->flashMessage = 'Commission rule saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function render(): View
    {
        return view('livewire.admin.finance.commissions', [
            'rules' => CommissionRule::query()->with(['category:id,name', 'service:id,name', 'creator:id,name'])->latest('id')->paginate(15),
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
