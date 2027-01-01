<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#092D55">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>@yield('title', 'Admin Dashboard') — {{ config('app.name', 'Mistri Da') }}</title>
    @include('partials.favicons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-[#F4F7FB] text-slate-900 antialiased overflow-x-clip">
    <div id="admin-shell" class="min-h-screen flex">
        {{-- Mobile Sidebar Backdrop --}}
        <div id="admin-sidebar-backdrop"
             class="fixed inset-0 z-40 bg-slate-900/55 backdrop-blur-xs hidden lg:hidden"
             onclick="window.toggleAdminSidebar(false)">
        </div>

        {{-- Left Navy Sidebar --}}
        @include('admin.partials.sidebar')

        {{-- Main Workspace Column --}}
        <div class="flex-1 flex flex-col min-w-0 lg:pl-64 pt-16 lg:pt-0">
            @include('admin.partials.topbar')

            <main class="flex-1 px-3.5 py-4 sm:px-6 sm:py-5 lg:px-7 w-full max-w-[1600px] mx-auto pb-24 lg:pb-6">
                @yield('content')
            </main>
        </div>
    </div>

    {{-- Mobile Fixed Bottom Navigation (5 Items, < lg only) --}}
    @include('admin.partials.mobile-bottom-nav')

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
                document.body.classList.add('overflow-hidden', 'lg:overflow-auto');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
                document.body.classList.remove('overflow-hidden', 'lg:overflow-auto');
            }
        };

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                window.toggleAdminSidebar(false);
            }
        });
    </script>
</body>
</html>
