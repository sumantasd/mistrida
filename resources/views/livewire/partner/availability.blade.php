<div class="space-y-5">
    <x-partner.page-header title="Availability & Leave" subtitle="Manage your weekly working hours and temporary leave dates.">
        <x-slot:actions>
            <button type="button" wire:click="toggleGeneralAvailability" wire:loading.attr="disabled" class="rounded-xl px-4 py-2.5 min-h-[42px] text-xs font-extrabold text-white cursor-pointer transition {{ $profile->is_available ? 'bg-[#079669] hover:bg-emerald-700' : 'bg-[#718096] hover:bg-slate-700' }}">
                {{ $profile->is_available ? 'Accepting Bookings (Pause)' : 'Paused (Resume Bookings)' }}
            </button>
        </x-slot:actions>
    </x-partner.page-header>

    <x-partner.flash-banner :flash-message="$flashMessage" :error-message="$errorMessage" />

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Weekly Slots --}}
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-6 shadow-2xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0C2942]">Weekly Working Slots</h2>
            <form wire:submit="addSlot" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block text-xs font-bold text-[#0C2942] mb-1">Day</label>
                    <select wire:model="dayOfWeek" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2.5 min-h-[42px] text-xs font-semibold text-[#0C2942]">
                        @foreach ([0=>'Sunday',1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday'] as $d => $label)
                            <option value="{{ $d }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0C2942] mb-1">Start</label>
                    <input type="time" wire:model="startTime" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2.5 min-h-[42px] text-xs font-semibold text-[#0C2942]" />
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0C2942] mb-1">End</label>
                    <input type="time" wire:model="endTime" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2.5 min-h-[42px] text-xs font-semibold text-[#0C2942]" />
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto rounded-xl bg-[#F47716] hover:bg-[#e56d00] px-5 py-2.5 min-h-[42px] text-xs font-extrabold text-white cursor-pointer transition">Add Slot</button>
                </div>
            </form>

            <div class="space-y-2 pt-2">
                @php $dayNames = [0=>'Sunday',1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday']; @endphp
                @forelse ($profile->availabilities as $slot)
                    <div class="flex items-center justify-between gap-2 p-3 rounded-xl border border-slate-200/70 bg-[#F4F7FA] text-xs">
                        <span class="font-semibold text-[#0C2942]"><strong>{{ $dayNames[$slot->day_of_week] ?? 'Day' }}</strong> &middot; {{ substr((string)$slot->start_time, 0, 5) }} – {{ substr((string)$slot->end_time, 0, 5) }}</span>
                        <div class="flex items-center gap-3">
                            <button type="button" wire:click="toggleSlot({{ $slot->id }})" class="font-bold {{ $slot->is_active ? 'text-[#079669]' : 'text-[#718096]' }} cursor-pointer">{{ $slot->is_active ? 'Active' : 'Paused' }}</button>
                            <button type="button" wire:click="deleteSlot({{ $slot->id }})" class="font-bold text-[#DC3545] cursor-pointer">Remove</button>
                        </div>
                    </div>
                @empty
                    <x-partner.empty-state title="No weekly slots yet" message="Add your working hours above so customers know when to book." class="border-0 bg-[#F4F7FA]" />
                @endforelse
            </div>
        </div>

        {{-- Leave / Unavailable Dates --}}
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-6 shadow-2xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0C2942]">Temporary Leave / Unavailable Dates</h2>
            <form wire:submit="addLeave" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-[#0C2942] mb-1">From Date *</label>
                        <input type="date" wire:model="leaveStartDate" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2.5 min-h-[42px] text-xs font-semibold text-[#0C2942]" />
                        @error('leaveStartDate') <p class="mt-1 text-xs text-[#DC3545]">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-[#0C2942] mb-1">To Date *</label>
                        <input type="date" wire:model="leaveEndDate" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2.5 min-h-[42px] text-xs font-semibold text-[#0C2942]" />
                        @error('leaveEndDate') <p class="mt-1 text-xs text-[#DC3545]">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-[#0C2942] mb-1">Reason (Optional)</label>
                    <input type="text" wire:model="leaveReason" class="w-full rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2.5 min-h-[42px] text-xs text-[#0C2942]" placeholder="Personal leave / festival" />
                </div>
                <button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto rounded-xl bg-[#0C2942] hover:bg-[#123B59] px-5 py-2.5 min-h-[42px] text-xs font-extrabold text-white cursor-pointer transition">Add Leave Range</button>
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
