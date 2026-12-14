<?php

namespace App\Livewire\Admin\Locations;

use App\Models\City;
use App\Services\Admin\LocationManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Cities extends Component
{
    use WithPagination;

    public string $search = '';
    public string $stateFilter = '';
    public string $districtFilter = '';
    public string $statusFilter = '';

    #[Url(as: 'create')]
    public bool $showModal = false;

    public ?int $editingId = null;
    public string $name = '';
    public string $district = '';
    public string $state = '';
    public bool $isActive = true;

    public ?int $confirmDeleteId = null;
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('locations.manage'), 403);
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'stateFilter', 'districtFilter', 'statusFilter'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $cityId): void
    {
        $this->resetMessages();
        $city = City::query()->findOrFail($cityId);
        $this->editingId = $city->id;
        $this->name = $city->name;
        $this->district = (string) ($city->district ?? '');
        $this->state = $city->state;
        $this->isActive = $city->is_active;
        $this->showModal = true;
    }

    public function save(LocationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('locations.manage'), 403);

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'state' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        try {
            $city = $this->editingId ? City::query()->findOrFail($this->editingId) : null;
            $saved = $service->saveCity([
                'name' => $this->name,
                'district' => $this->district,
                'state' => $this->state,
                'is_active' => $this->isActive,
            ], auth()->user(), $city);

            $this->showModal = false;
            $this->resetForm();
            $this->flashMessage = "City '{$saved->name}' saved.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function toggleStatus(int $cityId, LocationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('locations.manage'), 403);
        $city = City::query()->findOrFail($cityId);
        $updated = $service->toggleCityStatus($city, auth()->user());
        $this->flashMessage = "City '{$updated->name}' is now ".($updated->is_active ? 'active' : 'inactive').'.';
    }

    public function confirmDelete(int $cityId): void
    {
        $this->resetMessages();
        $this->confirmDeleteId = $cityId;
    }

    public function deleteConfirmed(LocationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('locations.manage'), 403);

        try {
            $city = City::query()->findOrFail($this->confirmDeleteId);
            $service->deleteCity($city, auth()->user());
            $this->confirmDeleteId = null;
            $this->flashMessage = 'City deleted.';
        } catch (ValidationException $e) {
            $this->confirmDeleteId = null;
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    protected function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->district = '';
        $this->state = '';
        $this->isActive = true;
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(LocationManagementService $service): View
    {
        return view('livewire.admin.locations.cities', [
            'cities' => $service->paginateCities([
                'search' => $this->search,
                'state' => $this->stateFilter,
                'district' => $this->districtFilter,
                'status' => $this->statusFilter,
            ]),
            'states' => $service->distinctStates(),
            'districts' => $service->distinctDistricts($this->stateFilter),
        ]);
    }
}
