<?php

namespace App\Livewire\Website;

use App\Models\ServiceCategory;
use App\Services\Admin\ServiceCatalogService;
use App\Services\Location\CustomerLocationContext;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ServicesCatalog extends Component
{
    use WithPagination;

    #[Url(as: 'category')]
    public string $categoryId = '';

    #[Url(as: 'subcategory')]
    public string $subcategoryId = '';

    #[Url(as: 'search')]
    public string $search = '';

    #[Url(as: 'more')]
    public bool $moreOnly = false;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function selectCategory(string $id): void
    {
        $this->categoryId = $id;
        $this->subcategoryId = '';
        $this->resetPage();
    }

    public function selectSubcategory(string $id): void
    {
        $this->subcategoryId = $id;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->categoryId = '';
        $this->subcategoryId = '';
        $this->search = '';
        $this->moreOnly = false;
        $this->resetPage();
    }

    public function render(ServiceCatalogService $catalog, CustomerLocationContext $location): View
    {
        $locationContext = $location->resolveFromRequest(request());
        $catId = null;
        if ($this->categoryId !== '') {
            $catId = is_numeric($this->categoryId)
                ? (int) $this->categoryId
                : ServiceCategory::query()->where('slug', $this->categoryId)->value('id');
        }

        $subId = null;
        if ($this->subcategoryId !== '') {
            $subId = is_numeric($this->subcategoryId)
                ? (int) $this->subcategoryId
                : ServiceCategory::query()->where('slug', $this->subcategoryId)->value('id');
        }

        $eligibleCategories = $locationContext['in_coverage']
            ? $catalog->eligibleHomepageCategories(
                cityFilter: $locationContext['city_name'],
                serviceAreaId: $locationContext['service_area_id'],
                cityId: $locationContext['city_id'],
                enforceLocation: true,
            )
            : collect();

        $categories = $eligibleCategories;

        if ($this->moreOnly) {
            $firstSevenIds = $eligibleCategories
                ->take(7)
                ->pluck('id')
                ->all();

            $categories = $eligibleCategories
                ->reject(fn (ServiceCategory $cat) => in_array($cat->id, $firstSevenIds, true))
                ->values();

            if ($catId === null && $categories->isNotEmpty()) {
                $catId = $categories->first()->id;
                $this->categoryId = (string) $catId;
            }
        }

        $eligibleCatIds = $eligibleCategories->pluck('id');
        if (! $locationContext['in_coverage'] || $eligibleCatIds->isEmpty()) {
            $services = new LengthAwarePaginator([], 0, 12);
        } elseif ($catId !== null && ! $eligibleCatIds->contains($catId)) {
            $services = new LengthAwarePaginator([], 0, 12);
        } else {
            $services = $catalog->publicActiveServices($catId, $this->search, 12, $subId);
        }

        return view('livewire.website.services-catalog', [
            'categories' => $categories,
            'services' => $services,
            'locationContext' => $locationContext,
        ]);
    }
}
