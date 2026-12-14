<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\User;
use App\Services\Admin\MistriPerformanceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Performance extends Component
{
    use WithPagination;

    public string $search = '';

    public string $sortBy = 'total_jobs_completed';

    public string $sortDir = 'desc';

    public function mount(MistriPerformanceService $service): void
    {
        $service->authorizeActor($this->actor());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(MistriPerformanceService $service): View
    {
        return view('livewire.admin.mistris.performance', [
            'mistris' => $service->paginatePerformance($this->actor(), $this->search, $this->sortBy, $this->sortDir, 10),
            'availability' => $service->moduleAvailability(),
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
