<?php

namespace App\Livewire\Admin\Finance;

use App\Models\Booking;
use App\Models\CommissionRule;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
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
    public string $partnerId = '';
    public string $commissionType = 'percentage';
    public string $commissionValue = '';
    public bool $isActive = true;
    public string $search = '';
    public string $scopeFilter = '';
    public string $lookupPartnerId = '';
    public string $lookupServiceId = '';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedScopeFilter(): void
    {
        $this->resetPage();
    }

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
                'partner_id' => $this->partnerId !== '' ? (int) $this->partnerId : null,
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

    public function render(FinanceService $financeService): View
    {
        $query = CommissionRule::query()
            ->with(['category:id,name', 'service:id,name', 'partner:id,name,phone', 'creator:id,name'])
            ->latest('id');

        if ($this->scopeFilter === 'partner_service') {
            $query->whereNotNull('partner_id')->whereNotNull('service_id');
        } elseif ($this->scopeFilter === 'partner_category') {
            $query->whereNotNull('partner_id')->whereNull('service_id')->whereNotNull('category_id');
        } elseif ($this->scopeFilter === 'partner_global') {
            $query->whereNotNull('partner_id')->whereNull('service_id')->whereNull('category_id');
        } elseif ($this->scopeFilter === 'service') {
            $query->whereNull('partner_id')->whereNotNull('service_id');
        } elseif ($this->scopeFilter === 'category') {
            $query->whereNull('partner_id')->whereNull('service_id')->whereNotNull('category_id');
        } elseif ($this->scopeFilter === 'global') {
            $query->whereNull('partner_id')->whereNull('service_id')->whereNull('category_id');
        }

        if (trim($this->search) !== '') {
            $like = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereHas('partner', fn ($pq) => $pq->where('name', 'like', $like)->orWhere('phone', 'like', $like))
                    ->orWhereHas('service', fn ($sq) => $sq->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
            });
        }

        $resolvedLookupRule = null;
        if ($this->lookupServiceId !== '') {
            $svc = Service::query()->find((int) $this->lookupServiceId);
            if ($svc) {
                $mockBooking = new Booking([
                    'mistri_id' => $this->lookupPartnerId !== '' ? (int) $this->lookupPartnerId : null,
                    'service_id' => $svc->id,
                ]);
                $mockBooking->setRelation('service', $svc);
                $resolvedLookupRule = $financeService->resolveActiveRuleForBooking($mockBooking);
            }
        }

        return view('livewire.admin.finance.commissions', [
            'rules' => $query->paginate(15),
            'resolvedLookupRule' => $resolvedLookupRule,
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
            'partners' => User::query()->role('mistri')->orderBy('name')->get(['id', 'name', 'phone']),
        ]);
    }
}
