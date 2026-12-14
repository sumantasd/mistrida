<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\ServiceArea;
use Illuminate\Contracts\View\View;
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
    public ?string $flashMessage = null;

    public function mount(): void
    {
        $profile = $this->partnerProfile();
        $areas = $profile->serviceAreas()->get();
        $this->selectedAreaIds = $areas->pluck('id')->all();
        $primary = $areas->firstWhere('pivot.is_primary', true);
        $this->primaryAreaId = $primary?->id ?? ($this->selectedAreaIds[0] ?? null);
    }

    public function save(): void
    {
        $profile = $this->partnerProfile();

        $validated = $this->validate([
            'selectedAreaIds' => ['required', 'array', 'min:1'],
            'selectedAreaIds.*' => ['integer', Rule::exists('service_areas', 'id')->where('is_active', true)],
        ]);

        $areaIds = array_values(array_unique(array_map('intval', $validated['selectedAreaIds'])));
        $primaryId = in_array((int) $this->primaryAreaId, $areaIds, true) ? (int) $this->primaryAreaId : $areaIds[0];

        $syncData = [];
        foreach ($areaIds as $aid) {
            $syncData[$aid] = [
                'radius_km' => 10,
                'is_primary' => $aid === $primaryId,
            ];
        }

        $profile->serviceAreas()->sync($syncData);
        $this->primaryAreaId = $primaryId;
        $this->flashMessage = 'Service areas updated.';
    }

    public function render(): View
    {
        $areas = ServiceArea::query()
            ->where('is_active', true)
            ->with('city:id,name,state')
            ->orderBy('name')
            ->get();

        return view('livewire.partner.areas', [
            'areas' => $areas,
        ])->title('Service Areas | Mistri Da');
    }
}
