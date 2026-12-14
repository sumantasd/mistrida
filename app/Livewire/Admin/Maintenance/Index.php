<?php

namespace App\Livewire\Admin\Maintenance;

use App\Models\ActivityLog;
use App\Models\BackupRecord;
use App\Services\Admin\MaintenanceBackupService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'dashboard';

    public string $search = '';
    public string $statusFilter = '';

    // Schedule settings
    public bool $scheduleEnabled = false;
    public string $dailyDbTime = '02:00';
    public int $weeklyFilesDay = 0;
    public int $retentionDays = 30;

    // Maintenance mode
    public bool $maintenanceMode = false;
    public string $maintenanceMessage = '';
    public string $expectedReturnAt = '';
    public bool $confirmMaintenanceToggle = false;

    // Restore modal
    public ?int $restoreBackupId = null;
    public string $restoreConfirmationPhrase = '';

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(MaintenanceBackupService $service): void
    {
        $sch = $service->getScheduleSettings();
        $this->scheduleEnabled = (bool) $sch['enabled'];
        $this->dailyDbTime = (string) $sch['daily_db_time'];
        $this->weeklyFilesDay = (int) $sch['weekly_files_day'];
        $this->retentionDays = (int) $sch['retention_days'];

        $maint = $service->getMaintenanceSettings();
        $this->maintenanceMode = (bool) $maint['maintenance_mode'];
        $this->maintenanceMessage = (string) $maint['message'];
        $this->expectedReturnAt = (string) $maint['expected_return_at'];
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->flashMessage = null;
        $this->errorMessage = null;
        $this->resetPage();
    }

    public function createDatabaseBackup(MaintenanceBackupService $service): void
    {
        $this->authorizePerm('backups.create');
        $this->resetAlerts();
        $rec = $service->createDatabaseBackup(auth()->user(), 'manual');
        if ($rec->status === 'successful') {
            $this->flashMessage = "Database backup {$rec->backup_number} created and verified.";
        } else {
            $this->errorMessage = $rec->error_message ?: 'Database backup failed.';
        }
    }

    public function createFileBackup(MaintenanceBackupService $service): void
    {
        $this->authorizePerm('backups.create');
        $this->resetAlerts();
        $rec = $service->createFileBackup(auth()->user(), 'manual');
        if ($rec->status === 'successful') {
            $this->flashMessage = "File backup {$rec->backup_number} created and verified.";
        } else {
            $this->errorMessage = $rec->error_message ?: 'File backup failed.';
        }
    }

    public function verifyBackup(int $id, MaintenanceBackupService $service): void
    {
        $this->authorizePerm('backups.create');
        $this->resetAlerts();
        $rec = $service->verifyBackup(BackupRecord::query()->findOrFail($id), auth()->user());
        if ($rec->is_verified) {
            $this->flashMessage = "Backup {$rec->backup_number} integrity verified.";
        } else {
            $this->errorMessage = "Backup {$rec->backup_number} failed verification: {$rec->error_message}";
        }
    }

    public function deleteBackup(int $id, MaintenanceBackupService $service): void
    {
        $this->authorizePerm('backups.delete');
        $this->resetAlerts();
        try {
            $service->deleteBackup(BackupRecord::query()->findOrFail($id), auth()->user());
            $this->flashMessage = 'Backup deleted.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function openRestore(int $id): void
    {
        $this->authorizePerm('backups.restore');
        $this->restoreBackupId = $id;
        $this->restoreConfirmationPhrase = '';
    }

    public function stageRestore(MaintenanceBackupService $service): void
    {
        $this->authorizePerm('backups.restore');
        $this->resetAlerts();
        try {
            if (! $this->restoreBackupId) {
                return;
            }
            $rec = BackupRecord::query()->findOrFail($this->restoreBackupId);
            $res = $service->initiateSafeRestore($rec, $this->restoreConfirmationPhrase, auth()->user());
            $this->flashMessage = $res['message'];
            $this->restoreBackupId = null;
            $this->restoreConfirmationPhrase = '';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function saveSchedule(MaintenanceBackupService $service): void
    {
        $this->authorizePerm('maintenance.manage');
        $service->saveScheduleSettings([
            'enabled' => $this->scheduleEnabled,
            'daily_db_time' => $this->dailyDbTime,
            'weekly_files_day' => $this->weeklyFilesDay,
            'retention_days' => $this->retentionDays,
        ], auth()->user());
        $this->flashMessage = 'Backup schedule settings saved.';
    }

    public function saveMaintenance(MaintenanceBackupService $service): void
    {
        $this->authorizePerm('maintenance.manage');
        $this->resetAlerts();
        if (! $this->confirmMaintenanceToggle) {
            $this->errorMessage = 'Please confirm the maintenance mode change checkbox before saving.';

            return;
        }
        $service->saveMaintenanceSettings([
            'maintenance_mode' => $this->maintenanceMode,
            'message' => $this->maintenanceMessage,
            'expected_return_at' => $this->expectedReturnAt,
        ], auth()->user());
        $this->confirmMaintenanceToggle = false;
        $this->flashMessage = $this->maintenanceMode ? 'Public maintenance mode enabled (Admin access preserved).' : 'Public maintenance mode disabled.';
    }

    public function cleanupTemp(MaintenanceBackupService $service): void
    {
        $this->authorizePerm('maintenance.manage');
        $deleted = $service->cleanupTempFiles(auth()->user());
        $this->flashMessage = "Cleaned {$deleted} temporary file(s) from allowlisted temp directory.";
    }

    protected function resetAlerts(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    protected function authorizePerm(string $permission): void
    {
        $user = auth()->user();
        if (! $user || (! $user->hasRole('super_admin') && ! $user->can($permission))) {
            abort(403);
        }
    }

    public function render(MaintenanceBackupService $service): View
    {
        $typeFilter = match ($this->activeTab) {
            'database' => 'database',
            'files' => 'files',
            default => '',
        };

        return view('livewire.admin.maintenance.index', [
            'health' => $service->getSystemHealth(),
            'storage' => $service->getStorageOverview(),
            'backups' => $service->paginateBackups([
                'type' => $typeFilter,
                'status' => $this->statusFilter,
                'search' => $this->search,
            ], 15),
            'backupLogs' => ActivityLog::query()
                ->where('action', 'like', 'backup%')
                ->orWhere('action', 'like', 'maintenance%')
                ->latest('id')
                ->limit(25)
                ->get(),
            'restoreTarget' => $this->restoreBackupId ? BackupRecord::query()->find($this->restoreBackupId) : null,
        ]);
    }
}
