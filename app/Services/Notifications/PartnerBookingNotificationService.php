<?php

namespace App\Services\Notifications;

use App\Jobs\SendPartnerBookingFcmJob;
use App\Models\Booking;
use App\Models\NotificationDeliveryLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\PartnerApplicationNotification;
use Illuminate\Support\Str;

class PartnerBookingNotificationService
{
    public function __construct(
        protected FirebaseFcmService $fcmService,
    ) {}

    /**
     * Deliver In-App + FCM notifications to the assigned Partner for a booking.
     * Safe against duplicate triggers via idempotency keys and never throws into booking transactions.
     */
    public function notifyNewBooking(Booking $booking, string $event = 'created'): void
    {
        if (! $booking->mistri_id) {
            return;
        }

        $partner = User::query()->find($booking->mistri_id);
        if (! $partner || ! $partner->hasRole('mistri')) {
            return;
        }

        $idempotencyBase = "partner_booking:{$booking->id}:{$partner->id}:{$event}";
        $inAppKey = "{$idempotencyBase}:in_app";

        if (NotificationDeliveryLog::query()->where('idempotency_key', $inAppKey)->exists()) {
            return;
        }

        $serviceName = (string) ($booking->service_name_snapshot ?: ($booking->service?->name ?? 'Service'));
        $scheduledDate = $booking->scheduled_date?->format('d M Y') ?? '';
        $scheduledTime = (string) ($booking->scheduled_time ?? '');
        $deepLink = route('partner.bookings', ['booking' => $booking->id]);

        $title = 'New Booking Request!';
        $body = "You have received a new booking request for {$serviceName} ({$booking->booking_number}) on {$scheduledDate} at {$scheduledTime}.";

        $meta = [
            'booking_id' => (string) $booking->id,
            'booking_number' => (string) $booking->booking_number,
            'service_name' => $serviceName,
            'scheduled_date' => $scheduledDate,
            'scheduled_time' => $scheduledTime,
            'deep_link' => $deepLink,
            'event' => $event,
        ];

        $partner->notify(new PartnerApplicationNotification(
            title: $title,
            message: $body,
            actionUrl: $deepLink,
            meta: $meta,
        ));

        NotificationDeliveryLog::query()->create([
            'booking_id' => $booking->id,
            'recipient_id' => $partner->id,
            'recipient_type' => 'mistri',
            'sender_id' => $booking->customer_id,
            'channel' => 'in_app',
            'notification_type' => 'booking_update',
            'title' => $title,
            'message' => $body,
            'status' => 'sent',
            'provider_key' => 'database',
            'idempotency_key' => $inAppKey,
            'sent_at' => now(),
            'delivered_at' => now(),
        ]);

        if (! $this->fcmService->isEnabled() || ! $this->fcmService->isConfigured()) {
            return;
        }

        $devices = UserDevice::query()
            ->where('user_id', $partner->id)
            ->where('is_active', true)
            ->whereNotNull('fcm_token')
            ->get();

        if ($devices->isEmpty()) {
            return;
        }

        $logIds = [];
        foreach ($devices as $device) {
            $deviceKey = "{$idempotencyBase}:fcm:{$device->id}";
            if (NotificationDeliveryLog::query()->where('idempotency_key', $deviceKey)->exists()) {
                continue;
            }

            $log = NotificationDeliveryLog::query()->create([
                'booking_id' => $booking->id,
                'recipient_id' => $partner->id,
                'user_device_id' => $device->id,
                'recipient_type' => 'mistri',
                'sender_id' => $booking->customer_id,
                'channel' => 'push',
                'notification_type' => 'booking_update',
                'title' => $title,
                'message' => $body,
                'status' => 'queued',
                'provider_key' => FirebaseFcmService::PROVIDER_KEY,
                'idempotency_key' => $deviceKey,
            ]);

            $logIds[] = $log->id;
        }

        if ($logIds !== []) {
            try {
                SendPartnerBookingFcmJob::dispatch($logIds, $title, $body, [
                    'type' => 'new_booking',
                    'booking_id' => (string) $booking->id,
                    'booking_number' => (string) $booking->booking_number,
                    'service_name' => $serviceName,
                    'scheduled_date' => $scheduledDate,
                    'scheduled_time' => $scheduledTime,
                    'deep_link' => $deepLink,
                ]);
            } catch (\Throwable $e) {
                NotificationDeliveryLog::query()
                    ->whereIn('id', $logIds)
                    ->update([
                        'status' => 'failed',
                        'error_message' => mb_substr($e->getMessage(), 0, 500),
                        'failed_at' => now(),
                    ]);
            }
        }
    }

    /**
     * Send a test In-App + FCM notification to a selected Partner from Admin Panel.
     *
     * @return array{in_app: bool, fcm_logs: int, message: string}
     */
    public function sendTestNotification(User $partner, User $actor): array
    {
        $title = 'Mistri Da Test Notification';
        $body = 'Test booking push notification from Mistri Da Admin Panel.';
        $deepLink = route('partner.bookings');
        $keyBase = 'admin_test:'.$partner->id.':'.Str::uuid();

        $partner->notify(new PartnerApplicationNotification(
            title: $title,
            message: $body,
            actionUrl: $deepLink,
            meta: ['type' => 'test'],
        ));

        NotificationDeliveryLog::query()->create([
            'recipient_id' => $partner->id,
            'recipient_type' => 'mistri',
            'sender_id' => $actor->id,
            'channel' => 'in_app',
            'notification_type' => 'system_alert',
            'title' => $title,
            'message' => $body,
            'status' => 'sent',
            'provider_key' => 'database',
            'idempotency_key' => "{$keyBase}:in_app",
            'sent_at' => now(),
            'delivered_at' => now(),
        ]);

        if (! $this->fcmService->isEnabled() || ! $this->fcmService->isConfigured()) {
            return [
                'in_app' => true,
                'fcm_logs' => 0,
                'message' => 'In-App test notification sent. FCM is currently disabled or not configured.',
            ];
        }

        $devices = UserDevice::query()
            ->where('user_id', $partner->id)
            ->where('is_active', true)
            ->whereNotNull('fcm_token')
            ->get();

        $logIds = [];
        foreach ($devices as $device) {
            $log = NotificationDeliveryLog::query()->create([
                'recipient_id' => $partner->id,
                'user_device_id' => $device->id,
                'recipient_type' => 'mistri',
                'sender_id' => $actor->id,
                'channel' => 'push',
                'notification_type' => 'system_alert',
                'title' => $title,
                'message' => $body,
                'status' => 'queued',
                'provider_key' => FirebaseFcmService::PROVIDER_KEY,
                'idempotency_key' => "{$keyBase}:fcm:{$device->id}",
            ]);
            $logIds[] = $log->id;
        }

        if ($logIds !== []) {
            SendPartnerBookingFcmJob::dispatchSync($logIds, $title, $body, [
                'type' => 'test_notification',
                'deep_link' => $deepLink,
            ]);
        }

        return [
            'in_app' => true,
            'fcm_logs' => count($logIds),
            'message' => count($logIds) > 0
                ? 'Test notification sent (In-App + '.count($logIds).' FCM device(s)).'
                : 'In-App test notification sent. Partner has no active registered FCM devices.',
        ];
    }
}
