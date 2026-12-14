<?php

namespace App\Console\Commands;

use App\Services\Admin\SubscriptionService;
use Illuminate\Console\Command;

class ProcessSubscriptionLifecycleCommand extends Command
{
    protected $signature = 'subscriptions:process-lifecycle';

    protected $description = 'Expire ended customer subscriptions, restore Free plans, and send upcoming expiry reminders.';

    public function handle(SubscriptionService $service): int
    {
        $result = $service->processScheduledLifecycle();

        $this->info("Expired {$result['expired']} subscription(s), sent {$result['reminded']} expiry reminder(s).");

        return self::SUCCESS;
    }
}
