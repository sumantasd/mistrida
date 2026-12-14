<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\City;
use App\Models\MistriProfile;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\Admin\MistriOperationsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class ServiceAreas extends Component
{
    use WithPagination;

    public string $search = '';

    public string $cityFilter = '';

    public string $city_name = '';

    public string $district = '';

    public string $state = '';

    public string $area_name = '';

    public string $pincode = '';

    public float $radius_km = 5.0;

    public string $assignMistriProfileId = '';

    public string $assignServiceAreaId = '';

    public float $assignRadiusKm = 5.0;

    public bool $isPrimary = false;

    public ?string $flashSuccess = null;

    public function mount(MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
    }

    public function createArea(MistriOperationsService $service): void
    {
        $validated = $this->validate([
            'city_name' => ['required', 'string', 'min:2', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'state' => ['required', 'string', 'min:2', 'max:120'],
            'area_name' => ['required', 'string', 'min:2', 'max:150'],
            'pincode' => ['nullable', 'string', 'max:12'],
            'radius_km' => ['required', 'numeric', 'min:1', 'max:100'],
        ]);

        $area = $service->createCityAndArea($this->actor(), $validated);
        $this->flashSuccess = "Service area [{$area->name}] created.";
        $this->reset(['area_name', 'pincode']);
    }

    public function assignArea(MistriOperationsService $service): void
    {
        $this->validate([
            'assignMistriProfileId' => ['required', 'integer', 'exists:mistri_profiles,id'],
            'assignServiceAreaId' => ['required', 'integer', 'exists:service_areas,id'],
            'assignRadiusKm' => ['required', 'numeric', 'min:1', 'max:100'],
            'isPrimary' => ['boolean'],
        ]);

        $service->assignServiceAreaToMistri(
            actor: $this->actor(),
            mistriProfileId: (int) $this->assignMistriProfileId,
            serviceAreaId: (int) $this->assignServiceAreaId,
            radiusKm: $this->assignRadiusKm,
            isPrimary: $this->isPrimary,
        );

        $this->flashSuccess = 'Service area assigned to Mistri.';
    }

    public function removeArea(int $profileId, int $areaId, MistriOperationsService $service): void
    {
        $service->removeServiceAreaFromMistri($this->actor(), $profileId, $areaId);
        $this->flashSuccess = 'Service area removed from Mistri.';
    }

    public function render(MistriOperationsService $service): View
    {
        return view('livewire.admin.mistris.service-areas', [
            'areas' => $service->paginateServiceAreas(
                $this->actor(),
                $this->search,
                $this->cityFilter !== '' ? (int) $this->cityFilter : null,
                10
            ),
            'cities' => City::query()->orderBy('name')->get(['id', 'name', 'state']),
            'allAreas' => ServiceArea::query()->with('city:id,name')->where('is_active', true)->orderBy('name')->get(),
            'mistriProfiles' => MistriProfile::query()->with(['user:id,name', 'serviceAreas.city'])->orderBy('provider_code')->get(),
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
