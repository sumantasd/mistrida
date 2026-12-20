<?php

namespace App\Livewire\Website;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Admin\ServiceCatalogService;
use App\Services\Booking\AvailableMistriService;
use App\Services\Location\CustomerLocationContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

class CategoryDetails extends Component
{
    public ServiceCategory $category;

    #[Url(as: 'subcategory')]
    public ?int $selectedSubcategoryId = null;

    public function mount(ServiceCategory $category): void
    {
        $this->category = $category;

        $activeSubcategories = $this->activeSubcategories();
        if ($activeSubcategories->isEmpty()) {
            $this->selectedSubcategoryId = null;

            return;
        }

        if (
            $this->selectedSubcategoryId !== null
            && $activeSubcategories->contains('id', $this->selectedSubcategoryId)
        ) {
            return;
        }

        // Select the first eligible subcategory with active services by default, else the first active subcategory
        $firstWithServices = $activeSubcategories->first(
            fn (ServiceCategory $sub) => Service::query()
                ->where('category_id', $this->category->id)
                ->where('subcategory_id', $sub->id)
                ->where('is_active', true)
                ->exists()
        );

        $this->selectedSubcategoryId = ($firstWithServices ?? $activeSubcategories->first())?->id;
    }

    public function selectSubcategory(int $subcategoryId): void
    {
        $exists = ServiceCategory::query()
            ->where('id', $subcategoryId)
            ->where('parent_id', $this->category->id)
            ->where('is_active', true)
            ->exists();

        if ($exists) {
            $this->selectedSubcategoryId = $subcategoryId;
        }
    }

    public function render(ServiceCatalogService $catalog, AvailableMistriService $availableMistris, CustomerLocationContext $location): View
    {
        $subcategories = $this->activeSubcategories();
        $activeSubcategory = $subcategories->firstWhere('id', $this->selectedSubcategoryId);
        $locationContext = $location->resolveFromRequest(request());

        $hasEligibleMistris = $locationContext['in_coverage'] && $catalog->countEligibleMistrisForCategory(
            $this->category,
            cityFilter: $locationContext['city_name'],
            serviceAreaId: $locationContext['service_area_id'],
            cityId: $locationContext['city_id'],
            enforceLocation: true,
        ) > 0;

        $services = collect();
        $startingPrices = [];

        if ($hasEligibleMistris) {
            $services = Service::query()
                ->where('category_id', $this->category->id)
                ->where('is_active', true)
                ->when(
                    $activeSubcategory !== null,
                    fn ($q) => $q->where('subcategory_id', $activeSubcategory->id),
                    fn ($q) => $q->whereNull('subcategory_id')
                )
                ->with(['category:id,name,slug', 'subcategory:id,name,slug'])
                ->orderByDesc('is_featured')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            foreach ($services as $srv) {
                $startingPrices[$srv->id] = $availableMistris->startingAtPriceForService(
                    $srv,
                    cityFilter: $locationContext['city_name'],
                    serviceAreaId: $locationContext['service_area_id'],
                    cityId: $locationContext['city_id'],
                    enforceLocation: true,
                );
            }
        }

        $categoryFaqs = $this->category->faqs()
            ->where('is_active', true)
            ->whereNull('service_id')
            ->orderBy('sort_order')
            ->get();

        return view('livewire.website.category-details', [
            'subcategories' => $subcategories,
            'activeSubcategory' => $activeSubcategory,
            'services' => $services,
            'startingPrices' => $startingPrices,
            'hasEligibleMistris' => $hasEligibleMistris,
            'categoryFaqs' => $categoryFaqs,
        ]);
    }

    /**
     * @return Collection<int, ServiceCategory>
     */
    private function activeSubcategories(): Collection
    {
        return ServiceCategory::query()
            ->where('parent_id', $this->category->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }
}
