<?php

namespace App\Livewire\Admin\Services;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Categories extends Component
{
    use WithFileUploads, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    #[Url(as: 'create')]
    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public int $sort_order = 0;

    public bool $is_active = true;

    public $image = null;

    public ?string $existingImageUrl = null;

    public bool $removeImage = false;

    public ?int $deleteTargetId = null;

    public string $deleteTargetName = '';

    public bool $showDeleteModal = false;

    public ?string $flashSuccess = null;

    public function mount(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'service_categories.manage');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'service_categories.manage');
        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEdit(int $id, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'service_categories.manage');
        $cat = ServiceCategory::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->editingId = $cat->id;
        $this->name = $cat->name;
        $this->slug = $cat->slug;
        $this->description = (string) ($cat->description ?? '');
        $this->sort_order = $cat->sort_order;
        $this->is_active = $cat->is_active;
        $this->image = null;
        $this->existingImageUrl = $cat->imageUrl();
        $this->removeImage = false;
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
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1500'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $validated['remove_image'] = $this->removeImage;
        $saved = $service->saveCategory($this->actor(), $this->editingId, $validated, $this->image);
        $this->flashSuccess = "Category [{$saved->name}] saved.";
        $this->closeModals();
    }

    public function confirmDelete(int $id, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'service_categories.manage');
        $cat = ServiceCategory::query()->findOrFail($id);
        $this->deleteTargetId = $cat->id;
        $this->deleteTargetName = $cat->name;
        $this->showDeleteModal = true;
    }

    public function executeDelete(ServiceCatalogService $service): void
    {
        if ($this->deleteTargetId === null) {
            return;
        }

        $service->deleteCategory($this->actor(), $this->deleteTargetId);
        $this->flashSuccess = "Category [{$this->deleteTargetName}] deleted.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showFormModal = false;
        $this->showDeleteModal = false;
        $this->deleteTargetId = null;
        $this->deleteTargetName = '';
        $this->resetForm();
    }

    public function render(ServiceCatalogService $service): View
    {
        $categories = $service->paginateCategories($this->actor(), false, $this->search, $this->statusFilter, null, 15);
        $eligibleMistriCounts = [];
        $unavailabilityReasons = [];

        foreach ($categories as $category) {
            $eligibleCount = $service->countEligibleMistrisForCategory($category);
            $eligibleMistriCounts[$category->id] = $eligibleCount;
            $unavailabilityReasons[$category->id] = $service->categoryUnavailabilityReasons(
                $category,
                $eligibleCount,
                (int) ($category->active_services_count ?? 0)
            );
        }

        return view('livewire.admin.services.categories', [
            'categories' => $categories,
            'eligibleMistriCounts' => $eligibleMistriCounts,
            'unavailabilityReasons' => $unavailabilityReasons,
        ]);
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->name = '';
        $this->slug = '';
        $this->description = '';
        $this->sort_order = 0;
        $this->is_active = true;
        $this->image = null;
        $this->existingImageUrl = null;
        $this->removeImage = false;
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
