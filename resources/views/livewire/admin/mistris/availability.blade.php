<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a> /
                <span class="text-[#092D55] font-semibold">Availability</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold text-[#092D55]">Mistri Availability Schedule</h1>
            <p class="mt-1 text-sm text-slate-600">Manage weekly slots &amp; leave dates (Asia/Kolkata). Job acceptance still requires Active + Verified status.</p>
        </div>

        <select wire:model.live="selectedProfileId" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm min-w-[240px]">
            <option value="">Select Mistri...</option>
            @foreach ($profiles as $p)
                <option value="{{ $p->id }}">{{ $p->provider_code }} — {{ $p->user?->name }}</option>
            @endforeach
        </select>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    @if (! $selectedProfile)
        <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-sm text-slate-500">
            No Mistri profiles available yet.
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Weekly Slots --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                <h2 class="text-base font-bold text-[#092D55]">Weekly Time Slots</h2>
                <form wire:submit="addSlot" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Day</label>
                        <select wire:model="dayOfWeek" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                            @foreach ($days as $num => $label)
                                <option value="{{ $num }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Start</label>
                        <input type="time" wire:model="startTime" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                        @error('startTime') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">End</label>
                        <input type="time" wire:model="endTime" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                        @error('endTime') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="rounded-xl bg-[#FF7900] px-3 py-2 text-xs font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Add Slot</button>
                </form>

                <div class="divide-y divide-slate-100 text-xs">
                    @forelse ($selectedProfile->availabilities as $slot)
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold text-[#092D55]">{{ $days[$slot->day_of_week] ?? $slot->day_of_week }}</span>
                                <span class="font-mono text-slate-600 ml-2">{{ $slot->start_time }} – {{ $slot->end_time }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="toggleSlot({{ $slot->id }})"
                                        class="rounded-full px-2.5 py-0.5 text-[11px] font-medium cursor-pointer {{ $slot->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $slot->is_active ? 'Enabled' : 'Disabled' }}
                                </button>
                                <button type="button" wire:click="deleteSlot({{ $slot->id }})" class="text-rose-600 hover:underline cursor-pointer">Remove</button>
                            </div>
                        </div>
                    @empty
                        <p class="py-4 text-center text-slate-500">No weekly slots configured yet.</p>
                    @endforelse
                </div>
            </div>

            {{-- Unavailable Dates --}}
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                <h2 class="text-base font-bold text-[#092D55]">Unavailable Dates / Leave</h2>
                <form wire:submit="addLeave" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Start Date</label>
                        <input type="date" wire:model="leaveStartDate" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">End Date</label>
                        <input type="date" wire:model="leaveEndDate" class="w-full rounded-xl border border-slate-300 px-2.5 py-2 text-xs">
                        @error('endDate') <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="rounded-xl bg-[#092D55] px-3 py-2 text-xs font-semibold text-white cursor-pointer">Add Leave</button>
                    <div class="sm:col-span-3">
                        <input type="text" wire:model="leaveReason" placeholder="Optional reason..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </form>

                <div class="divide-y divide-slate-100 text-xs">
                    @forelse ($selectedProfile->unavailableDates as $leave)
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <span class="font-mono font-semibold text-slate-900">{{ $leave->start_date->format('d M Y') }} – {{ $leave->end_date->format('d M Y') }}</span>
                                <p class="text-slate-500">{{ $leave->reason ?? 'Unavailable' }}</p>
                            </div>
                            <button type="button" wire:click="deleteLeave({{ $leave->id }})" class="text-rose-600 hover:underline cursor-pointer">Remove</button>
                        </div>
                    @empty
                        <p class="py-4 text-center text-slate-500">No unavailable date ranges scheduled.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
