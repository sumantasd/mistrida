<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\MistriProfile;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\MistriOperationsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Categories extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public ?int $editingCategoryId = null;

    public string $name = '';

    public string $description = '';

    public int $sort_order = 0;

    public bool $is_active = true;

    public ?int $selectedMistriProfileId = null;

    /** @var list<int> */
    public array $selectedCategoryIds = [];

    public ?string $flashSuccess = null;

    public function mount(MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function saveCategory(MistriOperationsService $service): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $cat = $service->saveCategory($this->actor(), $this->editingCategoryId, $validated);
        $this->flashSuccess = "Category [{$cat->name}] saved.";
        $this->reset(['editingCategoryId', 'name', 'description', 'sort_order']);
        $this->is_active = true;
    }

    public function editCategory(int $categoryId, MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
        $cat = ServiceCategory::query()->findOrFail($categoryId);
        $this->editingCategoryId = $cat->id;
        $this->name = $cat->name;
        $this->description = (string) ($cat->description ?? '');
        $this->sort_order = $cat->sort_order;
        $this->is_active = $cat->is_active;
    }

    public function updatedSelectedMistriProfileId(MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
        if (! $this->selectedMistriProfileId) {
            $this->selectedCategoryIds = [];

            return;
        }

        $profile = MistriProfile::query()->with('categories:id')->find($this->selectedMistriProfileId);
        $this->selectedCategoryIds = $profile ? $profile->categories->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    public function assignToMistri(MistriOperationsService $service): void
    {
        $this->validate([
            'selectedMistriProfileId' => ['required', 'integer', 'exists:mistri_profiles,id'],
            'selectedCategoryIds' => ['array'],
        ]);

        $profile = $service->syncMistriCategories($this->actor(), $this->selectedMistriProfileId, $this->selectedCategoryIds);
        $this->flashSuccess = "Updated categories for Mistri ({$profile->provider_code}).";
    }

    public function render(MistriOperationsService $service): View
    {
        return view('livewire.admin.mistris.categories', [
            'categories' => $service->paginateCategories($this->actor(), $this->search, $this->statusFilter, 10),
            'allCategories' => ServiceCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'mistriProfiles' => MistriProfile::query()->with('user:id,name')->orderBy('provider_code')->get(['id', 'user_id', 'provider_code']),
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
