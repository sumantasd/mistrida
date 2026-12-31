<?php

namespace App\Jobs;

use App\Models\NotificationDeliveryLog;
use App\Models\UserDevice;
use App\Services\Notifications\FirebaseFcmService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendCustomerBookingFcmJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /**
     * @param  list<int>  $deliveryLogIds
     * @param  array<string, string>  $payloadData
     */
    public function __construct(
        public readonly array $deliveryLogIds,
        public readonly string $title,
        public readonly string $body,
        public readonly array $payloadData = [],
    ) {
        $this->afterCommit();
    }

    public function handle(FirebaseFcmService $fcmService): void
    {
        foreach ($this->deliveryLogIds as $logId) {
            $log = NotificationDeliveryLog::query()->find($logId);
            if (! $log || $log->status === 'accepted_by_fcm') {
                continue;
            }

            $device = $log->user_device_id ? UserDevice::query()->find($log->user_device_id) : null;
            if (! $device || ! $device->is_active) {
                $log->update([
                    'status' => 'device_token_invalid',
                    'error_message' => 'Device is inactive or missing.',
                    'failed_at' => now(),
                ]);
                continue;
            }

            $result = $fcmService->sendToDevice($device, $this->title, $this->body, $this->payloadData);

            if ($result['status'] === 'accepted_by_fcm') {
                $log->update([
                    'status' => 'accepted_by_fcm',
                    'provider_response' => $result['response'],
                    'error_message' => null,
                    'sent_at' => now(),
                    'delivered_at' => now(),
                ]);
            } else {
                $log->update([
                    'status' => $result['status'] === 'device_token_invalid' ? 'device_token_invalid' : 'failed',
                    'error_message' => $result['error'],
                    'failed_at' => now(),
                ]);
            }
        }
    }
}
