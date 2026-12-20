<div class="space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold text-[#0A2540]">Notifications</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                @if ($unreadCount > 0)
                    You have <strong class="text-[#FF6B00]">{{ $unreadCount }}</strong> unread {{ Str::plural('notification', $unreadCount) }}.
                @else
                    All caught up. Real booking and KYC updates appear here.
                @endif
            </p>
        </div>
        @if ($unreadCount > 0)
            <button type="button" wire:click="markAllAsRead" class="rounded-xl bg-[#0A2540] hover:bg-[#173B5A] px-4 py-2 text-xs font-bold text-white cursor-pointer">
                Mark All as Read
            </button>
        @endif
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 divide-y divide-slate-100 shadow-xs overflow-hidden">
        @forelse ($notifications as $note)
            <div class="p-4 sm:p-5 flex items-start justify-between gap-3 {{ $note->read_at === null ? 'bg-[#FFF8F1]' : '' }}">
                <div class="min-w-0 space-y-1">
                    <div class="flex items-center gap-2">
                        @if ($note->read_at === null)
                            <span class="w-2 h-2 rounded-full bg-[#FF6B00] shrink-0"></span>
                        @endif
                        <p class="text-sm font-bold text-[#0A2540]">{{ $note->data['title'] ?? 'Notification' }}</p>
                    </div>
                    @if (! empty($note->data['message']))
                        <p class="text-xs text-slate-600">{{ $note->data['message'] }}</p>
                    @endif
                    <p class="text-[11px] text-slate-400">
                        {{ $note->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                        <span class="ml-1">&middot; {{ $note->created_at?->diffForHumans() }}</span>
                    </p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    @if (! empty($note->data['action_url']) || ! empty($note->data['meta']['deep_link']))
                        <button type="button" wire:click="openNotification('{{ $note->id }}')" class="rounded-lg bg-[#0A2540] hover:bg-[#173B5A] px-3 py-1.5 text-[11px] font-bold text-white cursor-pointer">
                            Open
                        </button>
                    @endif
                    @if ($note->read_at === null)
                        <button type="button" wire:click="markAsRead('{{ $note->id }}')" class="text-xs font-bold text-[#FF6B00] hover:underline cursor-pointer">
                            Mark Read
                        </button>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-xs sm:text-sm text-slate-500">
                No notifications yet.
            </div>
        @endforelse
    </div>

    @if ($notifications->hasPages())
        <div>{{ $notifications->links() }}</div>
    @endif
</div>
