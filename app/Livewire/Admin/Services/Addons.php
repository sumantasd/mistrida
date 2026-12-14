<?php

namespace App\Livewire\Admin\Services;

use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Addons extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $price = '0.00';

    public bool $is_active = true;

    public string $assignServiceId = '';

    /** @var list<int> */
    public array $selectedAddonIds = [];

    public ?string $flashSuccess = null;

    public function mount(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
    }

    public function saveAddon(ServiceCatalogService $service): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $addon = $service->saveAddon($this->actor(), $this->editingId, $validated);
        $this->flashSuccess = "Add-on [{$addon->name}] saved.";
        $this->reset(['editingId', 'name', 'description']);
        $this->price = '0.00';
        $this->is_active = true;
    }

    public function editAddon(int $id, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
        $addon = ServiceAddon::query()->findOrFail($id);
        $this->editingId = $addon->id;
        $this->name = $addon->name;
        $this->description = (string) ($addon->description ?? '');
        $this->price = (string) $addon->price;
        $this->is_active = $addon->is_active;
    }

    public function deleteAddon(int $id, ServiceCatalogService $service): void
    {
        $service->deleteAddon($this->actor(), $id);
        $this->flashSuccess = 'Add-on deleted.';
    }

    public function updatedAssignServiceId(): void
    {
        if ($this->assignServiceId === '') {
            $this->selectedAddonIds = [];

            return;
        }
        $srv = Service::query()->with('addons:id')->find((int) $this->assignServiceId);
        $this->selectedAddonIds = $srv ? $srv->addons->pluck('id')->map(fn ($i) => (int) $i)->all() : [];
    }

    public function assignToService(ServiceCatalogService $service): void
    {
        $this->validate(['assignServiceId' => ['required', 'integer', 'exists:services,id']]);
        $srv = $service->syncServiceAddons($this->actor(), (int) $this->assignServiceId, $this->selectedAddonIds);
        $this->flashSuccess = "Add-ons updated for [{$srv->name}].";
    }

    public function render(ServiceCatalogService $service): View
    {
        return view('livewire.admin.services.addons', [
            'addons' => $service->paginateAddons($this->actor(), $this->search, 10),
            'allAddons' => ServiceAddon::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'price']),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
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
