<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Pricing extends Component
{
    use ResolvesPartnerProfile;

    /** @var array<int, string> */
    public array $prices = [];

    /** @var array<int, bool> */
    public array $activeFlags = [];

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $this->loadExistingPrices();
    }

    private function loadExistingPrices(): void
    {
        $profile = $this->partnerProfile();
        $existing = MistriServicePrice::query()
            ->where('mistri_profile_id', $profile->id)
            ->get()
            ->keyBy('service_id');

        foreach ($existing as $serviceId => $row) {
            $this->prices[$serviceId] = (string) ((float) $row->price);
            $this->activeFlags[$serviceId] = (bool) $row->is_active;
        }
    }

    public function saveServicePrice(int $serviceId): void
    {
        $profile = $this->partnerProfile();
        $allowedCatIds = $profile->categories()->pluck('service_categories.id')->all();

        $service = Service::query()
            ->whereKey($serviceId)
            ->whereIn('category_id', $allowedCatIds)
            ->where('is_active', true)
            ->firstOrFail();

        $this->validate([
            "prices.{$serviceId}" => ['required', 'numeric', 'min:1', 'max:100000'],
        ], [
            "prices.{$serviceId}.required" => 'Please enter a valid price for '.$service->name.'.',
            "prices.{$serviceId}.min" => 'Price must be at least ₹1.',
        ]);

        MistriServicePrice::updateOrCreate(
            [
                'mistri_profile_id' => $profile->id,
                'service_id' => $service->id,
            ],
            [
                'price' => (float) $this->prices[$serviceId],
                'is_active' => (bool) ($this->activeFlags[$serviceId] ?? true),
            ]
        );

        $this->activeFlags[$serviceId] = (bool) ($this->activeFlags[$serviceId] ?? true);
        $this->flashMessage = "Saved your price for {$service->name}.";
    }

    public function toggleServiceActive(int $serviceId): void
    {
        $profile = $this->partnerProfile();
        $record = MistriServicePrice::query()
            ->where('mistri_profile_id', $profile->id)
            ->where('service_id', $serviceId)
            ->firstOrFail();

        $record->update(['is_active' => ! $record->is_active]);
        $this->activeFlags[$serviceId] = (bool) $record->is_active;
        $this->flashMessage = $record->is_active ? 'Service pricing activated.' : 'Service pricing paused.';
    }

    public function render(): View
    {
        $profile = $this->partnerProfile();
        $allowedCatIds = $profile->categories()->pluck('service_categories.id')->all();

        $services = $allowedCatIds !== []
            ? Service::query()
                ->where('is_active', true)
                ->whereIn('category_id', $allowedCatIds)
                ->with(['category:id,name', 'subcategory:id,name'])
                ->orderBy('category_id')
                ->orderBy('sort_order')
                ->get()
            : collect();

        $existingPrices = MistriServicePrice::query()
            ->where('mistri_profile_id', $profile->id)
            ->get()
            ->keyBy('service_id');

        return view('livewire.partner.pricing', [
            'services' => $services,
            'existingPrices' => $existingPrices,
        ])->title('Service Pricing | Mistri Da');
    }
}
