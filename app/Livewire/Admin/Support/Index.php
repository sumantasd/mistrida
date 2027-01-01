<?php

namespace App\Livewire\Admin\Support;

use App\Models\User;
use App\Services\Admin\SupportManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'all';

    public string $search = '';
    public string $statusFilter = '';
    public string $priorityFilter = '';
    public string $categoryFilter = '';
    public string $userTypeFilter = '';
    public string $fromDate = '';
    public string $toDate = '';

    // Create ticket modal
    public bool $showCreateModal = false;
    public string $newUserId = '';
    public string $newCategory = 'booking_issue';
    public string $newSubject = '';
    public string $newDescription = '';
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('support.view') || auth()->user()?->can('support.manage'), 403);

        if (! in_array($this->activeTab, ['all', 'safety', 'open', 'assigned_to_me', 'escalated', 'resolved', 'categories', 'analytics'], true)) {
            $this->activeTab = 'all';
        }
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['all', 'safety', 'open', 'assigned_to_me', 'escalated', 'resolved', 'categories', 'analytics'], true) ? $tab : 'all';
        $this->resetPage();
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'priorityFilter', 'categoryFilter', 'userTypeFilter', 'fromDate', 'toDate'], true)) {
            $this->resetPage();
        }
    }

    public function createTicket(SupportManagementService $service): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        abort_unless(auth()->user()?->can('support.manage'), 403);

        $this->validate([
            'newUserId' => ['required', 'integer', 'exists:users,id'],
            'newCategory' => ['required', 'string'],
            'newSubject' => ['required', 'string', 'min:3', 'max:180'],
            'newDescription' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        try {
            $user = User::query()->findOrFail((int) $this->newUserId);
            $ticket = $service->createTicket($user, [
                'category' => $this->newCategory,
                'subject' => $this->newSubject,
                'description' => $this->newDescription,
            ]);

            $this->showCreateModal = false;
            $this->reset(['newUserId', 'newSubject', 'newDescription']);
            $this->flashMessage = "Ticket {$ticket->ticket_number} created.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function render(SupportManagementService $service): View
    {
        $filters = [
            'search' => $this->search,
            'status' => match ($this->activeTab) {
                'open' => 'open',
                'resolved' => 'resolved',
                default => $this->statusFilter,
            },
            'priority' => $this->priorityFilter,
            'category' => $this->categoryFilter,
            'user_type' => $this->userTypeFilter,
            'assigned_to' => $this->activeTab === 'assigned_to_me' ? auth()->id() : null,
            'escalated_only' => $this->activeTab === 'escalated',
            'safety_only' => $this->activeTab === 'safety',
            'from_date' => $this->fromDate,
            'to_date' => $this->toDate,
        ];

        return view('livewire.admin.support.index', [
            'analytics' => $service->getAnalytics(),
            'tickets' => in_array($this->activeTab, ['all', 'safety', 'open', 'assigned_to_me', 'escalated', 'resolved'], true)
                ? $service->paginateAdminTickets($filters)
                : null,
            'users' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))->orderBy('name')->limit(100)->get(['id', 'name']),
        ]);
    }
}
