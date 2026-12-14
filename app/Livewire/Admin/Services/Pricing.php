<?php

namespace App\Livewire\Admin\Services;

use App\Models\Service;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Pricing extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingServiceId = null;

    public string $editingServiceName = '';

    public string $pricing_type = 'fixed';

    public string $base_price = '0.00';

    public string $min_price = '';

    public string $max_price = '';

    public string $inspection_fee = '0.00';

    public string $notes = '';

    public ?string $flashSuccess = null;

    public function mount(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'service_pricing.manage');
    }

    public function openEdit(int $serviceId, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'service_pricing.manage');
        $srv = Service::query()->findOrFail($serviceId);
        $this->resetErrorBag();
        $this->editingServiceId = $srv->id;
        $this->editingServiceName = $srv->name;
        $this->pricing_type = $srv->pricing_type;
        $this->base_price = (string) $srv->base_price;
        $this->min_price = $srv->min_price !== null ? (string) $srv->min_price : '';
        $this->max_price = $srv->max_price !== null ? (string) $srv->max_price : '';
        $this->inspection_fee = (string) $srv->inspection_fee;
        $this->notes = '';
        $this->showModal = true;
    }

    public function savePricing(ServiceCatalogService $service): void
    {
        $validated = $this->validate([
            'pricing_type' => ['required', Rule::in(Service::PRICING_TYPES)],
            'base_price' => ['required', 'numeric', 'min:0'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'inspection_fee' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $service->updateServicePricing($this->actor(), $this->editingServiceId, $validated);
        $this->flashSuccess = "Pricing updated for [{$updated->name}].";
        $this->showModal = false;
    }

    public function render(ServiceCatalogService $service): View
    {
        $service->authorize($this->actor(), 'service_pricing.manage');

        $services = Service::query()
            ->with(['category:id,name', 'pricingHistories' => fn ($q) => $q->limit(3)])
            ->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->orderBy('name')
            ->paginate(10);

        return view('livewire.admin.services.pricing', [
            'services' => $services,
            'pricingTypes' => Service::PRICING_TYPES,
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
