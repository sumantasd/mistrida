<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-[#092D55]">Maintenance & Backup</h1>
            <p class="text-sm text-slate-500 mt-0.5">Verified database & public file backups, integrity checks, maintenance mode, and system health.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="createDatabaseBackup" class="px-3.5 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold hover:bg-[#072344]">
                + Create DB Backup
            </button>
            <button type="button" wire:click="createFileBackup" class="px-3.5 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold hover:bg-[#e56d00]">
                + Create File Backup
            </button>
        </div>
    </div>

    @if ($flashMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errorMessage }}</div>
    @endif

    <!-- 9 Submenu Tabs -->
    <div class="flex flex-wrap gap-1.5 border-b border-slate-200 pb-2">
        @foreach ([
            'dashboard' => 'Maintenance Dashboard',
            'database' => 'Database Backups',
            'files' => 'File Backups',
            'schedule' => 'Backup Schedule',
            'history' => 'Backup History & Logs',
            'health' => 'System Health',
            'maintenance' => 'Maintenance Mode',
            'storage' => 'Storage Management',
            'integrity' => 'Security & Integrity',
        ] as $tKey => $tLabel)
            <button type="button" wire:click="setTab('{{ $tKey }}')"
                class="px-3 py-1.5 text-xs font-semibold rounded-lg {{ $activeTab === $tKey ? 'bg-[#092D55] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                {{ $tLabel }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'dashboard')
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Database & Cache</p>
                <p class="text-lg font-bold {{ $health['database_connected'] ? 'text-emerald-600' : 'text-red-600' }} mt-1">
                    {{ $health['database_connected'] ? 'Connected' : 'Error' }} · {{ $health['cache_operational'] ? 'Cache OK' : 'Cache Error' }}
                </p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Latest Verified Backup</p>
                <p class="text-sm font-bold text-[#092D55] mt-1">{{ $health['latest_backup']['backup_number'] ?? 'None yet' }}</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Public Maintenance Mode</p>
                <p class="text-lg font-bold {{ $maintenanceMode ? 'text-[#FF7900]' : 'text-emerald-600' }} mt-1">{{ $maintenanceMode ? 'Enabled' : 'Live' }}</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Backup Storage Used</p>
                <p class="text-lg font-bold text-[#092D55] mt-1">{{ number_format($storage['backup_bytes'] / 1024, 1) }} KB</p>
            </div>
        </div>
    @endif

    @if (in_array($activeTab, ['database', 'files', 'history', 'integrity'], true))
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search backup # or filename..." class="rounded-lg border-slate-200 text-xs" />
            <select wire:model.live="statusFilter" class="rounded-lg border-slate-200 text-xs">
                <option value="">All Statuses</option>
                <option value="successful">Successful</option>
                <option value="failed">Failed</option>
                <option value="verification_failed">Verification Failed</option>
                <option value="pending">Pending</option>
            </select>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200">
                    <tr><th class="px-4 py-3">Backup #</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Size</th><th class="px-4 py-3">SHA-256</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Actions</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($backups as $b)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $b->backup_number }} <div class="text-[11px] font-normal text-slate-400">{{ $b->file_name }}</div></td>
                            <td class="px-4 py-3">{{ ucfirst($b->type) }} ({{ $b->trigger_source }})</td>
                            <td class="px-4 py-3">{{ number_format($b->file_size / 1024, 1) }} KB</td>
                            <td class="px-4 py-3 font-mono text-[11px]">{{ $b->checksum_sha256 ? substr($b->checksum_sha256, 0, 12).'...' : '—' }}</td>
                            <td class="px-4 py-3">{{ ucfirst(str_replace('_', ' ', $b->status)) }} {{ $b->is_verified ? '✓' : '' }}</td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button type="button" wire:click="verifyBackup({{ $b->id }})" class="text-[#092D55] font-semibold">Verify</button>
                                <a href="{{ route('admin.maintenance.backups.download', $b->id) }}" class="text-[#FF7900] font-semibold">Download</a>
                                @if ($b->type === 'database')
                                    <button type="button" wire:click="openRestore({{ $b->id }})" class="text-amber-600 font-semibold">Stage Restore</button>
                                @endif
                                <button type="button" wire:click="deleteBackup({{ $b->id }})" class="text-red-600 font-semibold">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No backup records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3 border-t border-slate-100">{{ $backups->links() }}</div>
        </div>

        @if ($restoreTarget)
            <div class="bg-amber-50 border border-amber-300 rounded-xl p-4 space-y-3">
                <h3 class="text-sm font-bold text-amber-900">Safe Restore Staging: {{ $restoreTarget->backup_number }}</h3>
                <p class="text-xs text-amber-800">Type <strong>RESTORE DATABASE {{ $restoreTarget->backup_number }}</strong> to verify checksum and create a pre-restore backup.</p>
                <input type="text" wire:model="restoreConfirmationPhrase" placeholder="RESTORE DATABASE {{ $restoreTarget->backup_number }}" class="w-full max-w-md rounded-lg border-amber-300 text-xs" />
                <div class="flex gap-2">
                    <button type="button" wire:click="stageRestore" class="px-4 py-2 rounded-lg bg-amber-700 text-white text-xs font-semibold">Verify & Stage Pre-Restore</button>
                    <button type="button" wire:click="$set('restoreBackupId', null)" class="px-4 py-2 rounded-lg bg-white border border-slate-200 text-xs">Cancel</button>
                </div>
            </div>
        @endif
    @endif

    @if ($activeTab === 'schedule')
        <div class="max-w-xl bg-white rounded-xl border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-bold text-[#092D55]">Automated Backup Schedule</h3>
            <label class="flex items-center gap-2 text-xs"><input type="checkbox" wire:model="scheduleEnabled" /> Enable Scheduled Daily DB & Weekly File Backups</label>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold mb-1">Daily DB Time (IST)</label>
                    <input type="text" wire:model="dailyDbTime" class="w-full rounded-lg border-slate-200 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Retention Days</label>
                    <input type="number" min="1" max="365" wire:model="retentionDays" class="w-full rounded-lg border-slate-200 text-xs" />
                </div>
            </div>
            <button type="button" wire:click="saveSchedule" class="px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold">Save Schedule</button>
        </div>
    @endif

    @if ($activeTab === 'health')
        <div class="bg-white rounded-xl border border-slate-200 p-6 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div><span class="text-slate-500">PHP / Laravel:</span> <strong>{{ $health['php_version'] }} / {{ $health['laravel_version'] }}</strong></div>
            <div><span class="text-slate-500">Queue Driver:</span> <strong>{{ $health['queue_driver'] }}</strong> (Pending: {{ $health['pending_jobs'] ?? 'Unavailable' }}, Failed: {{ $health['failed_jobs'] ?? 'Unavailable' }})</div>
            <div><span class="text-slate-500">Disks Writable:</span> <strong>Public={{ $health['public_disk_writable'] ? 'Yes' : 'No' }}, Local={{ $health['local_disk_writable'] ? 'Yes' : 'No' }}</strong></div>
            <div><span class="text-slate-500">Free Disk Space:</span> <strong>{{ $health['free_disk_bytes'] !== null ? number_format($health['free_disk_bytes'] / (1024 * 1024 * 1024), 2).' GB' : 'Unavailable' }}</strong></div>
            <div class="md:col-span-2 text-slate-500">{{ $health['scheduler_note'] }}</div>
        </div>
    @endif

    @if ($activeTab === 'maintenance')
        <div class="max-w-xl bg-white rounded-xl border border-slate-200 p-6 space-y-4">
            <h3 class="text-sm font-bold text-[#092D55]">Public Maintenance Mode</h3>
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-700"><input type="checkbox" wire:model="maintenanceMode" /> Enable Public Maintenance Mode (Admin panel remains accessible)</label>
            <textarea wire:model="maintenanceMessage" rows="2" placeholder="Maintenance message..." class="w-full rounded-lg border-slate-200 text-xs"></textarea>
            <input type="text" wire:model="expectedReturnAt" placeholder="Expected return (optional)" class="w-full rounded-lg border-slate-200 text-xs" />
            <label class="flex items-center gap-2 text-xs text-amber-700"><input type="checkbox" wire:model="confirmMaintenanceToggle" /> I confirm changing the public website maintenance state</label>
            <button type="button" wire:click="saveMaintenance" class="px-4 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold">Apply Maintenance Setting</button>
        </div>
    @endif

    @if ($activeTab === 'storage')
        <div class="max-w-xl bg-white rounded-xl border border-slate-200 p-6 space-y-3 text-xs">
            <h3 class="text-sm font-bold text-[#092D55]">Storage Usage Overview</h3>
            <div class="flex justify-between"><span>Public Storage:</span><strong>{{ number_format($storage['public_bytes'] / 1024, 1) }} KB</strong></div>
            <div class="flex justify-between"><span>Private Storage:</span><strong>{{ number_format($storage['private_bytes'] / 1024, 1) }} KB</strong></div>
            <div class="flex justify-between"><span>CMS Media:</span><strong>{{ number_format($storage['cms_media_bytes'] / 1024, 1) }} KB</strong></div>
            <div class="flex justify-between"><span>Backups:</span><strong>{{ number_format($storage['backup_bytes'] / 1024, 1) }} KB</strong></div>
            <div class="flex justify-between"><span>Temporary Files (tmp):</span><strong>{{ number_format($storage['temp_bytes'] / 1024, 1) }} KB</strong></div>
            <button type="button" wire:click="cleanupTemp" class="px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold">Clean Allowlisted Temp Files</button>
        </div>
    @endif
</div>
