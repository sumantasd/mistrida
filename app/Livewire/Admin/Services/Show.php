<?php

namespace App\Livewire\Admin\Services;

use App\Models\Service;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Show extends Component
{
    public int $serviceId;

    public function mount(int $serviceId, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
        $this->serviceId = $serviceId;
        Service::query()->findOrFail($this->serviceId);
    }

    public function render(ServiceCatalogService $service): View
    {
        $service->authorize($this->actor(), 'services.manage');
        $srv = Service::query()
            ->with(['category:id,name', 'subcategory:id,name', 'addons', 'faqs', 'pricingHistories.actor:id,name'])
            ->findOrFail($this->serviceId);

        return view('livewire.admin.services.show', ['service' => $srv]);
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
