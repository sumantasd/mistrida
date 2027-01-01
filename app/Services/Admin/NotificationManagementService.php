<?php

namespace App\Services\Admin;

use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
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

            $recipient = User::query()->findOrFail($locked->recipient_id);

            if ($locked->channel === 'in_app') {
                if (! $locked->notification_id) {
                    $notifId = $this->insertDatabaseNotification($recipient, [
                        'title' => $locked->title,
                        'message' => $locked->message,
                        'notification_type' => $locked->notification_type,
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
}
