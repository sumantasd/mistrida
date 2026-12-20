<?php

namespace App\Livewire\Partner;

use App\Enums\PartnerApplicationStatus;
use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\MistriServicePrice;
use App\Models\PartnerChangeRequest;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Services\Admin\PartnerChangeRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Services extends Component
{
    use ResolvesPartnerProfile;

    /** @var array<int, int|string> */
    public array $selectedCategoryIds = [];

    /** @var array<int, int|string> */
    public array $selectedSkillIds = [];

    /** @var array<int, int|string> */
    public array $selectedServiceIds = [];

    public string $search = '';

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $profile = $this->partnerProfile();
        $this->selectedCategoryIds = $profile->categories()->pluck('service_categories.id')->all();
        $this->selectedSkillIds = $profile->skills()->pluck('skills.id')->all();
        $this->selectedServiceIds = MistriServicePrice::query()
            ->where('mistri_profile_id', $profile->id)
            ->where('is_active', true)
            ->pluck('service_id')
            ->all();
    }

    public function removeSelectedService(int $serviceId): void
    {
        $this->selectedServiceIds = array_values(array_filter(
            array_map('intval', $this->selectedServiceIds),
            static fn (int $id): bool => $id !== $serviceId
        ));
    }

    public function save(PartnerChangeRequestService $changeRequests): void
    {
        $profile = $this->partnerProfile();

        $validated = $this->validate([
            'selectedCategoryIds' => ['required', 'array', 'min:1'],
            'selectedCategoryIds.*' => ['integer', Rule::exists('service_categories', 'id')->where('is_active', true)],
            'selectedSkillIds' => ['nullable', 'array'],
            'selectedSkillIds.*' => ['integer', Rule::exists('skills', 'id')->where('is_active', true)],
            'selectedServiceIds' => ['nullable', 'array'],
            'selectedServiceIds.*' => ['integer', Rule::exists('services', 'id')->where('is_active', true)],
        ]);

        $catIds = array_values(array_unique(array_map('intval', $validated['selectedCategoryIds'])));
        $validSkillIds = Skill::query()
            ->whereIn('id', array_unique(array_map('intval', $validated['selectedSkillIds'] ?? [])))
            ->whereIn('service_category_id', $catIds)
            ->pluck('id')
            ->all();
        $validServiceIds = Service::query()
            ->whereIn('id', array_unique(array_map('intval', $validated['selectedServiceIds'] ?? [])))
            ->whereIn('category_id', $catIds)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if ($profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved) {
            $existingCatIds = $profile->categories()->wherePivot('is_active', true)->pluck('service_categories.id')->all();
            $existingSkillIds = $profile->skills()->pluck('skills.id')->all();
            $existingServiceIds = MistriServicePrice::query()
                ->where('mistri_profile_id', $profile->id)
                ->where('is_active', true)
                ->pluck('service_id')
                ->all();

            $createdCount = 0;
            foreach (array_diff($catIds, $existingCatIds) as $newCatId) {
                $changeRequests->submitRequest($profile, 'category', (int) $newCatId, null, ['service_category_id' => (int) $newCatId]);
                $createdCount++;
            }
            foreach (array_diff($validSkillIds, $existingSkillIds) as $newSkillId) {
                $changeRequests->submitRequest($profile, 'skill', (int) $newSkillId, null, ['skill_id' => (int) $newSkillId, 'proficiency_level' => 'intermediate']);
                $createdCount++;
            }
            foreach (array_diff($validServiceIds, $existingServiceIds) as $newServiceId) {
                $srv = Service::find($newServiceId);
                $changeRequests->submitRequest($profile, 'service', (int) $newServiceId, null, [
                    'service_id' => (int) $newServiceId,
                    'pricing_type' => $srv?->pricing_type ?? 'fixed',
                    'price' => (float) ($srv?->base_price ?? 0),
                ]);
                $createdCount++;
            }

            // Keep active selections intact in UI
            $this->selectedCategoryIds = $existingCatIds;
            $this->selectedSkillIds = $existingSkillIds;
            $this->selectedServiceIds = $existingServiceIds;

            $this->flashMessage = $createdCount > 0
                ? "{$createdCount} new addition request(s) submitted for Admin approval. Existing approved services remain active."
                : 'No new additions selected. Existing approved services and skills remain active.';

            return;
        }

        DB::transaction(function () use ($profile, $catIds, $validSkillIds, $validServiceIds): void {
            $syncCats = [];
            foreach ($catIds as $cid) {
                $syncCats[$cid] = ['is_active' => true];
            }
            $profile->categories()->sync($syncCats);

            $syncSkills = [];
            foreach ($validSkillIds as $sid) {
                $syncSkills[$sid] = ['proficiency_level' => 'intermediate'];
            }
            $profile->skills()->sync($syncSkills);

            foreach ($validServiceIds as $srvId) {
                $existing = MistriServicePrice::query()
                    ->where('mistri_profile_id', $profile->id)
                    ->where('service_id', $srvId)
                    ->first();

                if ($existing) {
                    $existing->update(['is_active' => true]);
                } else {
                    MistriServicePrice::create([
                        'mistri_profile_id' => $profile->id,
                        'service_id' => $srvId,
                        'price' => 0,
                        'pricing_type' => 'quote_based',
                        'is_active' => true,
                    ]);
                }
            }

            if ($this->selectedServiceIds !== [] || MistriServicePrice::query()->where('mistri_profile_id', $profile->id)->exists()) {
                MistriServicePrice::query()
                    ->where('mistri_profile_id', $profile->id)
                    ->whereNotIn('service_id', $validServiceIds)
                    ->update(['is_active' => false]);
            }

            $this->selectedCategoryIds = $catIds;
            $this->selectedSkillIds = $validSkillIds;
            $this->selectedServiceIds = $validServiceIds;
        });

        $this->flashMessage = 'Categories, services, and skills updated.';
    }

    public function render(): View
    {
        $categories = ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        $selectedCatIds = array_values(array_unique(array_map('intval', $this->selectedCategoryIds)));
        $skills = $selectedCatIds !== []
            ? Skill::query()->where('is_active', true)->whereIn('service_category_id', $selectedCatIds)->orderBy('name')->get(['id', 'name', 'service_category_id'])
            : collect();

        $searchTerm = trim($this->search);
        $services = $selectedCatIds !== []
            ? Service::query()
                ->where('is_active', true)
                ->whereIn('category_id', $selectedCatIds)
                ->when($searchTerm !== '', fn ($q) => $q->where('name', 'like', "%{$searchTerm}%"))
                ->with(['category:id,name', 'subcategory:id,name'])
                ->orderBy('category_id')
                ->orderBy('subcategory_id')
                ->orderBy('sort_order')
                ->get(['id', 'category_id', 'subcategory_id', 'name'])
            : collect();

        $selectedServices = $this->selectedServiceIds !== []
            ? Service::query()->whereIn('id', array_map('intval', $this->selectedServiceIds))->get(['id', 'name'])
            : collect();

        $profile = $this->partnerProfile();
        $changeRequests = PartnerChangeRequest::query()
            ->where('mistri_profile_id', $profile->id)
            ->whereIn('request_type', ['category', 'skill', 'service'])
            ->orderByDesc('id')
            ->get();

        return view('livewire.partner.services', [
            'categories' => $categories,
            'skills' => $skills,
            'services' => $services,
            'selectedServices' => $selectedServices,
            'isApprovedPartner' => $profile->effectiveApplicationStatus() === PartnerApplicationStatus::Approved,
            'changeRequests' => $changeRequests,
        ])->title('Services & Skills | Mistri Da');
    }
}
