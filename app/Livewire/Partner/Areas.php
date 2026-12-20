<?php

namespace App\Livewire\Partner;

use App\Enums\PartnerApplicationStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\PartnerChangeRequest;
use App\Models\ServiceArea;
use App\Services\Admin\PartnerChangeRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Areas extends Component
{
    use ResolvesPartnerProfile;

    /** @var array<int, int|string> */
    public array $selectedAreaIds = [];
    public ?int $primaryAreaId = null;

    public string $city = '';
    public string $state = '';
    public int $serviceRadiusKm = 10;

    /** @var array<int, string> */
    public array $servicePincodes = [];
    public string $newPincode = '';

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $profile = $this->partnerProfile();
        $areas = $profile->serviceAreas()->get();
        $this->selectedAreaIds = $areas->pluck('id')->all();
        $primary = $areas->firstWhere('pivot.is_primary', true);
        $this->primaryAreaId = $primary?->id ?? ($this->selectedAreaIds[0] ?? null);

        $this->city = (string) ($profile->city ?? '');
        $this->state = (string) ($profile->state ?? '');
        $this->serviceRadiusKm = max(1, (int) ($profile->service_radius_km ?? 10));
        $this->servicePincodes = is_array($profile->service_pincodes) ? array_values($profile->service_pincodes) : [];
    }

    public function addPincode(): void
    {
        $profile = $this->partnerProfile();
        if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
            $this->addError('newPincode', 'Approved partners cannot add arbitrary PIN codes. Select Admin-configured service areas instead.');

            return;
        }
        $this->resetErrorBag('newPincode');
        $pin = trim($this->newPincode);

        $this->validate([
            'newPincode' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'newPincode.regex' => 'PIN code must be a valid 6-digit number.',
        ]);

        if (! in_array($pin, $this->servicePincodes, true)) {
            $this->servicePincodes[] = $pin;
        }

        $this->newPincode = '';
    }

    public function removePincode(string $pin): void
    {
        $this->servicePincodes = array_values(array_filter(
            $this->servicePincodes,
            static fn (string $item): bool => $item !== $pin
        ));
    }

    public function save(PartnerChangeRequestService $changeRequests): void
    {
        $profile = $this->partnerProfile();

        $validated = $this->validate([
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'serviceRadiusKm' => ['required', 'integer', 'min:1', 'max:100'],
            'servicePincodes' => ['nullable', 'array'],
            'servicePincodes.*' => ['string', 'regex:/^\d{6}$/'],
            'selectedAreaIds' => ['required', 'array', 'min:1'],
            'selectedAreaIds.*' => ['integer', Rule::exists('service_areas', 'id')->where('is_active', true)],
        ]);

        $areaIds = array_values(array_unique(array_map('intval', $validated['selectedAreaIds'])));
        $primaryId = in_array((int) $this->primaryAreaId, $areaIds, true) ? (int) $this->primaryAreaId : $areaIds[0];
        $pins = array_values(array_unique($validated['servicePincodes'] ?? []));

        if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
            $existingAreaIds = $profile->serviceAreas()->pluck('service_areas.id')->all();
            $toAdd = array_diff($areaIds, $existingAreaIds);
            $toRemove = array_diff($existingAreaIds, $areaIds);

            $count = 0;
            foreach ($toAdd as $aid) {
                $changeRequests->submitRequest($profile, 'area_add', (int) $aid, null, [
                    'service_area_id' => (int) $aid,
                    'radius_km' => (int) $validated['serviceRadiusKm'],
                    'is_primary' => ((int) $aid === $primaryId),
                ]);
                $count++;
            }
            foreach ($toRemove as $aid) {
                $changeRequests->submitRequest($profile, 'area_remove', (int) $aid, ['service_area_id' => (int) $aid], [
                    'service_area_id' => (int) $aid,
                ]);
                $count++;
            }

            $this->selectedAreaIds = $existingAreaIds;
            $this->flashMessage = $count > 0
                ? "{$count} service area change request(s) submitted for Admin approval. Approved service areas remain unchanged."
                : 'No new area changes submitted. Approved service areas remain active.';

            return;
        }

        DB::transaction(function () use ($profile, $areaIds, $primaryId, $validated, $pins): void {
            $syncData = [];
            foreach ($areaIds as $aid) {
                $syncData[$aid] = [
                    'radius_km' => (int) $validated['serviceRadiusKm'],
                    'is_primary' => $aid === $primaryId,
                ];
            }

            $profile->serviceAreas()->sync($syncData);
            $profile->forceFill([
                'city' => trim(strip_tags((string) ($validated['city'] ?? ''))) ?: null,
                'state' => trim(strip_tags((string) ($validated['state'] ?? ''))) ?: null,
                'service_radius_km' => (int) $validated['serviceRadiusKm'],
                'service_pincodes' => $pins !== [] ? $pins : null,
            ])->save();
        });

        $this->primaryAreaId = $primaryId;
        $this->servicePincodes = $pins;
        $this->flashMessage = 'Service areas and coverage updated.';
    }

    public function render(): View
    {
        $areas = ServiceArea::query()
            ->where('is_active', true)
            ->with('city:id,name,state')
            ->orderBy('name')
            ->get();

        $profile = $this->partnerProfile();
        $areaRequests = PartnerChangeRequest::query()
            ->where('mistri_profile_id', $profile->id)
            ->whereIn('request_type', ['area_add', 'area_remove'])
            ->orderByDesc('id')
            ->get();

        return view('livewire.partner.areas', [
            'areas' => $areas,
            'isApprovedPartner' => $profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved,
            'areaRequests' => $areaRequests,
        ])->title('Service Areas | Mistri Da');
    }
}
