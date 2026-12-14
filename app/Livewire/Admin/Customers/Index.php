<?php

namespace App\Livewire\Admin\Customers;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\CustomerManagementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    #[Url(as: 'status')]
    public string $statusFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    #[Url(as: 'create')]
    public bool $showCreateModal = false;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $alternate_phone = '';

    public string $gender = '';

    public string $dob = '';

    public string $notes = '';

    public string $status = 'active';

    public bool $showStatusConfirmModal = false;

    public ?int $statusTargetId = null;

    public string $statusTargetName = '';

    public string $statusTargetValue = '';

    public ?string $flashSuccess = null;

    public function mount(CustomerManagementService $service): void
    {
        $service->authorizeActor($this->actor());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function openCreate(CustomerManagementService $service): void
    {
        $service->authorizeActor($this->actor());
        $this->resetForm();
        $this->showCreateModal = true;
    }

    public function createCustomer(CustomerManagementService $service): void
    {
        $actor = $this->actor();
        $service->authorizeActor($actor);

        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'alternate_phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'dob' => ['nullable', 'date', 'before:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'string', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
        ]);

        $created = $service->createCustomer($actor, $validated);
        $this->flashSuccess = "Customer [{$created->name}] created successfully.";
        $this->resetForm();
        $this->showCreateModal = false;
    }

    public function confirmStatusChange(int $customerId, string $targetStatus, CustomerManagementService $service): void
    {
        $statusEnum = UserStatus::tryFrom($targetStatus);
        if ($statusEnum === null) {
            return;
        }

        $target = $service->findCustomerForActor($this->actor(), $customerId);
        $this->statusTargetId = $target->id;
        $this->statusTargetName = (string) $target->name;
        $this->statusTargetValue = $statusEnum->value;
        $this->showStatusConfirmModal = true;
    }

    public function executeStatusChange(CustomerManagementService $service): void
    {
        if ($this->statusTargetId === null) {
            return;
        }

        $statusEnum = UserStatus::from($this->statusTargetValue);
        $updated = $service->changeStatus($this->actor(), $this->statusTargetId, $statusEnum);

        $this->flashSuccess = "Customer [{$updated->name}] is now {$statusEnum->value}.";
        $this->closeModals();
    }

    public function closeModals(): void
    {
        $this->showCreateModal = false;
        $this->showStatusConfirmModal = false;
        $this->statusTargetId = null;
        $this->statusTargetName = '';
        $this->statusTargetValue = '';
        $this->resetForm();
    }

    public function render(CustomerManagementService $service): View
    {
        return view('livewire.admin.customers.index', [
            'customers' => $service->paginateCustomers(
                actor: $this->actor(),
                search: $this->search,
                statusFilter: $this->statusFilter,
                dateFrom: $this->dateFrom,
                dateTo: $this->dateTo,
                perPage: 10,
            ),
            'statuses' => UserStatus::cases(),
        ]);
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->name = '';
        $this->phone = '';
        $this->email = '';
        $this->alternate_phone = '';
        $this->gender = '';
        $this->dob = '';
        $this->notes = '';
        $this->status = UserStatus::Active->value;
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
