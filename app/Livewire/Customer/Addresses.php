<?php

namespace App\Livewire\Customer;

use App\Models\CustomerAddress;
use Illuminate\View\View;
use Livewire\Component;

class Addresses extends Component
{
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $label = 'Home';
    public string $recipient_name = '';
    public string $phone = '';
    public string $address_line = '';
    public string $landmark = '';
    public string $city = '';
    public string $state = '';
    public string $pincode = '';
    public bool $is_default = false;
    public ?string $statusMessage = null;

    public function mount(): void
    {
        $user = auth()->user();
        $this->recipient_name = (string) ($user?->name ?? '');
        $this->phone = (string) ($user?->phone ?? '');
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $address = CustomerAddress::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $this->editingId = $address->id;
        $this->label = $address->label;
        $this->recipient_name = $address->recipient_name;
        $this->phone = $address->phone;
        $this->address_line = $address->address_line;
        $this->landmark = (string) ($address->landmark ?? '');
        $this->city = $address->city;
        $this->state = (string) ($address->state ?? '');
        $this->pincode = (string) ($address->pincode ?? '');
        $this->is_default = (bool) $address->is_default;
        $this->showForm = true;
        $this->statusMessage = null;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'label' => ['required', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
            'address_line' => ['required', 'string', 'min:5', 'max:300'],
            'landmark' => ['nullable', 'string', 'max:150'],
            'city' => ['required', 'string', 'min:2', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'],
            'pincode' => ['nullable', 'string', 'max:12'],
            'is_default' => ['boolean'],
        ]);

        $userId = (int) auth()->id();

        if ($this->is_default) {
            CustomerAddress::query()
                ->where('user_id', $userId)
                ->update(['is_default' => false]);
        }

        $payload = array_merge($validated, [
            'user_id' => $userId,
            'landmark' => $validated['landmark'] !== '' ? $validated['landmark'] : null,
            'state' => $validated['state'] !== '' ? $validated['state'] : null,
            'pincode' => $validated['pincode'] !== '' ? $validated['pincode'] : null,
        ]);

        if ($this->editingId !== null) {
            $address = CustomerAddress::query()
                ->where('user_id', $userId)
                ->findOrFail($this->editingId);
            $address->update($payload);
            $this->statusMessage = 'Address updated successfully.';
        } else {
            if (! CustomerAddress::query()->where('user_id', $userId)->exists()) {
                $payload['is_default'] = true;
            }
            CustomerAddress::create($payload);
            $this->statusMessage = 'Address saved successfully.';
        }

        $this->resetForm();
        $this->showForm = false;
    }

    public function setDefault(int $id): void
    {
        $userId = (int) auth()->id();
        $address = CustomerAddress::query()
            ->where('user_id', $userId)
            ->findOrFail($id);

        CustomerAddress::query()
            ->where('user_id', $userId)
            ->update(['is_default' => false]);

        $address->update(['is_default' => true]);
        $this->statusMessage = 'Default address updated.';
    }

    public function delete(int $id): void
    {
        $address = CustomerAddress::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $address->delete();
        $this->statusMessage = 'Address removed.';
    }

    public function cancelForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
    }

    protected function resetForm(): void
    {
        $user = auth()->user();
        $this->editingId = null;
        $this->label = 'Home';
        $this->recipient_name = (string) ($user?->name ?? '');
        $this->phone = (string) ($user?->phone ?? '');
        $this->address_line = '';
        $this->landmark = '';
        $this->city = '';
        $this->state = '';
        $this->pincode = '';
        $this->is_default = false;
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $addresses = CustomerAddress::query()
            ->where('user_id', auth()->id())
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        return view('livewire.customer.addresses', [
            'addresses' => $addresses,
        ]);
    }
}
