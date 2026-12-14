<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Service Areas</h1>
        <p class="text-xs sm:text-sm text-slate-600">Choose the cities and localities where you accept bookings.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    <form wire:submit="save" class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
            @foreach ($areas as $area)
                <div class="p-3 rounded-xl border border-slate-200 flex items-center justify-between gap-2 text-xs">
                    <label class="flex items-center gap-2 cursor-pointer min-w-0">
                        <input type="checkbox" value="{{ $area->id }}" wire:model="selectedAreaIds" class="rounded text-[#FF6B00]" />
                        <span class="truncate"><strong>{{ $area->name }}</strong> ({{ $area->city?->name }})</span>
                    </label>
                    <label class="flex items-center gap-1 text-[10px] font-bold text-slate-500 shrink-0 cursor-pointer">
                        <input type="radio" name="primaryArea" value="{{ $area->id }}" wire:model="primaryAreaId" class="text-[#FF6B00]" />
                        <span>Primary</span>
                    </label>
                </div>
            @endforeach
        </div>
        @error('selectedAreaIds') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

        <button type="submit" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-2.5 text-xs font-bold text-white cursor-pointer">
            Save Service Areas
        </button>
    </form>
</div>
