<?php

namespace App\Livewire\Website;

use App\Models\City;
use App\Models\Service;
use App\Models\ServiceFaq;
use App\Services\Booking\AvailableMistriService;
use App\Services\Location\CustomerLocationContext;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AvailableMistris extends Component
{
    use WithPagination;

    public Service $service;

    #[Url(as: 'city')]
    public string $city = '';

    #[Url(as: 'min_rating')]
    public string $minRating = '';

    #[Url(as: 'min_experience')]
    public string $minExperience = '';

    #[Url(as: 'sort')]
    public string $sort = 'recommended';

    public function mount(Service $service): void
    {
        $this->service = $service->loadMissing(['category:id,name,slug', 'subcategory:id,name,slug']);
    }

    public function updatingCity(): void
    {
        $this->resetPage();
    }

    public function updatingMinRating(): void
    {
        $this->resetPage();
    }

    public function updatingMinExperience(): void
    {
        $this->resetPage();
    }

    public function updatingSort(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->city = '';
        $this->minRating = '';
        $this->minExperience = '';
        $this->sort = 'recommended';
        $this->resetPage();
    }

    public function render(AvailableMistriService $availableMistris, CustomerLocationContext $location): View
    {
        $explicitCity = trim($this->city) !== '' ? trim($this->city) : null;
        $locationContext = $explicitCity !== null
            ? $location->resolveFromRequest(request(), ['city' => $explicitCity])
            : $location->resolveFromRequest(request());

        $inCoverage = (bool) ($locationContext['in_coverage'] ?? false);

        if ($inCoverage) {
            $mistris = $availableMistris->paginateForService($this->service, [
                'city' => $locationContext['city_name'],
                'city_id' => $locationContext['city_id'],
                'service_area_id' => $locationContext['service_area_id'],
                'enforce_location' => true,
                'min_rating' => $this->minRating !== '' ? (float) $this->minRating : null,
                'min_experience' => $this->minExperience !== '' ? (int) $this->minExperience : null,
                'sort' => $this->sort,
            ], 9);

            $startingAtPrice = $availableMistris->startingAtPriceForService(
                $this->service,
                cityFilter: $locationContext['city_name'],
                serviceAreaId: $locationContext['service_area_id'],
                cityId: $locationContext['city_id'],
                enforceLocation: true,
            );
        } else {
            $mistris = new LengthAwarePaginator([], 0, 9);
            $startingAtPrice = null;
        }

        $categoryServices = Service::query()
            ->where('category_id', $this->service->category_id)
            ->where('is_active', true)
            ->with('subcategory:id,name')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'subcategory_id']);

        $faqs = ServiceFaq::query()
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->where('service_id', $this->service->id);
                if ($this->service->category_id !== null) {
                    $q->orWhere(function ($catQ): void {
                        $catQ->where('service_category_id', $this->service->category_id)
                            ->whereNull('service_id');
                    });
                }
            })
            ->orderByRaw('CASE WHEN service_id = ? THEN 0 ELSE 1 END', [$this->service->id])
            ->orderBy('sort_order')
            ->get();

        return view('livewire.website.available-mistris', [
            'mistris' => $mistris,
            'startingAtPrice' => $startingAtPrice,
            'locationContext' => $locationContext,
            'categoryServices' => $categoryServices,
            'faqs' => $faqs,
            'cities' => City::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
