<?php

namespace App\Livewire\Admin\Locations;

use App\Models\City;
use App\Models\ServiceArea;
use App\Services\Admin\LocationManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ServiceAreas extends Component
{
    use WithPagination;

    public string $search = '';
    public string $cityFilter = '';
    public string $statusFilter = '';

    #[Url(as: 'create')]
    public bool $showModal = false;

    public ?int $editingId = null;
    public string $cityId = '';
    public string $name = '';
    public string $pincode = '';
    public string $latitude = '';
    public string $longitude = '';
    public string $radiusKm = '5.00';
    public bool $isActive = true;

    public ?int $confirmDeleteId = null;
    public ?int $viewingMistrisAreaId = null;
    public ?string $viewingMistrisAreaName = null;

    /** @var array<int, array<string, mixed>> */
    public array $assignedMistris = [];

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('locations.manage'), 403);
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'cityFilter', 'statusFilter'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $areaId): void
    {
        $this->resetMessages();
        $area = ServiceArea::query()->findOrFail($areaId);
        $this->editingId = $area->id;
        $this->cityId = (string) $area->city_id;
        $this->name = $area->name;
        $this->pincode = (string) ($area->pincode ?? '');
        $this->latitude = $area->latitude !== null ? (string) $area->latitude : '';
        $this->longitude = $area->longitude !== null ? (string) $area->longitude : '';
        $this->radiusKm = (string) $area->radius_km;
        $this->isActive = $area->is_active;
        $this->showModal = true;
    }

    public function save(LocationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('locations.manage'), 403);

        $this->validate([
            'cityId' => ['required', 'integer', 'exists:cities,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'pincode' => ['nullable', 'string', 'max:12'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'radiusKm' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);

        try {
            $area = $this->editingId ? ServiceArea::query()->findOrFail($this->editingId) : null;
            $saved = $service->saveServiceArea([
                'city_id' => (int) $this->cityId,
                'name' => $this->name,
                'pincode' => $this->pincode,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'radius_km' => $this->radiusKm,
                'is_active' => $this->isActive,
            ], auth()->user(), $area);

            $this->showModal = false;
            $this->resetForm();
            $this->flashMessage = "Service area '{$saved->name}' saved.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function toggleStatus(int $areaId, LocationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('locations.manage'), 403);
        $area = ServiceArea::query()->findOrFail($areaId);
        $updated = $service->toggleServiceAreaStatus($area, auth()->user());
        $this->flashMessage = "Service area '{$updated->name}' is now ".($updated->is_active ? 'active' : 'inactive').'.';
    }

    public function viewMistris(int $areaId, LocationManagementService $service): void
    {
        $this->resetMessages();
        $area = ServiceArea::query()->findOrFail($areaId);
        $this->viewingMistrisAreaId = $area->id;
        $this->viewingMistrisAreaName = $area->name;
        $this->assignedMistris = $service->getAssignedMistrisForArea($area)
            ->map(fn ($profile) => [
                'user_id' => $profile->user_id,
                'name' => $profile->user?->name ?? 'Unknown',
                'provider_code' => $profile->provider_code,
                'is_primary' => (bool) $profile->pivot->is_primary,
                'radius_km' => (string) ($profile->pivot->radius_km ?? $area->radius_km),
            ])
            ->all();
    }

    public function closeMistrisModal(): void
    {
        $this->viewingMistrisAreaId = null;
        $this->viewingMistrisAreaName = null;
        $this->assignedMistris = [];
    }

    public function confirmDelete(int $areaId): void
    {
        $this->resetMessages();
        $this->confirmDeleteId = $areaId;
    }

    public function deleteConfirmed(LocationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('locations.manage'), 403);

        try {
            $area = ServiceArea::query()->findOrFail($this->confirmDeleteId);
            $service->deleteServiceArea($area, auth()->user());
            $this->confirmDeleteId = null;
            $this->flashMessage = 'Service area deleted.';
        } catch (ValidationException $e) {
            $this->confirmDeleteId = null;
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    protected function resetForm(): void
    {
        $this->editingId = null;
        $this->cityId = '';
        $this->name = '';
        $this->pincode = '';
        $this->latitude = '';
        $this->longitude = '';
        $this->radiusKm = '5.00';
        $this->isActive = true;
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(LocationManagementService $service): View
    {
        return view('livewire.admin.locations.service-areas', [
            'areas' => $service->paginateServiceAreas([
                'search' => $this->search,
                'city_id' => $this->cityFilter,
                'status' => $this->statusFilter,
            ]),
            'cities' => City::query()->orderBy('name')->get(['id', 'name', 'state', 'is_active']),
        ]);
    }
}
