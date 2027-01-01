<?php

namespace App\Services\Admin;

use App\Jobs\DispatchScheduledNotificationJob;
use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
use App\Models\ScheduledNotification;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Notifications\FirebaseFcmService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NotificationManagementService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public const CHANNELS = ['in_app', 'push', 'both', 'email', 'whatsapp', 'sms'];

    public const ADMIN_SEND_CHANNELS = [
        'in_app' => 'In-App Notifications',
        'push' => 'Push Notifications (Firebase FCM)',
        'both' => 'Both In-App & Push Notifications',
    ];

    public const TYPES = [
        'general',
        'promotional_offer',
        'discount',
        'new_service',
        'booking_update',
        'payment_update',
        'subscription_update',
        'important_announcement',
        'kyc_update',
        'promotional',
        'system_alert',
    ];

    public const ADMIN_SEND_TYPES = [
        'general' => 'General',
        'promotional_offer' => 'Promotional Offer',
        'discount' => 'Discount',
        'new_service' => 'New Service',
        'booking_update' => 'Booking Update',
        'payment_update' => 'Payment Update',
        'subscription_update' => 'Subscription Update',
        'important_announcement' => 'Important Announcement',
    ];

    public const TARGET_AUDIENCES = [
        'all_customers' => 'All Customers',
        'selected_customers' => 'Selected Customers',
        'individual_customer' => 'Individual Customer',
        'all_mistris' => 'All Partners / Mistris',
        'selected_mistris' => 'Selected Partners / Mistris',
        'individual_mistri' => 'Individual Partner',
        'anonymous_customers' => 'Anonymous Customer Devices',
        'anonymous_partners' => 'Anonymous Partner Devices',
        'all_active_devices' => 'All Active Devices',
        'specific_device' => 'Specific Device',
        'both_customers_and_mistris' => 'Both Customers & Partners',
        'all_users' => 'All Users',
    ];

    public const SUPPORTED_VARIABLES = [
        'customer_name',
        'mistri_name',
        'booking_number',
        'service_name',
        'amount',
        'scheduled_date',
        'scheduled_time',
    ];

    public const DEFAULT_EVENT_SETTINGS = [
        'booking_created_in_app' => true,
        'booking_status_in_app' => true,
        'payment_confirmed_in_app' => true,
        'kyc_status_in_app' => true,
    ];

    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateDeliveryLogs(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = NotificationDeliveryLog::query()
            ->with(['recipient:id,name,phone', 'sender:id,name', 'template:id,key,title'])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhereHas('recipient', fn ($rq) => $rq->where('name', 'like', "%{$search}%"));
            });
        }

        if (($type = trim((string) ($filters['notification_type'] ?? ''))) !== '') {
            $query->where('notification_type', $type);
        }

        if (($channel = trim((string) ($filters['channel'] ?? ''))) !== '') {
            $query->where('channel', $channel);
        }

        if (($status = trim((string) ($filters['status'] ?? ''))) !== '') {
            $query->where('status', $status);
        }

        if (($recipientType = trim((string) ($filters['recipient_type'] ?? ''))) !== '') {
            $query->where('recipient_type', $recipientType);
        }

        if (! empty($filters['from_date'])) {
            $from = CarbonImmutable::parse((string) $filters['from_date'], self::TIMEZONE)->startOfDay()->utc();
            $query->where('created_at', '>=', $from);
        }

        if (! empty($filters['to_date'])) {
            $to = CarbonImmutable::parse((string) $filters['to_date'], self::TIMEZONE)->endOfDay()->utc();
            $query->where('created_at', '<=', $to);
        }

        return $query->paginate($perPage);
    }

    /**
     * Send notification to explicit user IDs (individual or multi-select).
     *
     * @param  list<int>  $recipientIds
     * @param  array<string, mixed>  $payload
     * @return list<NotificationDeliveryLog>
     */
    public function sendToRecipients(array $recipientIds, array $payload, User $sender): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $recipientIds)));
        if ($uniqueIds === []) {
            throw ValidationException::withMessages([
                'recipient_ids' => 'Select at least one valid recipient.',
            ]);
        }

        $allowAllUsers = ($payload['target_audience'] ?? null) === 'all_users';

        $recipients = User::query()
            ->with('roles:id,name')
            ->whereIn('id', $uniqueIds)
            ->when(! $allowAllUsers, fn ($q) => $q->whereHas('roles', fn ($rq) => $rq->whereIn('name', ['customer', 'mistri'])))
            ->get();

        if ($recipients->count() !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'recipient_ids' => 'One or more selected recipients are invalid or not Customers/Mistris.',
            ]);
        }

        $channel = (string) ($payload['channel'] ?? 'in_app');
        $this->assertChannelAllowedForSend($channel);

        $title = trim((string) $payload['title']);
        $message = trim((string) $payload['message']);
        $type = (string) ($payload['notification_type'] ?? 'general');
        $templateId = ! empty($payload['template_id']) ? (int) $payload['template_id'] : null;
        $imagePath = ! empty($payload['image_path']) ? trim((string) $payload['image_path']) : null;
        $actionUrl = ! empty($payload['action_url']) ? trim((string) $payload['action_url']) : null;
        $targetAudience = ! empty($payload['target_audience']) ? trim((string) $payload['target_audience']) : null;
        $targetApp = ! empty($payload['target_app']) ? trim((string) $payload['target_app']) : 'both';
        $batchKey = trim((string) ($payload['idempotency_key'] ?? '')) ?: Str::uuid()->toString();

        $logs = DB::transaction(function () use (
            $recipients,
            $channel,
            $title,
            $message,
            $type,
            $templateId,
            $imagePath,
            $actionUrl,
            $targetAudience,
            $targetApp,
            $batchKey,
            $sender
        ): array {
            $createdLogs = [];
            foreach ($recipients as $recipient) {
                $baseKey = "{$batchKey}:{$recipient->id}";
                if (NotificationDeliveryLog::query()->where('idempotency_key', 'like', "{$baseKey}%")->exists()) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Duplicate notification submission blocked.',
                    ]);
                }

                $recipientType = $recipient->hasRole('mistri')
                    ? 'mistri'
                    : ($recipient->hasRole('customer') ? 'customer' : 'user');

                $dispatched = $this->dispatchForRecipient(
                    recipient: $recipient,
                    recipientType: $recipientType,
                    sender: $sender,
                    channel: $channel,
                    type: $type,
                    title: $title,
                    message: $message,
                    templateId: $templateId,
                    imagePath: $imagePath,
                    actionUrl: $actionUrl,
                    targetAudience: $targetAudience,
                    targetApp: $targetApp,
                    batchKey: $batchKey,
                    baseIdempotencyKey: $baseKey
                );

                foreach ($dispatched as $logRow) {
                    $createdLogs[] = $logRow;
                }
            }

            return $createdLogs;
        });

        $this->activityLogger->log(
            action: 'notification.sent',
            summary: "Dispatched {$channel} notification '{$title}' to ".count($logs).' recipient(s)',
            actor: $sender,
            newValues: ['status' => $channel, 'name' => $title]
        );

        return $logs;
    }

    /**
     * Retry a failed delivery log safely without duplicating delivered notifications.
     */
    public function retryDeliveryLog(NotificationDeliveryLog $log, User $actor): NotificationDeliveryLog
    {
        return DB::transaction(function () use ($log, $actor): NotificationDeliveryLog {
            $locked = NotificationDeliveryLog::query()->whereKey($log->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'failed') {
                throw ValidationException::withMessages([
                    'status' => 'Only failed notifications are eligible for retry.',
                ]);
            }

            if ($locked->channel === 'in_app') {
                $recipient = User::query()->findOrFail($locked->recipient_id);
                if (! $locked->notification_id) {
                    $notifId = $this->insertDatabaseNotification($recipient, [
                        'title' => $locked->title,
                        'message' => $locked->message,
                        'body' => $locked->message,
                        'notification_type' => $locked->notification_type,
                        'image_url' => $this->resolvePublicImageUrl($locked->image_path),
                        'action_url' => $locked->action_url,
                        'deep_link' => $locked->action_url,
                        'channel' => 'in_app',
                        'sender_id' => $actor->id,
                    ]);
                    $locked->notification_id = $notifId;
                }

                $locked->update([
                    'notification_id' => $locked->notification_id,
                    'status' => 'delivered',
                    'provider_key' => 'database',
                    'provider_response' => 'Delivered via retry',
                    'sent_at' => now(),
                    'delivered_at' => now(),
                    'retry_count' => $locked->retry_count + 1,
                ]);
            } elseif ($locked->channel === 'push' && $locked->user_device_id !== null) {
                $device = UserDevice::query()->find($locked->user_device_id);
                if (! $device || ! $device->is_active) {
                    $locked->update([
                        'failed_at' => now(),
                        'retry_count' => $locked->retry_count + 1,
                        'error_message' => 'Target device is missing or inactive.',
                    ]);
                } else {
                    $imageUrl = $this->resolvePublicImageUrl($locked->image_path);
                    $fcmData = array_filter([
                        'type' => $locked->notification_type,
                        'notification_type' => $locked->notification_type,
                        'target_app' => $locked->target_app,
                        'deep_link' => $locked->action_url,
                        'action_url' => $locked->action_url,
                        'image_url' => $imageUrl,
                    ], static fn ($v) => $v !== null && $v !== '');

                    $res = $this->fcm()->sendToDevice($device, $locked->title, $locked->message, $fcmData, $imageUrl);
                    $ok = $res['status'] === 'accepted_by_fcm';
                    $locked->update([
                        'status' => $res['status'],
                        'provider_key' => 'firebase_fcm',
                        'provider_response' => $res['response'] ? mb_substr($res['response'], 0, 500) : null,
                        'error_message' => $res['error'],
                        'sent_at' => $ok ? now() : $locked->sent_at,
                        'delivered_at' => $ok ? now() : $locked->delivered_at,
                        'failed_at' => $ok ? null : now(),
                        'retry_count' => $locked->retry_count + 1,
                    ]);
                }
            } else {
                $locked->update([
                    'failed_at' => now(),
                    'retry_count' => $locked->retry_count + 1,
                    'provider_response' => 'External provider dispatch adapter is not operational for live sending yet.',
                ]);
            }

            $this->activityLogger->log(
                action: 'notification.retried',
                summary: "Retried notification delivery #{$locked->id} ({$locked->channel})",
                actor: $actor,
                subject: $locked,
                newValues: ['status' => $locked->status]
            );

            return $locked->fresh(['recipient', 'sender', 'template']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveTemplate(array $data, User $actor, ?NotificationTemplate $template = null): NotificationTemplate
    {
        $key = trim((string) $data['key']);
        $title = trim((string) $data['title']);
        $content = trim((string) $data['content']);
        $channel = (string) ($data['channel'] ?? 'in_app');
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        $variables = $this->extractAndValidateVariables($content, $data['variables'] ?? []);

        $duplicate = NotificationTemplate::query()
            ->where('key', $key)
            ->when($template !== null, fn ($q) => $q->whereKeyNot($template->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'key' => "Template key '{$key}' already exists.",
            ]);
        }

        $imagePath = array_key_exists('image_path', $data) ? ($data['image_path'] ? trim((string) $data['image_path']) : null) : $template?->image_path;
        $notificationType = trim((string) ($data['notification_type'] ?? ($template?->notification_type ?? 'general'))) ?: 'general';
        $actionUrl = array_key_exists('action_url', $data) ? ($data['action_url'] ? trim((string) $data['action_url']) : null) : $template?->action_url;
        $targetApp = trim((string) ($data['target_app'] ?? ($template?->target_app ?? 'both'))) ?: 'both';

        if ($template === null) {
            $created = NotificationTemplate::query()->create([
                'key' => $key,
                'title' => $title,
                'content' => $content,
                'image_path' => $imagePath,
                'variables' => $variables,
                'channel' => $channel,
                'notification_type' => $notificationType,
                'action_url' => $actionUrl,
                'target_app' => $targetApp,
                'is_active' => $isActive,
                'created_by' => $actor->id,
            ]);

            $this->activityLogger->log(
                action: 'notification.template_created',
                summary: "Created notification template '{$created->key}'",
                actor: $actor,
                subject: $created,
                newValues: ['name' => $created->key, 'is_active' => $created->is_active]
            );

            return $created;
        }

        $template->update([
            'key' => $key,
            'title' => $title,
            'content' => $content,
            'image_path' => $imagePath,
            'variables' => $variables,
            'channel' => $channel,
            'notification_type' => $notificationType,
            'action_url' => $actionUrl,
            'target_app' => $targetApp,
            'is_active' => $isActive,
        ]);

        $this->activityLogger->log(
            action: 'notification.template_updated',
            summary: "Updated notification template '{$template->key}'",
            actor: $actor,
            subject: $template,
            newValues: ['name' => $template->key, 'is_active' => $template->is_active]
        );

        return $template->fresh();
    }

    public function deleteTemplate(NotificationTemplate $template, User $actor): void
    {
        if ($template->deliveryLogs()->exists()) {
            throw ValidationException::withMessages([
                'template' => 'Cannot delete this template because delivery logs reference it.',
            ]);
        }

        $key = $template->key;
        $template->delete();

        $this->activityLogger->log(
            action: 'notification.template_deleted',
            summary: "Deleted notification template '{$key}'",
            actor: $actor,
            oldValues: ['name' => $key]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getChannelAvailability(): array
    {
        $fcm = $this->fcm();
        $fcmEnabled = $fcm->isEnabled();
        $fcmConfigured = $fcm->isConfigured();

        return [
            'in_app' => [
                'key' => 'in_app',
                'label' => 'In-App Notifications',
                'configured' => true,
                'enabled' => true,
                'operational' => true,
                'note' => 'Operational via Laravel database notifications & Customer/Mistri APIs.',
            ],
            'push' => [
                'key' => 'push',
                'label' => 'Push Notifications (Firebase FCM)',
                'configured' => $fcmConfigured,
                'enabled' => $fcmEnabled,
                'operational' => $fcmEnabled && $fcmConfigured,
                'note' => $fcmEnabled && $fcmConfigured ? 'Firebase FCM HTTP v1 ready.' : 'Configure and enable Firebase Cloud Messaging in the FCM tab.',
            ],
            'both' => [
                'key' => 'both',
                'label' => 'Both In-App & Push Notifications',
                'configured' => $fcmConfigured,
                'enabled' => $fcmEnabled,
                'operational' => $fcmEnabled && $fcmConfigured,
                'note' => $fcmEnabled && $fcmConfigured ? 'Delivers both In-App and Firebase Push notifications.' : 'Requires Firebase Cloud Messaging enabled for Push delivery.',
            ],
        ];
    }

    /**
     * @return LengthAwarePaginator
     */
    public function paginateBatchSummaries(int $perPage = 10): LengthAwarePaginator
    {
        return NotificationDeliveryLog::query()
            ->whereNotNull('batch_key')
            ->selectRaw("
                batch_key,
                MAX(title) as title,
                MAX(target_audience) as target_audience,
                MAX(target_app) as target_app,
                MAX(channel) as channel,
                MAX(notification_type) as notification_type,
                MAX(image_path) as image_path,
                COUNT(*) as total_recipients,
                SUM(CASE WHEN status IN ('delivered', 'read', 'accepted_by_fcm', 'sent') THEN 1 ELSE 0 END) as success_count,
                SUM(CASE WHEN status IN ('failed', 'device_token_invalid') THEN 1 ELSE 0 END) as failed_count,
                MAX(created_at) as sent_at_ts
            ")
            ->groupBy('batch_key')
            ->orderByDesc('sent_at_ts')
            ->paginate($perPage, ['*'], 'batch_page');
    }

    /**
     * @return array<string, bool>
     */
    public function getEventSettings(): array
    {
        $rows = SystemSetting::query()
            ->where('group', 'notifications')
            ->pluck('value', 'key')
            ->all();

        $result = [];
        foreach (self::DEFAULT_EVENT_SETTINGS as $key => $default) {
            $result[$key] = isset($rows[$key])
                ? filter_var($rows[$key], FILTER_VALIDATE_BOOLEAN)
                : $default;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, bool>
     */
    public function updateEventSettings(array $data, User $actor): array
    {
        foreach (array_keys(self::DEFAULT_EVENT_SETTINGS) as $key) {
            SystemSetting::query()->updateOrCreate(
                ['group' => 'notifications', 'key' => $key],
                ['value' => ! empty($data[$key]) ? '1' : '0', 'is_public' => false]
            );
        }

        $this->activityLogger->log(
            action: 'notification.settings_updated',
            summary: 'Updated notification event settings',
            actor: $actor,
            newValues: ['setting_group' => 'notifications', 'setting_key' => 'event_toggles']
        );

        return $this->getEventSettings();
    }

    public function paginateForUser(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return $user->notifications()->latest('created_at')->paginate($perPage);
    }

    public function unreadCountForUser(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    public function markAsReadForUser(User $user, string $notificationId): void
    {
        $notification = $user->notifications()->whereKey($notificationId)->first();
        if (! $notification) {
            abort(404, 'Notification not found.');
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        NotificationDeliveryLog::query()
            ->where('notification_id', $notificationId)
            ->where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->update([
                'status' => 'read',
                'read_at' => now(),
            ]);
    }

    public function markAllAsReadForUser(User $user): int
    {
        $now = now();
        $updated = $user->unreadNotifications()->update(['read_at' => $now]);

        NotificationDeliveryLog::query()
            ->where('recipient_id', $user->id)
            ->whereNull('read_at')
            ->whereIn('status', ['sent', 'delivered'])
            ->update([
                'status' => 'read',
                'read_at' => $now,
            ]);

        return (int) $updated;
    }

    /**
     * @return list<NotificationDeliveryLog>
     */
    protected function dispatchForRecipient(
        User $recipient,
        string $recipientType,
        User $sender,
        string $channel,
        string $type,
        string $title,
        string $message,
        ?int $templateId,
        ?string $imagePath,
        ?string $actionUrl,
        ?string $targetAudience,
        string $targetApp,
        string $batchKey,
        string $baseIdempotencyKey
    ): array {
        $now = now();
        $logs = [];
        $imageUrl = $this->resolvePublicImageUrl($imagePath);

        if (in_array($channel, ['in_app', 'both'], true)) {
            $notificationId = $this->insertDatabaseNotification($recipient, [
                'title' => $title,
                'message' => $message,
                'body' => $message,
                'notification_type' => $type,
                'channel' => 'in_app',
                'image_path' => $imagePath,
                'image_url' => $imageUrl,
                'action_url' => $actionUrl,
                'deep_link' => $actionUrl,
                'target_app' => $targetApp,
                'template_id' => $templateId,
                'sender_id' => $sender->id,
            ]);

            $logs[] = NotificationDeliveryLog::query()->create([
                'notification_id' => $notificationId,
                'template_id' => $templateId,
                'recipient_id' => $recipient->id,
                'recipient_type' => $recipientType,
                'target_audience' => $targetAudience,
                'target_app' => $targetApp,
                'sender_id' => $sender->id,
                'channel' => 'in_app',
                'notification_type' => $type,
                'title' => $title,
                'message' => $message,
                'image_path' => $imagePath,
                'action_url' => $actionUrl,
                'status' => 'delivered',
                'provider_key' => 'database',
                'provider_response' => 'Stored in-app notification',
                'idempotency_key' => "{$baseIdempotencyKey}:in_app",
                'batch_key' => $batchKey,
                'sent_at' => $now,
                'delivered_at' => $now,
            ]);
        }

        if (in_array($channel, ['push', 'both'], true)) {
            $devices = UserDevice::query()
                ->where('user_id', $recipient->id)
                ->where('is_active', true)
                ->whereNotNull('fcm_token')
                ->get();

            if ($devices->isEmpty()) {
                $logs[] = NotificationDeliveryLog::query()->create([
                    'notification_id' => null,
                    'template_id' => $templateId,
                    'recipient_id' => $recipient->id,
                    'recipient_type' => $recipientType,
                    'target_audience' => $targetAudience,
                    'target_app' => $targetApp,
                    'sender_id' => $sender->id,
                    'channel' => 'push',
                    'notification_type' => $type,
                    'title' => $title,
                    'message' => $message,
                    'image_path' => $imagePath,
                    'action_url' => $actionUrl,
                    'status' => 'failed',
                    'provider_key' => 'firebase_fcm',
                    'error_message' => 'No active FCM device token registered for this user.',
                    'idempotency_key' => "{$baseIdempotencyKey}:push:0",
                    'batch_key' => $batchKey,
                    'failed_at' => $now,
                ]);
            } else {
                $fcm = $this->fcm();
                foreach ($devices as $idx => $device) {
                    $fcmData = array_filter([
                        'type' => $type,
                        'notification_type' => $type,
                        'target_app' => $targetApp,
                        'deep_link' => $actionUrl,
                        'action_url' => $actionUrl,
                        'image_url' => $imageUrl,
                    ], static fn ($v) => $v !== null && $v !== '');

                    $res = $fcm->sendToDevice($device, $title, $message, $fcmData, $imageUrl);
                    $ok = $res['status'] === 'accepted_by_fcm';

                    $logs[] = NotificationDeliveryLog::query()->create([
                        'notification_id' => null,
                        'template_id' => $templateId,
                        'recipient_id' => $recipient->id,
                        'user_device_id' => $device->id,
                        'recipient_type' => $recipientType,
                        'target_audience' => $targetAudience,
                        'target_app' => $targetApp,
                        'sender_id' => $sender->id,
                        'channel' => 'push',
                        'notification_type' => $type,
                        'title' => $title,
                        'message' => $message,
                        'image_path' => $imagePath,
                        'action_url' => $actionUrl,
                        'status' => $res['status'],
                        'provider_key' => 'firebase_fcm',
                        'provider_response' => $res['response'] ? mb_substr($res['response'], 0, 500) : null,
                        'error_message' => $res['error'],
                        'idempotency_key' => "{$baseIdempotencyKey}:push:{$idx}",
                        'batch_key' => $batchKey,
                        'sent_at' => $ok ? $now : null,
                        'delivered_at' => $ok ? $now : null,
                        'failed_at' => $ok ? null : $now,
                    ]);
                }
            }
        }

        return $logs;
    }

    protected function resolvePublicImageUrl(?string $imagePath): ?string
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return null;
        }

        $trimmed = trim($imagePath);

        return str_starts_with($trimmed, 'http')
            ? $trimmed
            : asset('storage/'.ltrim($trimmed, '/'));
    }

    protected function fcm(): FirebaseFcmService
    {
        return app(FirebaseFcmService::class);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function insertDatabaseNotification(User $recipient, array $data): string
    {
        $id = Str::uuid()->toString();
        $now = now();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\AdminNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $recipient->id,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    protected function assertChannelAllowedForSend(string $channel): void
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            throw ValidationException::withMessages([
                'channel' => "Unsupported notification channel: {$channel}.",
            ]);
        }

        if ($channel === 'in_app') {
            return;
        }

        if (in_array($channel, ['push', 'both'], true)) {
            $fcm = $this->fcm();
            if (! $fcm->isEnabled() || ! $fcm->isConfigured()) {
                throw ValidationException::withMessages([
                    'channel' => 'Firebase Cloud Messaging is not enabled or configured in the Firebase Cloud Messaging tab.',
                ]);
            }

            return;
        }

        $setting = IntegrationSetting::query()
            ->where('provider_key', $channel)
            ->first();

        if (! $setting || ! $setting->is_enabled) {
            throw ValidationException::withMessages([
                'channel' => ucfirst($channel).' channel is not enabled or configured in System Settings → Integrations.',
            ]);
        }
    }

    /**
     * @param  array<int, string>  $declared
     * @return list<string>
     */
    protected function extractAndValidateVariables(string $content, array $declared = []): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $content, $matches);
        $found = array_unique(array_merge($matches[1] ?? [], $declared));

        $unsupported = array_diff($found, self::SUPPORTED_VARIABLES);
        if ($unsupported !== []) {
            throw ValidationException::withMessages([
                'content' => 'Unsupported template variable(s): '.implode(', ', $unsupported).'. Supported: '.implode(', ', self::SUPPORTED_VARIABLES),
            ]);
        }

        return array_values($found);
    }

    /**
     * Dispatch directly to specific UserDevice rows (anonymous devices, all active devices, or specific device).
     *
     * @param  list<int>  $deviceIds
     * @param  array<string, mixed>  $payload
     * @return list<NotificationDeliveryLog>
     */
    public function sendToDevices(array $deviceIds, array $payload, ?User $sender = null): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $deviceIds)));
        if ($uniqueIds === []) {
            throw ValidationException::withMessages([
                'device_ids' => 'No active target devices matched the selected audience.',
            ]);
        }

        $devices = UserDevice::query()
            ->with('user:id,name')
            ->whereIn('id', $uniqueIds)
            ->where('is_active', true)
            ->get();

        if ($devices->isEmpty()) {
            throw ValidationException::withMessages([
                'device_ids' => 'No active target devices found.',
            ]);
        }

        $channel = (string) ($payload['channel'] ?? 'push');
        $this->assertChannelAllowedForSend($channel);

        $title = trim((string) $payload['title']);
        $message = trim((string) $payload['message']);
        $type = (string) ($payload['notification_type'] ?? 'general');
        $templateId = ! empty($payload['template_id']) ? (int) $payload['template_id'] : null;
        $imagePath = ! empty($payload['image_path']) ? trim((string) $payload['image_path']) : null;
        $actionUrl = ! empty($payload['action_url']) ? trim((string) $payload['action_url']) : null;
        $targetAudience = ! empty($payload['target_audience']) ? trim((string) $payload['target_audience']) : 'all_active_devices';
        $targetApp = ! empty($payload['target_app']) ? trim((string) $payload['target_app']) : 'both';
        $batchKey = trim((string) ($payload['idempotency_key'] ?? '')) ?: Str::uuid()->toString();
        $imageUrl = $this->resolvePublicImageUrl($imagePath);
        $now = now();

        $logs = DB::transaction(function () use (
            $devices,
            $channel,
            $title,
            $message,
            $type,
            $templateId,
            $imagePath,
            $imageUrl,
            $actionUrl,
            $targetAudience,
            $targetApp,
            $batchKey,
            $sender,
            $now
        ): array {
            $created = [];
            $fcm = $this->fcm();

            foreach ($devices as $device) {
                $baseKey = "{$batchKey}:dev:{$device->id}";
                if (NotificationDeliveryLog::query()->where('idempotency_key', 'like', "{$baseKey}%")->exists()) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Duplicate notification submission blocked.',
                    ]);
                }

                $recipientType = $device->user_id !== null
                    ? ($device->app_type === 'partner' ? 'mistri' : 'customer')
                    : "anonymous_{$device->app_type}";

                if ($device->user !== null && in_array($channel, ['in_app', 'both'], true)) {
                    $notificationId = $this->insertDatabaseNotification($device->user, [
                        'title' => $title,
                        'message' => $message,
                        'body' => $message,
                        'notification_type' => $type,
                        'channel' => 'in_app',
                        'image_path' => $imagePath,
                        'image_url' => $imageUrl,
                        'action_url' => $actionUrl,
                        'deep_link' => $actionUrl,
                        'target_app' => $targetApp,
                        'template_id' => $templateId,
                        'sender_id' => $sender?->id,
                    ]);

                    $created[] = NotificationDeliveryLog::query()->create([
                        'notification_id' => $notificationId,
                        'template_id' => $templateId,
                        'recipient_id' => $device->user_id,
                        'user_device_id' => $device->id,
                        'recipient_type' => $recipientType,
                        'target_audience' => $targetAudience,
                        'target_app' => $targetApp,
                        'sender_id' => $sender?->id,
                        'channel' => 'in_app',
                        'notification_type' => $type,
                        'title' => $title,
                        'message' => $message,
                        'image_path' => $imagePath,
                        'action_url' => $actionUrl,
                        'status' => 'delivered',
                        'provider_key' => 'database',
                        'provider_response' => 'Stored in-app notification',
                        'idempotency_key' => "{$baseKey}:in_app",
                        'batch_key' => $batchKey,
                        'sent_at' => $now,
                        'delivered_at' => $now,
                    ]);
                }

                if (in_array($channel, ['push', 'both'], true)) {
                    $fcmData = array_filter([
                        'type' => $type,
                        'notification_type' => $type,
                        'target_app' => $targetApp,
                        'deep_link' => $actionUrl,
                        'action_url' => $actionUrl,
                        'image_url' => $imageUrl,
                    ], static fn ($v) => $v !== null && $v !== '');

                    $res = $fcm->sendToDevice($device, $title, $message, $fcmData, $imageUrl);
                    $ok = $res['status'] === 'accepted_by_fcm';

                    $created[] = NotificationDeliveryLog::query()->create([
                        'notification_id' => null,
                        'template_id' => $templateId,
                        'recipient_id' => $device->user_id,
                        'user_device_id' => $device->id,
                        'recipient_type' => $recipientType,
                        'target_audience' => $targetAudience,
                        'target_app' => $targetApp,
                        'sender_id' => $sender?->id,
                        'channel' => 'push',
                        'notification_type' => $type,
                        'title' => $title,
                        'message' => $message,
                        'image_path' => $imagePath,
                        'action_url' => $actionUrl,
                        'status' => $res['status'],
                        'provider_key' => 'firebase_fcm',
                        'provider_response' => $res['response'] ? mb_substr($res['response'], 0, 500) : null,
                        'error_message' => $res['error'],
                        'idempotency_key' => "{$baseKey}:push",
                        'batch_key' => $batchKey,
                        'sent_at' => $ok ? $now : null,
                        'delivered_at' => $ok ? $now : null,
                        'failed_at' => $ok ? null : $now,
                    ]);
                }
            }

            return $created;
        });

        if ($sender !== null) {
            $this->activityLogger->log(
                action: 'notification.devices_sent',
                summary: "Dispatched {$channel} notification '{$title}' to ".count($logs).' device log(s)',
                actor: $sender,
                newValues: ['audience' => $targetAudience, 'channel' => $channel]
            );
        }

        return $logs;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function scheduleNotification(array $payload, ?User $actor = null): ScheduledNotification
    {
        $channel = (string) ($payload['channel'] ?? 'push');
        $this->assertChannelAllowedForSend($channel);

        $scheduledFor = CarbonImmutable::parse((string) $payload['scheduled_for'], self::TIMEZONE)->utc();
        if ($scheduledFor->lessThan(now()->subMinutes(1))) {
            throw ValidationException::withMessages([
                'scheduled_for' => 'Scheduled time must be in the future.',
            ]);
        }

        $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? '')) ?: Str::uuid()->toString();
        if (ScheduledNotification::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This notification is already scheduled.',
            ]);
        }

        $scheduled = ScheduledNotification::query()->create([
            'title' => trim((string) $payload['title']),
            'message' => trim((string) $payload['message']),
            'image_path' => ! empty($payload['image_path']) ? trim((string) $payload['image_path']) : null,
            'notification_type' => (string) ($payload['notification_type'] ?? 'general'),
            'action_url' => ! empty($payload['action_url']) ? trim((string) $payload['action_url']) : null,
            'channel' => $channel,
            'target_audience' => (string) ($payload['target_audience'] ?? 'all_customers'),
            'target_app' => (string) ($payload['target_app'] ?? 'customer'),
            'recipient_ids' => $payload['recipient_ids'] ?? null,
            'target_device_id' => ! empty($payload['target_device_id']) ? (int) $payload['target_device_id'] : null,
            'template_id' => ! empty($payload['template_id']) ? (int) $payload['template_id'] : null,
            'created_by' => $actor?->id,
            'scheduled_for' => $scheduledFor,
            'status' => 'pending',
            'batch_key' => Str::uuid()->toString(),
            'idempotency_key' => $idempotencyKey,
        ]);

        DispatchScheduledNotificationJob::dispatch($scheduled->id)->delay($scheduled->scheduled_for);

        if ($actor !== null) {
            $this->activityLogger->log(
                action: 'notification.scheduled',
                summary: "Scheduled {$channel} notification '{$scheduled->title}' for {$scheduled->scheduled_for->timezone(self::TIMEZONE)->format('d M Y, h:i A')}",
                actor: $actor,
                subject: $scheduled
            );
        }

        return $scheduled;
    }

    public function cancelScheduledNotification(int $id, User $actor): ScheduledNotification
    {
        return DB::transaction(function () use ($id, $actor): ScheduledNotification {
            $locked = ScheduledNotification::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending scheduled notifications can be cancelled.',
                ]);
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'notification.scheduled_cancelled',
                summary: "Cancelled scheduled notification #{$locked->id} '{$locked->title}'",
                actor: $actor,
                subject: $locked
            );

            return $locked->fresh();
        });
    }

    public function processDueScheduledNotifications(): int
    {
        $dueIds = ScheduledNotification::query()
            ->where('status', 'pending')
            ->where('scheduled_for', '<=', now())
            ->orderBy('scheduled_for')
            ->limit(50)
            ->pluck('id')
            ->all();

        $count = 0;
        foreach ($dueIds as $id) {
            $this->executeScheduledNotification((int) $id);
            $count++;
        }

        return $count;
    }

    public function executeScheduledNotification(int $scheduledId): void
    {
        $claimed = DB::transaction(function () use ($scheduledId): ?ScheduledNotification {
            $locked = ScheduledNotification::query()->whereKey($scheduledId)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                return null;
            }

            $locked->update(['status' => 'processing']);

            return $locked;
        });

        if (! $claimed) {
            return;
        }

        try {
            $sender = $claimed->created_by ? User::query()->find($claimed->created_by) : null;
            $deviceAudiences = ['anonymous_customers', 'anonymous_partners', 'all_active_devices', 'specific_device'];
            $payload = [
                'title' => $claimed->title,
                'message' => $claimed->message,
                'image_path' => $claimed->image_path,
                'notification_type' => $claimed->notification_type,
                'action_url' => $claimed->action_url,
                'channel' => $claimed->channel,
                'target_audience' => $claimed->target_audience,
                'target_app' => $claimed->target_app,
                'template_id' => $claimed->template_id,
                'idempotency_key' => $claimed->batch_key,
            ];

            if (in_array($claimed->target_audience, $deviceAudiences, true)) {
                $deviceIds = $this->resolveScheduledDeviceIds($claimed);
                $logs = $this->sendToDevices($deviceIds, $payload, $sender);

                if (str_starts_with((string) $claimed->idempotency_key, 'first-open-welcome:device:') && $claimed->target_device_id) {
                    UserDevice::query()
                        ->whereKey($claimed->target_device_id)
                        ->whereNull('welcome_sent_at')
                        ->update(['welcome_sent_at' => now()]);
                }
            } else {
                $recipientIds = is_array($claimed->recipient_ids) && $claimed->recipient_ids !== []
                    ? $claimed->recipient_ids
                    : $this->resolveScheduledUserIds($claimed->target_audience);
                $sender ??= User::query()->role('super_admin')->first() ?? User::query()->firstOrFail();
                $logs = $this->sendToRecipients($recipientIds, $payload, $sender);
            }

            $successCount = collect($logs)->whereIn('status', ['delivered', 'read', 'accepted_by_fcm', 'sent'])->count();
            $failedCount = collect($logs)->whereIn('status', ['failed', 'device_token_invalid'])->count();

            $claimed->update([
                'status' => 'completed',
                'sent_count' => $successCount,
                'failed_count' => $failedCount,
                'processed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $claimed->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
                'processed_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, int>
     */
    public function getDeviceStats(): array
    {
        return [
            'total_devices' => UserDevice::query()->count(),
            'active_devices' => UserDevice::query()->where('is_active', true)->count(),
            'anonymous_devices' => UserDevice::query()->whereNull('user_id')->where('is_active', true)->count(),
            'authenticated_devices' => UserDevice::query()->whereNotNull('user_id')->where('is_active', true)->count(),
            'invalid_devices' => UserDevice::query()->where('is_active', false)->count(),
        ];
    }

    /**
     * @return list<int>
     */
    protected function resolveScheduledDeviceIds(ScheduledNotification $scheduled): array
    {
        return match ($scheduled->target_audience) {
            'anonymous_customers' => UserDevice::query()->whereNull('user_id')->where('app_type', 'customer')->where('is_active', true)->pluck('id')->all(),
            'anonymous_partners' => UserDevice::query()->whereNull('user_id')->where('app_type', 'partner')->where('is_active', true)->pluck('id')->all(),
            'all_active_devices' => UserDevice::query()->where('is_active', true)->pluck('id')->all(),
            'specific_device' => $scheduled->target_device_id ? [$scheduled->target_device_id] : [],
            default => [],
        };
    }

    /**
     * @return list<int>
     */
    protected function resolveScheduledUserIds(string $audience): array
    {
        return match ($audience) {
            'all_customers' => User::query()->role('customer')->pluck('id')->all(),
            'all_mistris' => User::query()->role('mistri')->pluck('id')->all(),
            'both_customers_and_mistris' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))->pluck('id')->all(),
            'all_users' => User::query()->pluck('id')->all(),
            default => [],
        };
    }
}
