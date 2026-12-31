<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>@yield('code') — @yield('title') | Mistri Da</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F4F7FB] text-[#0A2540] min-h-screen flex flex-col justify-between antialiased">
    <header class="bg-white border-b border-slate-200/80">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
            <a href="{{ url('/') }}" class="inline-flex items-center gap-2.5">
                <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-9 w-auto object-contain" onerror="this.style.display='none'">
                <span class="font-bold text-lg tracking-tight text-[#082B46]">Mistri Da</span>
            </a>
            <a href="{{ url('/') }}" class="text-xs sm:text-sm font-semibold text-[#082B46] hover:text-[#FF6B00] transition">
                Back to Home
            </a>
        </div>
    </header>

    <main class="flex-1 flex items-center justify-center p-4 sm:p-8">
        <div class="w-full max-w-lg bg-white rounded-2xl border border-slate-200/90 shadow-sm p-6 sm:p-10 text-center space-y-5">
            <div class="inline-flex items-center justify-center px-3.5 py-1 rounded-full bg-[#FFF1E6] text-[#FF6B00] text-xs font-extrabold tracking-wider uppercase">
                Error @yield('code')
            </div>

            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#082B46] tracking-tight">
                @yield('title')
            </h1>

            <p class="text-sm sm:text-base text-slate-600 leading-relaxed">
                @yield('message')
            </p>

            <div class="pt-2 flex flex-col sm:flex-row items-center justify-center gap-3">
                @yield('actions')
            </div>
        </div>
    </main>

    <footer class="py-5 text-center text-xs text-slate-500">
        &copy; {{ date('Y') }} Mistri Da. All rights reserved.
    </footer>
</body>
</html>
