<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <a href="{{ route('admin.services.index') }}" class="hover:text-[#092D55]">Services</a> /
                <span class="text-[#092D55] font-semibold">{{ $service->name }}</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">{{ $service->name }}</h1>
            <p class="font-mono text-xs text-slate-500">{{ $service->slug }}</p>
        </div>
        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $service->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
            {{ $service->is_active ? 'Active' : 'Inactive' }}
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-3 text-sm">
            <h2 class="text-base font-bold text-[#092D55]">Service Summary</h2>
            <p><span class="text-slate-500">Category:</span> <span class="font-medium">{{ $service->category?->name }}</span></p>
            <p><span class="text-slate-500">Subcategory:</span> <span class="font-medium">{{ $service->subcategory?->name ?? '—' }}</span></p>
            <p><span class="text-slate-500">Pricing Type:</span> <span class="font-medium">{{ ucfirst(str_replace('_', ' ', $service->pricing_type)) }}</span></p>
            <p><span class="text-slate-500">Base Price:</span> <span class="font-bold text-[#092D55]">&#8377;{{ number_format((float) $service->base_price, 2) }}</span></p>
            <p><span class="text-slate-500">Inspection Fee:</span> <span>&#8377;{{ number_format((float) $service->inspection_fee, 2) }}</span></p>
            <p><span class="text-slate-500">Duration:</span> <span>{{ $service->estimated_duration_mins ? $service->estimated_duration_mins.' mins' : '—' }}</span></p>
            <div class="rounded-xl bg-[#F4F7FB] p-3 text-xs text-slate-700">{{ $service->description ?? 'No description provided.' }}</div>
        </div>

        <div class="lg:col-span-2 space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-3">Assigned Add-ons</h2>
                @if ($service->addons->count() === 0)
                    <p class="text-xs text-slate-500">No add-ons assigned to this service.</p>
                @else
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($service->addons as $addon)
                            <li class="py-2 flex justify-between">
                                <span class="font-semibold text-slate-800">{{ $addon->name }}</span>
                                <span class="font-semibold text-[#FF7900]">&#8377;{{ number_format((float) $addon->price, 2) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-3">Pricing History</h2>
                @if ($service->pricingHistories->count() === 0)
                    <p class="text-xs text-slate-500">No pricing changes recorded.</p>
                @else
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($service->pricingHistories as $hist)
                            <li class="py-2 flex justify-between gap-2">
                                <span>{{ ucfirst(str_replace('_', ' ', $hist->new_pricing_type)) }} — &#8377;{{ number_format((float) $hist->new_base_price, 2) }}</span>
                                <span class="text-slate-400">{{ $hist->actor?->name ?? 'System' }} &bull; {{ $hist->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</div>
