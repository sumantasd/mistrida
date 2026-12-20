<div class="space-y-6">
    @php
        $cStatus = $customer->status?->value ?? 'inactive';
        $badge = match ($cStatus) {
            'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'suspended' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-slate-100 text-slate-600 border-slate-200',
        };
    @endphp

    {{-- Header --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <a href="{{ route('admin.customers.index') }}" class="hover:text-[#092D55]">Customers</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">{{ $customer->name }}</span>
            </p>
            <div class="mt-2 flex items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold text-[#092D55]">{{ $customer->name }}</h1>
                <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $badge }}">
                    {{ ucfirst($cStatus) }}
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="openEdit"
                    class="rounded-xl border border-[#092D55]/30 px-4 py-2 text-sm font-semibold text-[#092D55] hover:bg-[#092D55]/5 cursor-pointer">
                Edit Profile
            </button>
            @if ($cStatus !== 'active')
                <button type="button" wire:click="confirmStatusChange('active')"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 cursor-pointer">
                    Activate
                </button>
            @else
                <button type="button" wire:click="confirmStatusChange('suspended')"
                        class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                    Suspend
                </button>
                <button type="button" wire:click="confirmStatusChange('inactive')"
                        class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">
                    Deactivate
                </button>
            @endif
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $flashSuccess }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Account & Profile Details --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-base font-bold text-[#092D55]">Account &amp; Profile</h2>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Phone</dt>
                    <dd class="font-mono text-slate-900">{{ $customer->phone }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Email</dt>
                    <dd class="text-slate-900">{{ $customer->email ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Alternate Phone</dt>
                    <dd class="font-mono text-slate-700">{{ $customer->customerProfile?->alternate_phone ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Gender</dt>
                    <dd class="text-slate-700">{{ $customer->customerProfile?->gender ? ucfirst($customer->customerProfile->gender) : '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Date of Birth</dt>
                    <dd class="text-slate-700">{{ $customer->customerProfile?->dob?->format('d M Y') ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Registered Devices</dt>
                    <dd class="font-semibold text-[#092D55]">{{ $customer->devices_count }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Last Login</dt>
                    <dd class="text-slate-700">{{ $customer->last_login_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'Never' }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500 mb-1">Admin Notes</dt>
                    <dd class="rounded-xl bg-[#F4F7FB] p-3 text-xs text-slate-700">{{ $customer->customerProfile?->notes ?? 'No notes recorded.' }}</dd>
                </div>
            </dl>
        </div>

        {{-- Booking History --}}
        <div class="lg:col-span-2 rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-bold text-[#092D55]">Booking History</h2>
                @if (! $bookingHistory['available'])
                    <span class="rounded-full bg-[#FFF4E8] px-2.5 py-0.5 text-xs font-semibold text-[#FF7900]">Coming Soon (Phase 6)</span>
                @endif
            </div>

            @if (! $bookingHistory['available'])
                <div class="rounded-xl bg-[#F4F7FB] border border-dashed border-slate-300 p-8 text-center">
                    <p class="text-sm font-semibold text-[#092D55]">Bookings Module Not Yet Available</p>
                    <p class="mt-1 text-xs text-slate-500">Customer booking history will appear here once Phase 6 (Booking System) is implemented.</p>
                </div>
            @elseif (count($bookingHistory['items']) === 0)
                <div class="rounded-xl bg-[#F4F7FB] p-8 text-center text-sm text-slate-600">
                    No bookings recorded for this customer yet.
                </div>
            @endif
        </div>
    </div>

    {{-- Edit Modal --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Edit Customer Profile</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="saveCustomer" class="p-6 space-y-4 overflow-y-auto bg-[#F8FAFC]">
                    {{-- 1. Basic Information --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 space-y-3">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">1. Basic Information</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Full Name *</label>
                                <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Phone Number</label>
                                <input type="text" value="{{ $customer->phone }}" disabled class="w-full rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-sm text-slate-600 cursor-not-allowed">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Email</label>
                                <input type="email" wire:model="email" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    {{-- 2. Personal Details --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 space-y-3">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">2. Personal Details</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Alternate Phone</label>
                                <input type="text" wire:model="alternate_phone" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Gender</label>
                                <select wire:model="gender" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                    <option value="">Unspecified</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Date of Birth</label>
                                <input type="date" wire:model="dob" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                            </div>
                        </div>
                    </div>

                    {{-- 3. Additional Information --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 space-y-3">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">3. Additional Information</h4>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Admin Notes</label>
                            <textarea wire:model="notes" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none"></textarea>
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end gap-3">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-5 py-2 text-sm font-bold text-white hover:bg-[#e56d00] cursor-pointer">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Status Confirmation Modal --}}
    @if ($showStatusConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Confirm Account Status</h3>
                <p class="text-sm text-slate-600">
                    Set <span class="font-semibold text-slate-900">{{ $customer->name }}</span> to
                    <span class="font-semibold text-slate-900">{{ ucfirst($statusTargetValue) }}</span>?
                </p>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeStatusChange" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Confirm</button>
                </div>
            </div>
        </div>
    @endif
</div>
