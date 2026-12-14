<?php

namespace App\Livewire\Admin\Mistris;

use App\Models\MistriProfile;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Admin\MistriOperationsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Skills extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public ?int $editingSkillId = null;

    public string $service_category_id = '';

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    public string $assignMistriProfileId = '';

    public string $assignSkillId = '';

    public string $proficiencyLevel = 'intermediate';

    public int $experienceYears = 0;

    public bool $isVerifiedClaim = false;

    public ?string $flashSuccess = null;

    public function mount(MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function saveSkill(MistriOperationsService $service): void
    {
        $validated = $this->validate([
            'service_category_id' => ['required', 'integer', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $skill = $service->saveSkill($this->actor(), $this->editingSkillId, $validated);
        $this->flashSuccess = "Skill [{$skill->name}] saved.";
        $this->reset(['editingSkillId', 'name', 'description']);
        $this->is_active = true;
    }

    public function editSkill(int $skillId, MistriOperationsService $service): void
    {
        $service->authorizeAdmin($this->actor());
        $skill = Skill::query()->findOrFail($skillId);
        $this->editingSkillId = $skill->id;
        $this->service_category_id = (string) $skill->service_category_id;
        $this->name = $skill->name;
        $this->description = (string) ($skill->description ?? '');
        $this->is_active = $skill->is_active;
    }

    public function assignSkill(MistriOperationsService $service): void
    {
        $this->validate([
            'assignMistriProfileId' => ['required', 'integer', 'exists:mistri_profiles,id'],
            'assignSkillId' => ['required', 'integer', 'exists:skills,id'],
            'proficiencyLevel' => ['required', Rule::in(MistriOperationsService::PROFICIENCY_LEVELS)],
            'experienceYears' => ['required', 'integer', 'min:0', 'max:70'],
            'isVerifiedClaim' => ['boolean'],
        ]);

        $service->assignSkillToMistri(
            actor: $this->actor(),
            mistriProfileId: (int) $this->assignMistriProfileId,
            skillId: (int) $this->assignSkillId,
            proficiencyLevel: $this->proficiencyLevel,
            experienceYears: $this->experienceYears,
            isVerifiedClaim: $this->isVerifiedClaim,
        );

        $this->flashSuccess = 'Skill assigned to Mistri.';
    }

    public function removeSkill(int $profileId, int $skillId, MistriOperationsService $service): void
    {
        $service->removeSkillFromMistri($this->actor(), $profileId, $skillId);
        $this->flashSuccess = 'Skill removed from Mistri.';
    }

    public function render(MistriOperationsService $service): View
    {
        return view('livewire.admin.mistris.skills', [
            'skills' => $service->paginateSkills(
                $this->actor(),
                $this->search,
                $this->categoryFilter !== '' ? (int) $this->categoryFilter : null,
                10
            ),
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'allSkills' => Skill::query()->with('category:id,name')->where('is_active', true)->orderBy('name')->get(['id', 'service_category_id', 'name']),
            'mistriProfiles' => MistriProfile::query()->with(['user:id,name', 'skills.category'])->orderBy('provider_code')->get(),
            'proficiencyLevels' => MistriOperationsService::PROFICIENCY_LEVELS,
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
