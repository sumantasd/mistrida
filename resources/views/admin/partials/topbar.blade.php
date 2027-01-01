@php
    $user = auth()->user();
    $roleLabel = $user
        ? ($user->getRoleNames()->map(fn ($r) => str_replace('_', ' ', ucwords($r, '_')))->implode(', ') ?: 'Admin')
        : 'Admin';
@endphp

<header class="fixed top-0 inset-x-0 z-30 lg:sticky lg:inset-x-auto h-16 bg-white/95 backdrop-blur border-b border-slate-200 px-3 sm:px-6 flex items-center justify-between gap-2 sm:gap-4 pt-[env(safe-area-inset-top)]">
    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
        <button type="button"
                onclick="window.toggleAdminSidebar(true)"
                class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 hover:text-[#092D55] lg:hidden cursor-pointer shrink-0"
                aria-label="Open navigation">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
        </button>

        <a href="{{ route('admin.dashboard') }}" class="flex items-center min-w-0 shrink-0">
            <img src="{{ asset('images/mistri-da-logo.png') }}"
                 alt="Mistri Da — Home &amp; Local Services Marketplace"
                 class="h-8 sm:h-10 w-auto object-contain">
        </a>
    </div>

    <div class="flex items-center gap-2 sm:gap-4 shrink-0">
        <livewire:admin.topbar-widgets />

        {{-- Profile & Logout --}}
        @if ($user)
            <div class="flex items-center gap-2 pl-2 border-l border-slate-200">
                <div class="h-8 w-8 rounded-full bg-[#092D55] text-white flex items-center justify-center text-xs font-semibold uppercase shrink-0">
                    {{ \Illuminate\Support\Str::substr($user->name ?? 'A', 0, 2) }}
                </div>
                <div class="hidden sm:block leading-tight">
                    <p class="text-xs font-semibold text-slate-900">{{ $user->name }}</p>
                    <p class="text-[11px] text-slate-500">{{ $roleLabel }}</p>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit"
                    class="rounded-lg bg-[#092D55] px-2.5 sm:px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#072240] transition-colors cursor-pointer">
                Logout
            </button>
        </form>
    </div>
</header>
