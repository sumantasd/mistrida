<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">Customers</span>
            </p>
            <h1 class="mt-1 text-xl sm:text-2xl font-bold tracking-tight text-[#092D55]">Customer Management</h1>
            <p class="mt-1 text-sm text-slate-600">Search, filter, create, edit, and manage customer accounts.</p>
        </div>

        <button type="button"
                wire:click="openCreate"
                class="inline-flex items-center justify-center rounded-xl bg-[#FF7900] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e56d00] transition-colors cursor-pointer shrink-0">
            + Add Customer
        </button>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between gap-3">
            <span>{{ $flashSuccess }}</span>
            <button type="button" wire:click="$set('flashSuccess', null)" class="text-xs font-semibold text-emerald-700 hover:underline cursor-pointer">Dismiss</button>
        </div>
    @endif

    {{-- Filters --}}
    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 sm:p-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="lg:col-span-2">
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search by name, phone, or email..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
            </div>
            <div>
                <select wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $statusOpt)
                        <option value="{{ $statusOpt->value }}">{{ ucfirst($statusOpt->value) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <input type="date" wire:model.live="dateFrom" aria-label="Registered from"
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
            </div>
            <div>
                <input type="date" wire:model.live="dateTo" aria-label="Registered to"
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
            </div>
        </div>
    </div>

    {{-- Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div wire:loading.flex wire:target="search,statusFilter,dateFrom,dateTo,gotoPage,nextPage,previousPage"
             class="px-5 py-2 bg-[#092D55]/5 border-b border-slate-200 text-xs font-medium text-[#092D55]">
            Loading customers...
        </div>

        @if ($customers->count() === 0)
            <div class="p-10 text-center">
                <p class="text-base font-semibold text-[#092D55]">No customers found</p>
                <p class="mt-1 text-sm text-slate-500">Adjust your search/filters or add a new customer account.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Customer</th>
                            <th class="px-5 py-3 font-semibold">Phone</th>
                            <th class="px-5 py-3 font-semibold">Devices</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold">Registered</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($customers as $customer)
                            @php
                                $cStatus = $customer->status?->value ?? 'inactive';
                                $badge = match ($cStatus) {
                                    'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'suspended' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-slate-100 text-slate-600 border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $customer->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $customer->email ?? 'No email' }}</p>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-700">{{ $customer->phone }}</td>
                                <td class="px-5 py-3.5 text-xs text-slate-600">{{ $customer->devices_count }}</td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $badge }}">
                                        {{ ucfirst($cStatus) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-500">
                                    {{ $customer->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                                </td>
                                <td class="px-5 py-3.5 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('admin.customers.show', $customer->id) }}"
                                       class="inline-flex rounded-lg border border-[#092D55]/25 px-2.5 py-1 text-xs font-medium text-[#092D55] hover:bg-[#092D55]/5">
                                        View
                                    </a>
                                    @if ($cStatus !== 'active')
                                        <button type="button" wire:click="confirmStatusChange({{ $customer->id }}, 'active')"
                                                class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700 cursor-pointer">
                                            Activate
                                        </button>
                                    @else
                                        <button type="button" wire:click="confirmStatusChange({{ $customer->id }}, 'suspended')"
                                                class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-700 cursor-pointer">
                                            Suspend
                                        </button>
                                        <button type="button" wire:click="confirmStatusChange({{ $customer->id }}, 'inactive')"
                                                class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">
                                            Deactivate
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($customers->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">
                    {{ $customers->links() }}
                </div>
            @endif
        @endif
    </div>

    {{-- Create Customer Modal --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden max-h-[90vh] flex flex-col">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white shrink-0">
                    <h3 class="text-base font-semibold">Add Customer Account</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>

                <form wire:submit="createCustomer" class="p-6 space-y-4 overflow-y-auto bg-[#F8FAFC]">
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
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Phone (E.164) *</label>
                                <input type="text" wire:model="phone" placeholder="+919876543210" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @error('phone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Email (Optional)</label>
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

                    {{-- 3. Account Information --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 space-y-3">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">3. Account Information</h4>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Account Status</label>
                            <select wire:model="status" class="w-full sm:w-64 rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @foreach ($statuses as $statusOpt)
                                    <option value="{{ $statusOpt->value }}">{{ ucfirst($statusOpt->value) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- 4. Additional Information --}}
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 space-y-3">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#092D55] border-b border-slate-100 pb-2">4. Additional Information</h4>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Admin Notes</label>
                            <textarea wire:model="notes" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none"></textarea>
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end gap-3">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-5 py-2 text-sm font-bold text-white hover:bg-[#e56d00] cursor-pointer">Create Customer</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Status Confirmation Modal --}}
    @if ($showStatusConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Confirm Customer Status Change</h3>
                <p class="text-sm text-slate-600">
                    Change <span class="font-semibold text-slate-900">{{ $statusTargetName }}</span> to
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
