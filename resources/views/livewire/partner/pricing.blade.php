<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Mistri-Specific Service Pricing</h1>
            <p class="text-xs sm:text-sm text-slate-600">Set your own price for each service in your selected categories.</p>
        </div>
        <a href="{{ route('partner.services') }}" class="text-xs font-bold text-[#FF6B00] hover:underline">Manage Categories &rarr;</a>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    @if ($services->isEmpty())
        <div class="rounded-[16px] bg-white border border-slate-200 p-8 text-center text-xs sm:text-sm text-slate-600">
            Select at least one service category first to configure your service prices.
        </div>
    @else
        <div class="space-y-3">
            @foreach ($services as $srv)
                @php
                    $configured = $existingPrices->get($srv->id);
                @endphp
                <div class="rounded-[16px] bg-white border border-slate-200 p-4 sm:p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold text-[#FF6B00] uppercase">{{ $srv->category?->name }} @if($srv->subcategory) &middot; {{ $srv->subcategory->name }} @endif</p>
                        <h2 class="text-sm font-extrabold text-[#0A2540]">{{ $srv->name }}</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            @if ($configured)
                                Status: <span class="font-bold {{ $configured->is_active ? 'text-emerald-700' : 'text-slate-500' }}">{{ $configured->is_active ? 'Active' : 'Paused' }}</span>
                            @else
                                Not yet priced
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <input
                            type="number"
                            min="1"
                            step="1"
                            wire:model="prices.{{ $srv->id }}"
                            placeholder="Price (INR)"
                            class="w-32 rounded-[12px] border border-slate-200 px-3 py-2 text-xs font-bold text-[#0A2540]"
                        />
                        <button type="button" wire:click="saveServicePrice({{ $srv->id }})" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2 text-xs font-bold text-white cursor-pointer">
                            Save
                        </button>
                        @if ($configured)
                            <button type="button" wire:click="toggleServiceActive({{ $srv->id }})" class="rounded-[12px] border border-slate-200 px-3 py-2 text-xs font-bold text-[#0A2540] hover:bg-slate-50 cursor-pointer">
                                {{ $configured->is_active ? 'Pause' : 'Activate' }}
                            </button>
                        @endif
                    </div>
                </div>
                @error("prices.{$srv->id}") <p class="text-xs text-rose-600 px-2">{{ $message }}</p> @enderror
            @endforeach
        </div>
    @endif
</div>
