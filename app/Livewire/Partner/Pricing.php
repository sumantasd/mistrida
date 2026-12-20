<?php

namespace App\Livewire\Partner;

use App\Enums\PartnerApplicationStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\MistriServicePrice;
use App\Models\PartnerChangeRequest;
use App\Models\Service;
use App\Services\Admin\PartnerChangeRequestService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Pricing extends Component
{
    use ResolvesPartnerProfile;

    /** @var array<int, string> */
    public array $prices = [];

    /** @var array<int, string> */
    public array $pricingTypes = [];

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
            $this->pricingTypes[$serviceId] = $row->pricing_type ?: ((float) $row->price > 0 ? 'fixed' : 'quote_based');
            $this->prices[$serviceId] = (float) $row->price > 0 ? (string) ((float) $row->price) : '';
            $this->activeFlags[$serviceId] = (bool) $row->is_active;
        }
    }

    public function saveServicePrice(int $serviceId, PartnerChangeRequestService $changeRequests): void
    {
        $profile = $this->partnerProfile();
        $allowedCatIds = $profile->categories()->pluck('service_categories.id')->all();

        $service = Service::query()
            ->whereKey($serviceId)
            ->whereIn('category_id', $allowedCatIds)
            ->where('is_active', true)
            ->firstOrFail();

        $type = in_array($this->pricingTypes[$serviceId] ?? 'fixed', ['fixed', 'quote_based'], true)
            ? (string) ($this->pricingTypes[$serviceId] ?? 'fixed')
            : 'fixed';

        if ($type === 'fixed') {
            $this->validate([
                "prices.{$serviceId}" => ['required', 'numeric', 'min:1', 'max:100000'],
            ], [
                "prices.{$serviceId}.required" => 'Please enter a valid price for '.$service->name.'.',
                "prices.{$serviceId}.min" => 'Price must be at least ₹1.',
            ]);
            $numericPrice = round((float) $this->prices[$serviceId], 2);
        } else {
            $numericPrice = 0.00;
            $this->prices[$serviceId] = '';
        }

        if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
            $current = MistriServicePrice::query()
                ->where('mistri_profile_id', $profile->id)
                ->where('service_id', $service->id)
                ->first();

            $changeRequests->submitRequest(
                profile: $profile,
                requestType: 'price',
                targetId: $service->id,
                currentPayload: $current ? [
                    'price' => (float) $current->price,
                    'pricing_type' => (string) $current->pricing_type,
                ] : null,
                requestedPayload: [
                    'price' => $numericPrice,
                    'pricing_type' => $type,
                ],
            );

            $this->loadExistingPrices();
            $this->flashMessage = "Price change request for {$service->name} submitted for Admin approval. Your current approved price remains active.";

            return;
        }

        MistriServicePrice::updateOrCreate(
            [
                'mistri_profile_id' => $profile->id,
                'service_id' => $service->id,
            ],
            [
                'price' => $numericPrice,
                'pricing_type' => $type,
                'is_active' => (bool) ($this->activeFlags[$serviceId] ?? true),
            ]
        );

        $this->pricingTypes[$serviceId] = $type;
        $this->activeFlags[$serviceId] = (bool) ($this->activeFlags[$serviceId] ?? true);
        $this->flashMessage = $type === 'quote_based'
            ? "Updated {$service->name} to Pricing by Mistri / Quote-based."
            : "Saved your price for {$service->name}.";
    }

    public function toggleServiceActive(int $serviceId): void
    {
        $profile = $this->partnerProfile();
        if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
            $this->flashMessage = 'Approved service pricing status is managed by Admin.';

            return;
        }
        $record = MistriServicePrice::query()
            ->where('mistri_profile_id', $profile->id)
            ->where('service_id', $serviceId)
            ->firstOrFail();

        $record->update(['is_active' => ! $record->is_active]);
        $this->activeFlags[$serviceId] = (bool) $record->is_active;
        $this->flashMessage = $record->is_active ? 'Service pricing activated.' : 'Service pricing paused.';
    }

    public function removeServicePrice(int $serviceId): void
    {
        $profile = $this->partnerProfile();
        if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
            $this->flashMessage = 'Approved service pricing cannot be removed directly. Submit a price change request or contact Admin.';

            return;
        }
        MistriServicePrice::query()
            ->where('mistri_profile_id', $profile->id)
            ->where('service_id', $serviceId)
            ->delete();

        unset($this->prices[$serviceId], $this->pricingTypes[$serviceId], $this->activeFlags[$serviceId]);
        $this->flashMessage = 'Service pricing removed.';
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

        $priceRequests = PartnerChangeRequest::query()
            ->where('mistri_profile_id', $profile->id)
            ->where('request_type', 'price')
            ->orderByDesc('id')
            ->get()
            ->groupBy('target_id');

        return view('livewire.partner.pricing', [
            'services' => $services,
            'existingPrices' => $existingPrices,
            'isApprovedPartner' => $profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved,
            'priceRequests' => $priceRequests,
        ])->title('Service Pricing | Mistri Da');
    }
}
