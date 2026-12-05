<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin — {{ config('app.name', 'Mistri Da') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased p-6">
    <div class="max-w-3xl mx-auto bg-white rounded-xl border border-slate-200 p-6 flex items-center justify-between">
        <div>
            <h1 class="text-lg font-semibold">Mistri Da Admin</h1>
            <p class="text-sm text-slate-500">Signed in as {{ auth()->user()->name }}</p>
        </div>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 cursor-pointer">
                Logout
            </button>
        </form>
    </div>
</body>
</html>
