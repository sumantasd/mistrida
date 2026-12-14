<?php

namespace App\Livewire\Admin\Customers;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\CustomerManagementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class Show extends Component
{
    public int $customerId;

    public bool $showEditModal = false;

    public string $name = '';

    public string $email = '';

    public string $alternate_phone = '';

    public string $gender = '';

    public string $dob = '';

    public string $notes = '';

    public bool $showStatusConfirmModal = false;

    public string $statusTargetValue = '';

    public ?string $flashSuccess = null;

    public function mount(int $customerId, CustomerManagementService $service): void
    {
        $this->customerId = $customerId;
        $service->findCustomerForActor($this->actor(), $this->customerId);
    }

    public function openEdit(CustomerManagementService $service): void
    {
        $customer = $service->findCustomerForActor($this->actor(), $this->customerId);
        $this->resetErrorBag();
        $this->name = (string) $customer->name;
        $this->email = (string) ($customer->email ?? '');
        $this->alternate_phone = (string) ($customer->customerProfile?->alternate_phone ?? '');
        $this->gender = (string) ($customer->customerProfile?->gender ?? '');
        $this->dob = $customer->customerProfile?->dob?->format('Y-m-d') ?? '';
        $this->notes = (string) ($customer->customerProfile?->notes ?? '');
        $this->showEditModal = true;
    }

    public function saveCustomer(CustomerManagementService $service): void
    {
        $actor = $this->actor();
        $service->authorizeActor($actor);

        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->customerId)],
            'alternate_phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'dob' => ['nullable', 'date', 'before:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->updateCustomer($actor, $this->customerId, $validated);
        $this->flashSuccess = 'Customer profile updated successfully.';
        $this->showEditModal = false;
    }

    public function confirmStatusChange(string $targetStatus): void
    {
        if (UserStatus::tryFrom($targetStatus) === null) {
            return;
        }

        $this->statusTargetValue = $targetStatus;
        $this->showStatusConfirmModal = true;
    }

    public function executeStatusChange(CustomerManagementService $service): void
    {
        $statusEnum = UserStatus::from($this->statusTargetValue);
        $service->changeStatus($this->actor(), $this->customerId, $statusEnum);

        $this->flashSuccess = "Customer account is now {$statusEnum->value}.";
        $this->showStatusConfirmModal = false;
    }

    public function closeModals(): void
    {
        $this->showEditModal = false;
        $this->showStatusConfirmModal = false;
    }

    public function render(CustomerManagementService $service): View
    {
        $customer = $service->findCustomerForActor($this->actor(), $this->customerId);

        return view('livewire.admin.customers.show', [
            'customer' => $customer,
            'bookingHistory' => $service->getBookingHistory($customer),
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
