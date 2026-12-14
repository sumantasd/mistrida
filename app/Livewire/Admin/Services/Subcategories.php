<?php

namespace App\Livewire\Admin\Services;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Subcategories extends Component
{
    use WithFileUploads, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $parentFilter = '';

    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $parent_id = '';

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public int $sort_order = 0;

    public bool $is_active = true;

    public $image = null;

    public ?string $existingImageUrl = null;

    public bool $removeImage = false;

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
        $sub = ServiceCategory::query()->whereNotNull('parent_id')->findOrFail($id);
        $this->resetErrorBag();
        $this->editingId = $sub->id;
        $this->parent_id = (string) $sub->parent_id;
        $this->name = $sub->name;
        $this->slug = $sub->slug;
        $this->description = (string) ($sub->description ?? '');
        $this->sort_order = $sub->sort_order;
        $this->is_active = $sub->is_active;
        $this->image = null;
        $this->existingImageUrl = $sub->imageUrl();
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
            'parent_id' => ['required', 'integer', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1500'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $validated['remove_image'] = $this->removeImage;
        $saved = $service->saveCategory($this->actor(), $this->editingId, $validated, $this->image);
        $this->flashSuccess = "Subcategory [{$saved->name}] saved.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
    }

    public function render(ServiceCatalogService $service): View
    {
        return view('livewire.admin.services.subcategories', [
            'subcategories' => $service->paginateCategories(
                $this->actor(),
                true,
                $this->search,
                $this->statusFilter,
                $this->parentFilter !== '' ? (int) $this->parentFilter : null,
                10
            ),
            'parentCategories' => ServiceCategory::query()->whereNull('parent_id')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->parent_id = '';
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
