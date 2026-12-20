<?php

namespace App\Livewire\Website;

use App\Models\ServiceCategory;
use App\Services\Admin\ServiceCatalogService;
use App\Services\Location\CustomerLocationContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

class AllCategories extends Component
{
    #[Url(as: 'search')]
    public string $search = '';

    #[Url(as: 'city')]
    public string $city = '';

    public function submitSearch(): void
    {
        $this->search = trim($this->search);
    }

    public function clearSearch(): void
    {
        $this->search = '';
    }

    public function render(ServiceCatalogService $catalog, CustomerLocationContext $location): View
    {
        $explicitCity = trim($this->city) !== '' ? trim($this->city) : null;
        $locationContext = $explicitCity !== null
            ? $location->resolveFromRequest(request(), ['city' => $explicitCity])
            : $location->resolveFromRequest(request());

        $eligibleCategories = $locationContext['in_coverage']
            ? $catalog->eligibleHomepageCategories(
                cityFilter: $locationContext['city_name'],
                serviceAreaId: $locationContext['service_area_id'],
                cityId: $locationContext['city_id'],
                enforceLocation: true,
            )
            : collect();
        $term = mb_strtolower(trim($this->search));

        /** @var Collection<int, ServiceCategory> $filteredCategories */
        $filteredCategories = $term === ''
            ? $eligibleCategories
            : $eligibleCategories->filter(function (ServiceCategory $cat) use ($term): bool {
                if (str_contains(mb_strtolower($cat->name), $term)) {
                    return true;
                }
                if (str_contains(mb_strtolower((string) ($cat->description ?? '')), $term)) {
                    return true;
                }

                return $cat->children->contains(fn (ServiceCategory $sub) => str_contains(mb_strtolower($sub->name), $term));
            })->values();

        $matchingServices = collect();
        if ($term !== '') {
            $eligibleIds = $eligibleCategories->pluck('id');
            $matchingServices = $catalog->publicActiveServices(null, $this->search, 8)
                ->getCollection()
                ->filter(fn ($srv) => $eligibleIds->contains($srv->category_id))
                ->values();

            // Also include categories whose active services matched the search term
            $serviceCategoryIds = $matchingServices->pluck('category_id')->unique();
            if ($serviceCategoryIds->isNotEmpty()) {
                $filteredCategories = $eligibleCategories
                    ->filter(fn (ServiceCategory $cat) => $filteredCategories->contains('id', $cat->id) || $serviceCategoryIds->contains($cat->id))
                    ->values();
            }
        }

        return view('livewire.website.all-categories', [
            'categories' => $filteredCategories,
            'matchingServices' => $matchingServices,
        ]);
    }
}
