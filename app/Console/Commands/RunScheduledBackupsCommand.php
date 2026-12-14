<?php

namespace App\Console\Commands;

use App\Services\Admin\MaintenanceBackupService;
use Illuminate\Console\Command;

class RunScheduledBackupsCommand extends Command
{
    protected $signature = 'backups:run-scheduled';

    protected $description = 'Run scheduled daily database backups, weekly file backups, and retention cleanup.';

    public function handle(MaintenanceBackupService $service): int
    {
        $res = $service->runScheduledTasks();
        $this->info("Scheduled backup run: DB={$res['db_created']}, Files={$res['files_created']}, Purged={$res['purged']}.");

        return self::SUCCESS;
    }
}
