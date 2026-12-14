<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Availability &amp; Leave</h1>
            <p class="text-xs sm:text-sm text-slate-600">Manage your weekly working hours and temporary leave dates.</p>
        </div>
        <button type="button" wire:click="toggleGeneralAvailability" class="rounded-[12px] px-4 py-2.5 text-xs font-bold text-white cursor-pointer {{ $profile->is_available ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-600 hover:bg-slate-700' }}">
            {{ $profile->is_available ? 'Accepting Bookings (Pause)' : 'Paused (Resume Bookings)' }}
        </button>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Weekly Slots --}}
        <div class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Weekly Working Slots</h2>
            <form wire:submit="addSlot" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Day</label>
                    <select wire:model="dayOfWeek" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs">
                        @foreach ([0=>'Sunday',1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday'] as $d => $label)
                            <option value="{{ $d }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Start</label>
                    <input type="time" wire:model="startTime" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">End</label>
                    <input type="time" wire:model="endTime" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs" />
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2 text-xs font-bold text-white cursor-pointer">Add Slot</button>
                </div>
            </form>

            <div class="space-y-2 pt-2">
                @php $dayNames = [0=>'Sunday',1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday']; @endphp
                @forelse ($profile->availabilities as $slot)
                    <div class="flex items-center justify-between gap-2 p-3 rounded-xl border border-slate-100 bg-slate-50 text-xs">
                        <span><strong>{{ $dayNames[$slot->day_of_week] ?? 'Day' }}</strong> &middot; {{ substr((string)$slot->start_time, 0, 5) }} – {{ substr((string)$slot->end_time, 0, 5) }}</span>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="toggleSlot({{ $slot->id }})" class="font-bold {{ $slot->is_active ? 'text-emerald-700' : 'text-slate-400' }} cursor-pointer">{{ $slot->is_active ? 'Active' : 'Paused' }}</button>
                            <button type="button" wire:click="deleteSlot({{ $slot->id }})" class="font-bold text-rose-600 cursor-pointer">Remove</button>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No weekly slots configured yet.</p>
                @endforelse
            </div>
        </div>

        {{-- Leave / Unavailable Dates --}}
        <div class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">Temporary Leave / Unavailable Dates</h2>
            <form wire:submit="addLeave" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-[#0A2540] mb-1">From Date *</label>
                        <input type="date" wire:model="leaveStartDate" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs" />
                        @error('leaveStartDate') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-[#0A2540] mb-1">To Date *</label>
                        <input type="date" wire:model="leaveEndDate" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs" />
                        @error('leaveEndDate') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Reason (Optional)</label>
                    <input type="text" wire:model="leaveReason" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs" placeholder="Personal leave / festival" />
                </div>
                <button type="submit" class="rounded-[12px] bg-[#0A2540] hover:bg-[#12375c] px-5 py-2 text-xs font-bold text-white cursor-pointer">Add Leave Range</button>
            </form>

            <div class="space-y-2 pt-2">
                @forelse ($profile->unavailableDates as $leave)
                    <div class="flex items-center justify-between gap-2 p-3 rounded-xl border border-slate-100 bg-slate-50 text-xs">
                        <div>
                            <p class="font-bold text-[#0A2540]">{{ $leave->start_date?->format('d M Y') }} – {{ $leave->end_date?->format('d M Y') }}</p>
                            @if ($leave->reason) <p class="text-slate-500">{{ $leave->reason }}</p> @endif
                        </div>
                        <button type="button" wire:click="deleteLeave({{ $leave->id }})" class="font-bold text-rose-600 cursor-pointer">Remove</button>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No upcoming leave dates scheduled.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
