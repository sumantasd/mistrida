<?php

namespace App\Console\Commands;

use App\Services\Admin\NotificationManagementService;
use Illuminate\Console\Command;

class ProcessScheduledNotificationsCommand extends Command
{
    protected $signature = 'notifications:process-scheduled';

    protected $description = 'Dispatch due scheduled notifications safely without duplicates';

    public function handle(NotificationManagementService $service): int
    {
        $processed = $service->processDueScheduledNotifications();
        $this->info("Processed {$processed} due scheduled notification(s).");

        return self::SUCCESS;
    }
}
