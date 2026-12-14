<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Dashboard') — {{ config('app.name', 'Mistri Da') }}</title>
    @include('partials.favicons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-[#F4F7FB] text-slate-900 antialiased">
    <div id="admin-shell" class="min-h-screen flex">
        {{-- Mobile Sidebar Backdrop --}}
        <div id="admin-sidebar-backdrop"
             class="fixed inset-0 z-30 bg-slate-900/50 backdrop-blur-xs hidden lg:hidden"
             onclick="window.toggleAdminSidebar(false)">
        </div>

        {{-- Left Navy Sidebar --}}
        @include('admin.partials.sidebar')

        {{-- Main Workspace Column --}}
        <div class="flex-1 flex flex-col min-w-0 overflow-x-hidden lg:pl-64">
            @include('admin.partials.topbar')

            <main class="flex-1 px-4 py-5 sm:px-6 lg:px-7 w-full max-w-[1600px] mx-auto">
                @yield('content')
            </main>
        </div>
    </div>

    @livewireScripts
    <script>
        window.toggleAdminSidebar = function (open) {
            const sidebar = document.getElementById('admin-sidebar');
            const backdrop = document.getElementById('admin-sidebar-backdrop');
            if (!sidebar || !backdrop) return;
            const shouldOpen = typeof open === 'boolean' ? open : sidebar.classList.contains('-translate-x-full');
            if (shouldOpen) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }
        };
    </script>
</body>
</html>
