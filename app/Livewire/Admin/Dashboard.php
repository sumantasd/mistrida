<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Dashboard extends Component
{
    /** @var array<string, mixed> */
    public array $dashboard = [];

    public int $dateRangeDays = 7;

    public string $search = '';

    public function mount(AdminDashboardService $dashboardService): void
    {
        $this->loadDashboard($dashboardService);
    }

    public function updatedDateRangeDays(AdminDashboardService $dashboardService): void
    {
        $this->loadDashboard($dashboardService);
    }

    public function updatedSearch(AdminDashboardService $dashboardService): void
    {
        $this->loadDashboard($dashboardService);
    }

    public function refreshData(AdminDashboardService $dashboardService): void
    {
        $this->loadDashboard($dashboardService);
    }

    public function render(): View
    {
        return view('livewire.admin.dashboard');
    }

    private function loadDashboard(AdminDashboardService $dashboardService): void
    {
        /** @var User $viewer */
        $viewer = Auth::guard('web')->user();

        $this->dashboard = $dashboardService->getDashboardData(
            viewer: $viewer,
            days: $this->dateRangeDays,
            search: $this->search,
        );
    }
}
