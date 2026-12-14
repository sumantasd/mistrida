<?php

namespace App\Livewire\Admin\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $categoryFilter = '';

    public string $featuredFilter = '';

    #[Url(as: 'create')]
    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $category_id = '';

    public string $subcategory_id = '';

    public string $name = '';

    public string $slug = '';

    public string $short_description = '';

    public string $description = '';

    public string $pricing_type = 'fixed';

    public string $base_price = '0.00';

    public string $inspection_fee = '0.00';

    public string $estimated_duration_mins = '';

    public int $sort_order = 0;

    public bool $is_featured = false;

    public bool $is_active = true;

    public $image = null;

    public ?string $existingImageUrl = null;

    public bool $removeImage = false;

    /** @var list<mixed> */
    public array $gallery = [];

    public ?string $flashSuccess = null;

    public function mount(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryId(): void
    {
        $this->subcategory_id = '';
    }

    public function openCreate(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEdit(int $id, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
        $srv = Service::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->editingId = $srv->id;
        $this->category_id = (string) $srv->category_id;
        $this->subcategory_id = (string) ($srv->subcategory_id ?? '');
        $this->name = $srv->name;
        $this->slug = $srv->slug;
        $this->short_description = (string) ($srv->short_description ?? '');
        $this->description = (string) ($srv->description ?? '');
        $this->pricing_type = $srv->pricing_type;
        $this->base_price = (string) $srv->base_price;
        $this->inspection_fee = (string) $srv->inspection_fee;
        $this->estimated_duration_mins = (string) ($srv->estimated_duration_mins ?? '');
        $this->sort_order = $srv->sort_order;
        $this->is_featured = $srv->is_featured;
        $this->is_active = $srv->is_active;
        $this->image = null;
        $this->existingImageUrl = $srv->image_path ? $srv->imageUrl() : null;
        $this->removeImage = false;
        $this->gallery = [];
        $this->showFormModal = true;
    }

    public function removeExistingImage(): void
    {
        $this->image = null;
        $this->existingImageUrl = null;
        $this->removeImage = true;
    }

    public function save(ServiceCatalogService $service): void
    {
        $validated = $this->validate([
            'category_id' => ['required', 'integer', 'exists:service_categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:5000'],
            'pricing_type' => ['required', Rule::in(Service::PRICING_TYPES)],
            'base_price' => ['required', 'numeric', 'min:0'],
            'inspection_fee' => ['required', 'numeric', 'min:0'],
            'estimated_duration_mins' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_featured' => ['boolean'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'gallery.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        $validated['remove_image'] = $this->removeImage;
        $saved = $service->saveService($this->actor(), $this->editingId, $validated, $this->image, $this->gallery);
        $this->flashSuccess = "Service [{$saved->name}] saved.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
    }

    public function render(ServiceCatalogService $service): View
    {
        $subcategories = $this->category_id !== ''
            ? ServiceCategory::query()->where('parent_id', (int) $this->category_id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('livewire.admin.services.index', [
            'services' => $service->paginateServices(
                $this->actor(),
                $this->search,
                $this->statusFilter,
                $this->categoryFilter !== '' ? (int) $this->categoryFilter : null,
                $this->featuredFilter,
                10
            ),
            'categories' => ServiceCategory::query()->whereNull('parent_id')->orderBy('name')->get(['id', 'name', 'is_active']),
            'subcategories' => $subcategories,
            'pricingTypes' => Service::PRICING_TYPES,
            'featuredCount' => Service::query()->where('is_featured', true)->count(),
        ]);
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->category_id = '';
        $this->subcategory_id = '';
        $this->name = '';
        $this->slug = '';
        $this->short_description = '';
        $this->description = '';
        $this->pricing_type = 'fixed';
        $this->base_price = '0.00';
        $this->inspection_fee = '0.00';
        $this->estimated_duration_mins = '';
        $this->sort_order = 0;
        $this->is_featured = false;
        $this->is_active = true;
        $this->image = null;
        $this->existingImageUrl = null;
        $this->removeImage = false;
        $this->gallery = [];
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
