<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <p class="text-xs font-medium text-slate-500">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
            <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a> /
            <span class="text-[#092D55] font-semibold">Skills</span>
        </p>
        <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Mistri Skills Management</h1>
        <p class="mt-1 text-sm text-slate-600">Maintain category-linked skills and distinguish verified qualifications from unverified claims.</p>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Create/Edit Skill --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">{{ $editingSkillId ? 'Edit Skill' : 'Add Skill' }}</h2>
            <form wire:submit="saveSkill" class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Service Category</label>
                    <select wire:model="service_category_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select Category...</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                    @error('service_category_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Skill Name</label>
                    <input type="text" wire:model="name" placeholder="e.g. Split AC Installation" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">
                    {{ $editingSkillId ? 'Update Skill' : 'Create Skill' }}
                </button>
            </form>
        </div>

        {{-- Assign Skill to Mistri --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <h2 class="text-base font-bold text-[#092D55] mb-3">Assign Skill to Mistri</h2>
            <form wire:submit="assignSkill" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Mistri</label>
                        <select wire:model="assignMistriProfileId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Select Mistri...</option>
                            @foreach ($mistriProfiles as $mp)
                                <option value="{{ $mp->id }}">{{ $mp->provider_code }} — {{ $mp->user?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Skill</label>
                        <select wire:model="assignSkillId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Select Skill...</option>
                            @foreach ($allSkills as $sk)
                                <option value="{{ $sk->id }}">{{ $sk->name }} ({{ $sk->category?->name }})</option>
                            @endforeach
                        </select>
                        @error('skillId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Proficiency</label>
                        <select wire:model="proficiencyLevel" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @foreach ($proficiencyLevels as $lvl)
                                <option value="{{ $lvl }}">{{ ucfirst($lvl) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Experience (Yrs)</label>
                        <input type="number" min="0" max="70" wire:model="experienceYears" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                    <input type="checkbox" wire:model="isVerifiedClaim" class="rounded border-slate-300 text-[#FF7900]">
                    <span>Admin-verified qualification (leave unchecked for unverified claim)</span>
                </label>
                <div>
                    <button type="submit" class="rounded-xl bg-[#092D55] px-4 py-2 text-sm font-semibold text-white hover:bg-[#072240] cursor-pointer">Assign Skill</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Skills Master Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 bg-[#F4F7FB] border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search skills..." class="sm:col-span-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
            <select wire:model.live="categoryFilter" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">All Categories</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($skills->count() === 0)
            <div class="p-8 text-center text-sm text-slate-500">No skills defined yet.</div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Skill</th>
                        <th class="px-5 py-3 font-semibold">Category</th>
                        <th class="px-5 py-3 font-semibold">Assigned Mistris</th>
                        <th class="px-5 py-3 font-semibold text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($skills as $sk)
                        <tr>
                            <td class="px-5 py-3 font-semibold text-[#092D55]">{{ $sk->name }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $sk->category?->name ?? '—' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $sk->mistri_profiles_count }}</td>
                            <td class="px-5 py-3 text-right">
                                <button type="button" wire:click="editSkill({{ $sk->id }})" class="rounded-lg border border-[#092D55]/30 px-2.5 py-1 text-xs font-medium text-[#092D55] cursor-pointer">Edit</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
