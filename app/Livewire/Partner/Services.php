<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\ServiceCategory;
use App\Models\Skill;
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

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $profile = $this->partnerProfile();
        $this->selectedCategoryIds = $profile->categories()->pluck('service_categories.id')->all();
        $this->selectedSkillIds = $profile->skills()->pluck('skills.id')->all();
    }

    public function save(): void
    {
        $profile = $this->partnerProfile();

        $validated = $this->validate([
            'selectedCategoryIds' => ['required', 'array', 'min:1'],
            'selectedCategoryIds.*' => ['integer', Rule::exists('service_categories', 'id')->where('is_active', true)],
            'selectedSkillIds' => ['nullable', 'array'],
            'selectedSkillIds.*' => ['integer', Rule::exists('skills', 'id')->where('is_active', true)],
        ]);

        DB::transaction(function () use ($profile, $validated): void {
            $catIds = array_values(array_unique(array_map('intval', $validated['selectedCategoryIds'])));
            $syncCats = [];
            foreach ($catIds as $cid) {
                $syncCats[$cid] = ['is_active' => true];
            }
            $profile->categories()->sync($syncCats);

            $validSkillIds = Skill::query()
                ->whereIn('id', array_map('intval', $validated['selectedSkillIds'] ?? []))
                ->whereIn('service_category_id', $catIds)
                ->pluck('id')
                ->all();

            $syncSkills = [];
            foreach ($validSkillIds as $sid) {
                $syncSkills[$sid] = ['proficiency_level' => 'intermediate'];
            }
            $profile->skills()->sync($syncSkills);
        });

        $this->flashMessage = 'Categories and skills updated.';
    }

    public function render(): View
    {
        $categories = ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        $selectedCatIds = array_map('intval', $this->selectedCategoryIds);
        $skills = $selectedCatIds !== []
            ? Skill::query()->where('is_active', true)->whereIn('service_category_id', $selectedCatIds)->orderBy('name')->get(['id', 'name', 'service_category_id'])
            : collect();

        return view('livewire.partner.services', [
            'categories' => $categories,
            'skills' => $skills,
        ])->title('Services & Skills | Mistri Da');
    }
}
