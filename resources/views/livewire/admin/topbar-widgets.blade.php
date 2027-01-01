<div class="flex items-center gap-3 sm:gap-4 shrink-0 relative">
    {{-- Global Search --}}
    <div class="hidden md:flex items-center relative">
        <svg class="h-4 w-4 text-slate-400 absolute left-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
        </svg>
        <input type="text"
               wire:model.live.debounce.250ms="query"
               placeholder="Search bookings, customers, tickets..."
               oninput="window.dispatchEvent(new CustomEvent('admin-global-search', { detail: this.value }))"
               class="w-56 lg:w-72 rounded-full border border-slate-200 bg-[#F4F7FB] pl-9 pr-4 py-1.5 text-xs text-slate-700 placeholder:text-slate-400 focus:border-[#092D55] focus:bg-white focus:outline-none">

        @if (mb_strlen(trim($query)) >= 2)
            <div class="absolute left-0 top-full mt-2 w-80 bg-white rounded-xl border border-slate-200 shadow-xl z-50 max-h-80 overflow-y-auto">
                @forelse ($searchResults as $res)
                    <a href="{{ $res['url'] }}" class="flex items-center justify-between px-3.5 py-2.5 text-xs hover:bg-slate-50 border-b border-slate-100 last:border-0">
                        <div class="min-w-0">
                            <p class="font-semibold text-[#092D55] truncate">{{ $res['label'] }}</p>
                            <p class="text-[11px] text-slate-500 truncate">{{ $res['sub'] }}</p>
                        </div>
                        <span class="ml-2 shrink-0 px-2 py-0.5 rounded bg-slate-100 text-[10px] font-semibold text-slate-600">{{ $res['group'] }}</span>
                    </a>
                @empty
                    <div class="px-4 py-3 text-xs text-slate-400">No matching records found.</div>
                @endforelse
            </div>
        @endif
    </div>

    {{-- Notification Bell Dropdown --}}
    <div class="relative">
        <button type="button"
                wire:click="toggleNotifications"
                class="relative rounded-full p-2 text-slate-600 hover:bg-slate-100 hover:text-[#092D55] cursor-pointer"
                aria-label="Notifications">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
            </svg>
            @if ($unreadCount > 0)
                <span class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center h-4 min-w-[16px] px-1 rounded-full bg-[#FF7900] text-white text-[10px] font-bold">
                    {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                </span>
            @endif
        </button>

        @if ($notifOpen)
            <div class="fixed sm:absolute right-3 sm:right-0 top-16 sm:top-full sm:mt-2 w-[calc(100vw-1.5rem)] sm:w-80 max-w-[340px] bg-white rounded-xl border border-slate-200 shadow-xl z-50">
                <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100">
                    <span class="text-xs font-bold text-[#092D55]">Notifications ({{ $unreadCount }} unread)</span>
                    @if ($unreadCount > 0)
                        <button type="button" wire:click="markAllAsRead" class="text-[11px] font-semibold text-[#FF7900] hover:underline">Mark all read</button>
                    @endif
                </div>
                <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                    @forelse ($notifications as $n)
                        <a href="{{ $n['url'] }}" wire:click="markAsRead('{{ $n['id'] }}')"
                           class="block px-4 py-2.5 text-xs hover:bg-slate-50 {{ $n['is_read'] ? 'opacity-70' : 'bg-orange-50/40' }}">
                            <p class="font-semibold text-[#092D55]">{{ $n['title'] }}</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $n['message'] }}</p>
                        </a>
                    @empty
                        <div class="px-4 py-6 text-center text-xs text-slate-400">No admin notifications yet.</div>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</div>
