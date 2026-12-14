<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Services &amp; Skills</h1>
        <p class="text-xs sm:text-sm text-slate-600">Select the service categories and skills you are qualified to perform.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    <form wire:submit="save" class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
        <div>
            <h2 class="text-sm font-extrabold text-[#0A2540] mb-2.5">Service Categories *</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                @foreach ($categories as $cat)
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-[#FF6B00] cursor-pointer text-xs font-semibold">
                        <input type="checkbox" value="{{ $cat->id }}" wire:model.live="selectedCategoryIds" class="rounded text-[#FF6B00]" />
                        <span>{{ $cat->name }}</span>
                    </label>
                @endforeach
            </div>
            @error('selectedCategoryIds') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        @if ($skills->isNotEmpty())
            <div>
                <h2 class="text-sm font-extrabold text-[#0A2540] mb-2.5">Skills</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    @foreach ($skills as $skill)
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-100 bg-slate-50 text-xs cursor-pointer">
                            <input type="checkbox" value="{{ $skill->id }}" wire:model="selectedSkillIds" class="rounded text-[#FF6B00]" />
                            <span>{{ $skill->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endif

        <button type="submit" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-2.5 text-xs font-bold text-white cursor-pointer">
            Save Categories &amp; Skills
        </button>
    </form>
</div>
