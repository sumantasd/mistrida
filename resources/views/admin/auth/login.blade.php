<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin Login — {{ config('app.name', 'Mistri Da') }}</title>
    @include('partials.favicons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#F4F7FB] text-slate-900 antialiased flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-6 sm:p-8">
        <div class="mb-6 text-center">
            <img src="{{ asset('images/mistri-da-logo.png') }}"
                 alt="Mistri Da — Home &amp; Local Services Marketplace"
                 class="h-14 w-auto mx-auto object-contain mb-3">
            <h1 class="text-xl font-bold tracking-tight text-[#092D55]">Mistri Da Admin</h1>
            <p class="text-sm text-slate-500 mt-1">Sign in with your authorized administrator credentials</p>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.login.attempt') }}" id="admin-login-form" class="space-y-5">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700 mb-1.5">Email Address</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="email"
                    placeholder="admin@mistrida.com"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                >
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700 mb-1.5">Password</label>
                <div class="relative">
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 pr-16 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                    >
                    <button
                        type="button"
                        id="toggle-password"
                        class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-slate-500 hover:text-slate-700 focus:outline-none"
                        aria-label="Toggle password visibility"
                    >
                        Show
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between">
                <label class="inline-flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                    <span>Remember this device</span>
                </label>
            </div>

            <button
                type="submit"
                id="admin-login-submit"
                class="w-full rounded-lg bg-[#092D55] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#072240] focus:outline-none focus:ring-2 focus:ring-[#092D55]/30 disabled:opacity-60 cursor-pointer transition"
            >
                Sign In
            </button>
        </form>

        <p class="mt-6 text-center text-xs text-slate-400">
            Authorized Mistri Da Operations Personnel Only
        </p>
    </div>

    <script>
        (function () {
            const toggle = document.getElementById('toggle-password');
            const password = document.getElementById('password');
            const form = document.getElementById('admin-login-form');
            const submit = document.getElementById('admin-login-submit');

            if (toggle && password) {
                toggle.addEventListener('click', function () {
                    const isHidden = password.type === 'password';
                    password.type = isHidden ? 'text' : 'password';
                    toggle.textContent = isHidden ? 'Hide' : 'Show';
                });
            }

            if (form && submit) {
                form.addEventListener('submit', function () {
                    submit.disabled = true;
                    submit.textContent = 'Signing in...';
                });
            }
        })();
    </script>
</body>
</html>
