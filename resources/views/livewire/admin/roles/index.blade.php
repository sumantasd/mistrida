<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <span class="inline-flex items-center rounded-full bg-[#092D55]/10 px-2.5 py-0.5 text-xs font-semibold text-[#092D55]">
                RBAC Matrix
            </span>
            <h2 class="mt-2 text-xl sm:text-2xl font-bold tracking-tight text-[#092D55]">
                Roles &amp; Permissions
            </h2>
            <p class="mt-1 text-sm text-slate-600">
                Manage permission profiles and inspect system roles. Super Admin, Customer, and Mistri roles are locked.
            </p>
        </div>

        <button type="button"
                wire:click="openCreate"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF7900] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#e56d00] transition-colors cursor-pointer shrink-0">
            <span>+ Create Custom Role</span>
        </button>
    </div>

    {{-- Feedback --}}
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

    {{-- Search & Filter --}}
    <div class="rounded-2xl bg-[#F4F7FB] border border-slate-200 p-4 sm:p-5">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
                <label for="role-search" class="sr-only">Search roles</label>
                <input id="role-search"
                       type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search roles by name..."
                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#092D55] focus:outline-none">
            </div>
            <div>
                <label for="role-type-filter" class="sr-only">Filter role type</label>
                <select id="role-type-filter"
                        wire:model.live="typeFilter"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#092D55] focus:outline-none">
                    <option value="">All Role Types</option>
                    <option value="system">System Roles</option>
                    <option value="custom">Custom Roles</option>
                </select>
            </div>
        </div>
    </div>

    {{-- Roles Table --}}
    <div class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        @if ($roles->count() === 0)
            <div class="p-10 text-center">
                <p class="text-base font-semibold text-[#092D55]">No matching roles found</p>
                <p class="mt-1 text-sm text-slate-500">Adjust your search or create a new custom role.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F4F7FB] border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Role</th>
                            <th class="px-5 py-3 font-semibold">Guard</th>
                            <th class="px-5 py-3 font-semibold">Type</th>
                            <th class="px-5 py-3 font-semibold">Permissions</th>
                            <th class="px-5 py-3 font-semibold">Users</th>
                            <th class="px-5 py-3 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($roles as $role)
                            @php
                                $isSystem = in_array($role->name, $systemRoles, true);
                                $isLocked = in_array($role->name, $lockedRoles, true);
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3.5">
                                    <span class="font-semibold text-[#092D55]">{{ $role->name }}</span>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-600">{{ $role->guard_name }}</td>
                                <td class="px-5 py-3.5">
                                    @if ($isLocked)
                                        <span class="inline-flex rounded-full bg-[#092D55] px-2.5 py-0.5 text-[11px] font-medium text-white">
                                            Protected (Read-Only)
                                        </span>
                                    @elseif ($isSystem)
                                        <span class="inline-flex rounded-full bg-[#FF7900]/15 px-2.5 py-0.5 text-[11px] font-medium text-[#b85600] border border-[#FF7900]/30">
                                            System Role
                                        </span>
                                    @else
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700 border border-emerald-200">
                                            Custom Role
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-slate-700">{{ $role->permissions_count }}</td>
                                <td class="px-5 py-3.5 text-slate-700">{{ $role->users_count }}</td>
                                <td class="px-5 py-3.5 text-right space-x-2 whitespace-nowrap">
                                    <button type="button"
                                            wire:click="openDetail({{ $role->id }})"
                                            class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer">
                                        Details
                                    </button>
                                    @if (! $isLocked)
                                        <button type="button"
                                                wire:click="openEdit({{ $role->id }})"
                                                class="rounded-lg border border-[#092D55]/25 px-2.5 py-1 text-xs font-medium text-[#092D55] hover:bg-[#092D55]/5 cursor-pointer">
                                            Edit Permissions
                                        </button>
                                    @endif
                                    @if (! $isSystem)
                                        <button type="button"
                                                wire:click="confirmDelete({{ $role->id }})"
                                                class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-700 cursor-pointer">
                                            Delete
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Grouped Permissions Reference Matrix --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
        <div>
            <h3 class="text-base font-semibold text-[#092D55]">Permission Modules</h3>
            <p class="text-xs text-slate-500">All seeded web-guard permissions grouped by functional module.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($groupedPermissions as $groupName => $perms)
                <div class="rounded-xl bg-[#F4F7FB] border border-slate-200 p-4">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-[#092D55] mb-2.5">{{ $groupName }}</h4>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($perms as $perm)
                            <span class="rounded-md bg-white border border-slate-200 px-2 py-1 font-mono text-[11px] text-slate-700">
                                {{ $perm }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Create / Edit Role Modal --}}
    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden max-h-[90vh] flex flex-col">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white shrink-0">
                    <h3 class="text-base font-semibold">
                        {{ $editingRoleId ? "Edit Role: {$name}" : 'Create Custom Role' }}
                    </h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">
                        Close
                    </button>
                </div>

                <form wire:submit="saveRole" class="p-6 space-y-5 overflow-y-auto">
                    <div>
                        <label for="role-name-input" class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1">
                            Role Name
                        </label>
                        <input id="role-name-input"
                               type="text"
                               wire:model="name"
                               @disabled($isSystemRole)
                               placeholder="e.g. support_lead"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm disabled:bg-slate-100 disabled:text-slate-500 focus:border-[#092D55] focus:outline-none">
                        @if ($isSystemRole)
                            <p class="mt-1 text-xs text-slate-500">System role names cannot be changed.</p>
                        @endif
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-3">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Permission Matrix</p>
                        @error('selectedPermissions') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach ($groupedPermissions as $groupName => $perms)
                                <div class="rounded-xl border border-slate-200 bg-[#F4F7FB] p-3.5 space-y-2">
                                    <p class="text-xs font-semibold text-[#092D55]">{{ $groupName }}</p>
                                    @foreach ($perms as $perm)
                                        @php
                                            $isCritical = in_array($perm, $criticalPermissions, true);
                                            $disabledForActor = $isCritical && ! $isSuperAdmin;
                                        @endphp
                                        <label class="flex items-center gap-2 text-xs text-slate-700 {{ $disabledForActor ? 'opacity-60' : 'cursor-pointer' }}">
                                            <input type="checkbox"
                                                   value="{{ $perm }}"
                                                   wire:model="selectedPermissions"
                                                   @disabled($disabledForActor)
                                                   class="rounded border-slate-300 text-[#FF7900] focus:ring-[#FF7900]">
                                            <span class="font-mono">{{ $perm }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-3 flex items-center justify-end gap-3 border-t border-slate-100">
                        <button type="button" wire:click="closeModals"
                                class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled"
                                class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] disabled:opacity-60 cursor-pointer">
                            <span wire:loading.remove wire:target="saveRole">{{ $editingRoleId ? 'Save Permissions' : 'Create Role' }}</span>
                            <span wire:loading wire:target="saveRole">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Role Detail Modal --}}
    @if ($showDetailModal && $detailRole)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Role Details: {{ $detailRole['name'] }}</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">
                        Close
                    </button>
                </div>

                <div class="p-6 space-y-4 text-sm">
                    <div class="grid grid-cols-3 gap-3 text-center">
                        <div class="rounded-xl bg-[#F4F7FB] p-3 border border-slate-200">
                            <p class="text-xs text-slate-500">Guard</p>
                            <p class="font-mono font-semibold text-[#092D55]">{{ $detailRole['guard_name'] }}</p>
                        </div>
                        <div class="rounded-xl bg-[#F4F7FB] p-3 border border-slate-200">
                            <p class="text-xs text-slate-500">Permissions</p>
                            <p class="font-semibold text-[#092D55]">{{ $detailRole['permissions_count'] }}</p>
                        </div>
                        <div class="rounded-xl bg-[#F4F7FB] p-3 border border-slate-200">
                            <p class="text-xs text-slate-500">Users</p>
                            <p class="font-semibold text-[#092D55]">{{ $detailRole['users_count'] }}</p>
                        </div>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-600 mb-2">Assigned Permissions</p>
                        @if (count($detailRole['permissions']) === 0)
                            <p class="text-xs text-slate-500">No permissions assigned.</p>
                        @else
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($detailRole['permissions'] as $perm)
                                    <span class="rounded-md bg-[#F4F7FB] border border-slate-200 px-2 py-1 font-mono text-[11px] text-slate-700">
                                        {{ $perm }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    @if ($showDeleteConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Delete Custom Role</h3>
                <p class="text-sm text-slate-600">
                    Are you sure you want to delete custom role <span class="font-semibold text-slate-900">{{ $deleteRoleName }}</span>?
                </p>
                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals"
                            class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" wire:click="executeDelete" wire:loading.attr="disabled"
                            class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer">
                        Delete Role
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
