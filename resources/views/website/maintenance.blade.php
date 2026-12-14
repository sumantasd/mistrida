<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ $settings['site_name'] ?? 'Mistri Da' }} — Maintenance</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F4F7FB] min-h-screen flex items-center justify-center p-6">
    <div class="max-w-md bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
        <div class="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-[#092D55] text-white font-bold">MD</div>
        <h1 class="text-xl font-bold text-[#092D55]">Scheduled Maintenance</h1>
        <p class="text-sm text-slate-500">{{ $settings['site_name'] ?? 'Mistri Da' }} is undergoing brief maintenance. Please check back shortly.</p>
    </div>
</body>
</html>
