<?php

namespace App\Livewire\Admin\Reports;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ReportsAnalyticsService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'overview';

    public string $preset = '30d';
    public string $dateFrom = '';
    public string $dateTo = '';
    public string $statusFilter = '';
    public string $serviceFilter = '';
    public string $categoryFilter = '';
    public string $mistriFilter = '';
    public string $gatewayFilter = '';
    public string $granularity = 'daily';
    public string $exportType = 'bookings';

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    public function setPreset(string $preset): void
    {
        $this->preset = $preset;
        if ($preset !== 'custom') {
            $this->dateFrom = '';
            $this->dateTo = '';
        }
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->preset = 'custom';
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->preset = 'custom';
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingServiceFilter(): void
    {
        $this->resetPage();
    }

    public function updatingCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatingMistriFilter(): void
    {
        $this->resetPage();
    }

    public function updatingGatewayFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentFilters(): array
    {
        return [
            'preset' => $this->preset,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'status' => $this->statusFilter,
            'service_id' => $this->serviceFilter,
            'category_id' => $this->categoryFilter,
            'mistri_id' => $this->mistriFilter,
            'gateway_key' => $this->gatewayFilter,
            'granularity' => $this->granularity,
        ];
    }

    public function getExportUrlProperty(): string
    {
        $type = in_array($this->activeTab, ReportsAnalyticsService::EXPORT_TYPES, true)
            ? $this->activeTab
            : $this->exportType;

        return route('admin.reports.export', array_filter(array_merge($this->currentFilters(), [
            'type' => $type,
        ])));
    }

    public function render(ReportsAnalyticsService $service): View
    {
        $filters = $this->currentFilters();
        $range = $service->resolveDateRange($filters);

        $data = match ($this->activeTab) {
            'bookings' => $service->getBookingReport($filters, 15),
            'revenue' => $service->getRevenueReport($filters),
            'customers' => $service->getCustomerReport($filters, 15),
            'mistris' => $service->getMistriPerformanceReport($filters, 15),
            'services' => $service->getServiceCategoryReport($filters),
            'payments' => $service->getPaymentReport($filters, 15),
            'subscriptions' => $service->getSubscriptionReport($filters),
            'offers' => $service->getOffersCouponReport($filters),
            'support_reviews' => $service->getSupportReviewReport($filters),
            'export' => ['export_types' => ReportsAnalyticsService::EXPORT_TYPES],
            default => $service->getOverviewReport($filters),
        };

        return view('livewire.admin.reports.index', [
            'range' => $range,
            'reportData' => $data,
            'servicesList' => Service::query()->orderBy('name')->get(['id', 'name']),
            'categoriesList' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'mistrisList' => User::query()->role('mistri')->orderBy('name')->get(['id', 'name']),
            'exportUrl' => $this->exportUrl,
        ]);
    }
}
