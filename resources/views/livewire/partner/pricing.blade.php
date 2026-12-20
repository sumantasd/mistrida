<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Mistri-Specific Service Pricing</h1>
            <p class="text-xs sm:text-sm text-slate-600">Set fixed prices or Quote-based pricing ("Pricing by Mistri") for your services.</p>
        </div>
        <a href="{{ route('partner.services') }}" class="text-xs font-bold text-[#FF6B00] hover:underline">Manage Services &rarr;</a>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    @if ($isApprovedPartner ?? false)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900">
            <strong>Admin Approval Required:</strong> Price updates require Admin approval. Your existing approved prices remain active until a change request is approved.
        </div>
    @endif

    @if ($services->isEmpty())
        <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-xs sm:text-sm text-slate-600">
            Select at least one service category first to configure your service prices.
        </div>
    @else
        <div class="space-y-3">
            @foreach ($services as $srv)
                @php
                    $configured = $existingPrices->get($srv->id);
                    $mode = $pricingTypes[$srv->id] ?? 'fixed';
                @endphp
                <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold text-[#FF6B00] uppercase">{{ $srv->category?->name }} @if($srv->subcategory) &middot; {{ $srv->subcategory->name }} @endif</p>
                        <h2 class="text-sm sm:text-base font-extrabold text-[#0A2540]">{{ $srv->name }}</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            @if ($configured)
                                Status:
                                <span class="font-bold {{ $configured->is_active ? 'text-emerald-700' : 'text-slate-500' }}">{{ $configured->is_active ? 'Active' : 'Paused' }}</span>
                                &bull;
                                @if (($configured->pricing_type ?? 'fixed') === 'quote_based' || (float) $configured->price <= 0)
                                    <span class="font-semibold text-[#0A2540]">Pricing by Mistri / Request a Quote</span>
                                @else
                                    <span class="font-bold text-[#0A2540]">&#8377;{{ number_format((float) $configured->price, 0) }}</span>
                                @endif
                            @else
                                Not yet priced
                            @endif
                        </p>
                        @php $latestPriceReq = ($priceRequests ?? collect())->get($srv->id)?->first(); @endphp
                        @if ($latestPriceReq)
                            <p class="mt-1 text-[11px] font-semibold {{ $latestPriceReq->status === 'approved' ? 'text-emerald-700' : ($latestPriceReq->status === 'rejected' ? 'text-rose-700' : 'text-amber-700') }}">
                                Request: {{ $latestPriceReq->status === 'pending' ? 'Pending Approval' : ucfirst($latestPriceReq->status) }}
                                (&#8377;{{ number_format((float) ($latestPriceReq->requested_payload['price'] ?? 0), 0) }})
                                @if ($latestPriceReq->status === 'rejected' && $latestPriceReq->rejection_reason)
                                    &mdash; Reason: {{ $latestPriceReq->rejection_reason }}
                                @endif
                            </p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <select wire:model.live="pricingTypes.{{ $srv->id }}" class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-2 text-xs font-semibold text-[#0A2540]">
                            <option value="fixed">Fixed Price</option>
                            <option value="quote_based">Request a Quote</option>
                        </select>

                        @if ($mode === 'fixed')
                            <input
                                type="number"
                                min="1"
                                step="1"
                                wire:model="prices.{{ $srv->id }}"
                                placeholder="Price (INR)"
                                class="w-28 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-[#0A2540]"
                            />
                        @endif

                        <button type="button" wire:click="saveServicePrice({{ $srv->id }})" class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2 text-xs font-bold text-white cursor-pointer">
                            Save
                        </button>
                        @if ($configured)
                            <button type="button" wire:click="toggleServiceActive({{ $srv->id }})" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-[#0A2540] hover:bg-slate-50 cursor-pointer">
                                {{ $configured->is_active ? 'Pause' : 'Activate' }}
                            </button>
                            <button type="button" wire:click="removeServicePrice({{ $srv->id }})" class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-bold text-rose-600 hover:bg-rose-50 cursor-pointer">
                                Remove
                            </button>
                        @endif
                    </div>
                </div>
                @error("prices.{$srv->id}") <p class="text-xs text-rose-600 px-2">{{ $message }}</p> @enderror
            @endforeach
        </div>
    @endif
</div>
