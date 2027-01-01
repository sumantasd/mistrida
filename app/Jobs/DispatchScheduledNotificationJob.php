<?php

namespace App\Jobs;

use App\Services\Admin\NotificationManagementService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchScheduledNotificationJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $scheduledNotificationId) {}

    public function uniqueId(): string
    {
        return 'scheduled-notification-'.$this->scheduledNotificationId;
    }

    public function handle(NotificationManagementService $service): void
    {
        $service->executeScheduledNotification($this->scheduledNotificationId);
    }
}
