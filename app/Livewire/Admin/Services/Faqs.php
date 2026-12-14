<?php

namespace App\Livewire\Admin\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFaq;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Faqs extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public string $serviceFilter = '';

    public ?int $editingId = null;

    public string $service_category_id = '';

    public string $service_id = '';

    public string $question = '';

    public string $answer = '';

    public int $sort_order = 0;

    public bool $is_active = true;

    public ?string $flashSuccess = null;

    public function mount(ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
    }

    public function saveFaq(ServiceCatalogService $service): void
    {
        $validated = $this->validate([
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'question' => ['required', 'string', 'min:5', 'max:500'],
            'answer' => ['required', 'string', 'min:5', 'max:5000'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $faq = $service->saveFaq($this->actor(), $this->editingId, $validated);
        $this->flashSuccess = "FAQ #{$faq->id} saved.";
        $this->reset(['editingId', 'service_category_id', 'service_id', 'question', 'answer', 'sort_order']);
        $this->is_active = true;
    }

    public function editFaq(int $id, ServiceCatalogService $service): void
    {
        $service->authorize($this->actor(), 'services.manage');
        $faq = ServiceFaq::query()->findOrFail($id);
        $this->editingId = $faq->id;
        $this->service_category_id = (string) ($faq->service_category_id ?? '');
        $this->service_id = (string) ($faq->service_id ?? '');
        $this->question = $faq->question;
        $this->answer = $faq->answer;
        $this->sort_order = $faq->sort_order;
        $this->is_active = $faq->is_active;
    }

    public function deleteFaq(int $id, ServiceCatalogService $service): void
    {
        $service->deleteFaq($this->actor(), $id);
        $this->flashSuccess = 'FAQ deleted.';
    }

    public function render(ServiceCatalogService $service): View
    {
        return view('livewire.admin.services.faqs', [
            'faqs' => $service->paginateFaqs(
                $this->actor(),
                $this->search,
                $this->categoryFilter !== '' ? (int) $this->categoryFilter : null,
                $this->serviceFilter !== '' ? (int) $this->serviceFilter : null,
                10
            ),
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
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
