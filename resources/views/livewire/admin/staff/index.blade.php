<div class="space-y-6">
    {{-- Header Card --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <span class="inline-flex items-center rounded-full bg-[#092D55]/10 px-2.5 py-0.5 text-xs font-semibold text-[#092D55]">
                Access Control
            </span>
            <h2 class="mt-2 text-xl sm:text-2xl font-bold tracking-tight text-[#092D55]">
                Staff &amp; Admin Accounts
            </h2>
            <p class="mt-1 text-sm text-slate-600">
                Manage internal administrators and staff members using the unified web session guard.
            </p>
        </div>

        <button type="button"
                wire:click="openCreate"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF7900] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e56d00] transition-colors cursor-pointer shrink-0">
            <span>+ Add Staff Member</span>
        </button>
    </div>

    {{-- Feedback Banners --}}
    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between gap-3">
            <span>{{ $flashSuccess }}</span>
            <button type="button" wire:click="$set('flashSuccess', null)" class="text-xs font-semibold text-emerald-700 hover:underline cursor-pointer">
                Dismiss
            </button>
        </div>
    @endif

    @if ($flashError)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 flex items-center justify-between gap-3">
            <span>{{ $flashError }}</span>
            <button type="button" wire:click="$set('flashError', null)" class="text-xs font-semibold text-rose-700 hover:underline cursor-pointer">
                Dismiss
            </button>
        </div>
    @endif

    {{-- Search & Filters --}}
    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 sm:p-5">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div class="sm:col-span-2">
                <label for="staff-search" class="sr-only">Search by name or email</label>
                <input id="staff-search"
                       type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search by name or email..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#092D55] focus:outline-none">
            </div>

            <div>
                <label for="staff-role-filter" class="sr-only">Filter by role</label>
                <select id="staff-role-filter"
                        wire:model.live="roleFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#092D55] focus:outline-none">
                    <option value="">All Roles</option>
                    @foreach ($assignableRoles as $roleOption)
                        <option value="{{ $roleOption }}">{{ str_replace('_', ' ', ucfirst($roleOption)) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="staff-status-filter" class="sr-only">Filter by status</label>
                <select id="staff-status-filter"
                        wire:model.live="statusFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#092D55] focus:outline-none">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption->value }}">{{ ucfirst($statusOption->value) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- Staff Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div wire:loading.flex wire:target="search,roleFilter,statusFilter,gotoPage,nextPage,previousPage"
             class="px-5 py-2.5 bg-[#092D55]/5 border-b border-slate-200 text-xs font-medium text-[#092D55] items-center gap-2">
            <span>Loading staff records...</span>
        </div>

        @if ($staffMembers->count() === 0)
            <div class="p-10 text-center">
                <p class="text-base font-semibold text-[#092D55]">No staff accounts found</p>
                <p class="mt-1 text-sm text-slate-500">Try adjusting your search/filters or add a new staff member.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Staff Member</th>
                            <th class="px-5 py-3 font-semibold">Role</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold">Last Login</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($staffMembers as $member)
                            @php
                                $memberRole = $member->getRoleNames()->first() ?? 'staff';
                                $memberStatus = $member->status?->value ?? 'inactive';
                                $roleBadge = match ($memberRole) {
                                    'super_admin' => 'bg-[#092D55] text-white',
                                    'admin' => 'bg-[#FF7900]/15 text-[#b85600] border border-[#FF7900]/30',
                                    default => 'bg-slate-100 text-slate-700 border border-slate-200',
                                };
                                $statusBadge = match ($memberStatus) {
                                    'active' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                                    'suspended' => 'bg-rose-50 text-rose-700 border border-rose-200',
                                    default => 'bg-slate-100 text-slate-600 border border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $member->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $member->email }}</p>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $roleBadge }}">
                                        {{ str_replace('_', ' ', ucfirst($memberRole)) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusBadge }}">
                                        {{ ucfirst($memberStatus) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-500">
                                    {{ $member->last_login_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'Never' }}
                                </td>
                                <td class="px-5 py-3.5 text-right space-x-2 whitespace-nowrap">
                                    <button type="button"
                                            wire:click="openDetail({{ $member->id }})"
                                            class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">
                                        Details
                                    </button>
                                    <button type="button"
                                            wire:click="openEdit({{ $member->id }})"
                                            class="rounded-lg border border-[#092D55]/25 px-2.5 py-1 text-xs font-medium text-[#092D55] hover:bg-[#092D55]/5 cursor-pointer">
                                        Edit
                                    </button>
                                    @if (auth()->id() !== $member->id)
                                        @if ($memberStatus !== 'active')
                                            <button type="button"
                                                    wire:click="confirmStatusChange({{ $member->id }}, 'active')"
                                                    class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700 cursor-pointer">
                                                Activate
                                            </button>
                                        @else
                                            <button type="button"
                                                    wire:click="confirmStatusChange({{ $member->id }}, 'suspended')"
                                                    class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-700 cursor-pointer">
                                                Suspend
                                            </button>
                                            <button type="button"
                                                    wire:click="confirmStatusChange({{ $member->id }}, 'inactive')"
                                                    class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">
                                                Deactivate
                                            </button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($staffMembers->hasPages())
                <div class="border-t border-slate-200 px-5 py-3 bg-[#F4F7FB]">
                    {{ $staffMembers->links() }}
                </div>
            @endif
        @endif
    </div>

    {{-- Create / Edit Staff Modal --}}
    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">
                        {{ $editingStaffId ? 'Edit Staff Account' : 'Create Staff Account' }}
                    </h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">
                        Close
                    </button>
                </div>

                <form wire:submit="saveStaff" class="p-6 space-y-4">
                    <div>
                        <label for="form-name" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Full Name</label>
                        <input id="form-name" type="text" wire:model="name"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="form-email" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Email Address</label>
                        <input id="form-email" type="email" wire:model="email"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                        @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="form-role" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Role</label>
                            <select id="form-role" wire:model="role"
                                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @foreach ($assignableRoles as $roleOption)
                                    <option value="{{ $roleOption }}">{{ str_replace('_', ' ', ucfirst($roleOption)) }}</option>
                                @endforeach
                            </select>
                            @error('role') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="form-status" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Status</label>
                            <select id="form-status" wire:model="status"
                                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                                @foreach ($statuses as $statusOption)
                                    <option value="{{ $statusOption->value }}">{{ ucfirst($statusOption->value) }}</option>
                                @endforeach
                            </select>
                            @error('status') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="form-password" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">
                                {{ $editingStaffId ? 'New Password (Optional)' : 'Password' }}
                            </label>
                            <input id="form-password" type="password" wire:model="password"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                            @error('password') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="form-password-confirm" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">Confirm Password</label>
                            <input id="form-password-confirm" type="password" wire:model="password_confirmation"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                        </div>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-3 border-t border-slate-100">
                        <button type="button" wire:click="closeModals"
                                class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled"
                                class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] disabled:opacity-60 cursor-pointer">
                            <span wire:loading.remove wire:target="saveStaff">{{ $editingStaffId ? 'Save Changes' : 'Create Staff' }}</span>
                            <span wire:loading wire:target="saveStaff">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Staff Detail Modal --}}
    @if ($showDetailModal && $detailStaff)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Staff Account Details</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">
                        Close
                    </button>
                </div>

                <dl class="p-6 space-y-3 text-sm">
                    <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                        <dt class="text-slate-500">Name</dt>
                        <dd class="font-semibold text-slate-900">{{ $detailStaff['name'] }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                        <dt class="text-slate-500">Email</dt>
                        <dd class="font-medium text-slate-800">{{ $detailStaff['email'] }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                        <dt class="text-slate-500">Role</dt>
                        <dd class="font-medium text-[#092D55]">{{ str_replace('_', ' ', ucfirst($detailStaff['role'])) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                        <dt class="text-slate-500">Status</dt>
                        <dd class="font-medium text-slate-900">{{ ucfirst($detailStaff['status']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                        <dt class="text-slate-500">Last Login</dt>
                        <dd class="text-slate-700">{{ $detailStaff['last_login_at'] }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Created At</dt>
                        <dd class="text-slate-700">{{ $detailStaff['created_at'] }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    @endif

    {{-- Status Confirmation Modal --}}
    @if ($showStatusConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Confirm Status Change</h3>
                <p class="text-sm text-slate-600">
                    Are you sure you want to change <span class="font-semibold text-slate-900">{{ $statusTargetName }}</span>
                    to <span class="font-semibold text-slate-900">{{ ucfirst($statusTargetValue) }}</span>?
                </p>
                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" wire:click="executeStatusChange" wire:loading.attr="disabled"
                            class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">
                        Confirm
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
