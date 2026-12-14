<?php

namespace App\Services\Admin;

use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NotificationManagementService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public const CHANNELS = ['in_app', 'email', 'whatsapp', 'sms', 'push'];

    public const TYPES = ['general', 'booking_update', 'payment_update', 'kyc_update', 'promotional', 'system_alert'];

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

        $recipients = User::query()
            ->with('roles:id,name')
            ->whereIn('id', $uniqueIds)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))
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
        $batchKey = trim((string) ($payload['idempotency_key'] ?? '')) ?: Str::uuid()->toString();

        $logs = DB::transaction(function () use ($recipients, $channel, $title, $message, $type, $templateId, $batchKey, $sender): array {
            $createdLogs = [];
            foreach ($recipients as $recipient) {
                $idempotencyKey = "{$batchKey}:{$recipient->id}";
                if (NotificationDeliveryLog::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Duplicate notification submission blocked.',
                    ]);
                }

                $recipientType = $recipient->hasRole('mistri') ? 'mistri' : 'customer';
                $createdLogs[] = $this->dispatchSingle(
                    recipient: $recipient,
                    recipientType: $recipientType,
                    sender: $sender,
                    channel: $channel,
                    type: $type,
                    title: $title,
                    message: $message,
                    templateId: $templateId,
                    idempotencyKey: $idempotencyKey
                );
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

        if ($template === null) {
            $created = NotificationTemplate::query()->create([
                'key' => $key,
                'title' => $title,
                'content' => $content,
                'variables' => $variables,
                'channel' => $channel,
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
            'variables' => $variables,
            'channel' => $channel,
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
        $integrations = IntegrationSetting::query()
            ->whereIn('provider_key', ['whatsapp', 'sms', 'email', 'firebase'])
            ->get()
            ->keyBy('provider_key');

        $externalStatus = function (string $key, string $label) use ($integrations): array {
            $row = $integrations->get($key);
            $creds = is_array($row?->encrypted_credentials) ? $row->encrypted_credentials : [];

            return [
                'key' => $key,
                'label' => $label,
                'configured' => $creds !== [],
                'enabled' => (bool) ($row?->is_enabled ?? false),
                'operational' => false,
                'note' => 'Configuration stored in System Settings → Integrations; live external dispatch adapter pending.',
            ];
        };

        return [
            'in_app' => [
                'key' => 'in_app',
                'label' => 'In-App Notifications',
                'configured' => true,
                'enabled' => true,
                'operational' => true,
                'note' => 'Operational via Laravel database notifications & Customer/Mistri APIs.',
            ],
            'email' => $externalStatus('email', 'Email (SMTP)'),
            'whatsapp' => $externalStatus('whatsapp', 'WhatsApp'),
            'sms' => $externalStatus('sms', 'SMS'),
            'push' => $externalStatus('firebase', 'Push (Firebase FCM)'),
        ];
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

    protected function dispatchSingle(
        User $recipient,
        string $recipientType,
        User $sender,
        string $channel,
        string $type,
        string $title,
        string $message,
        ?int $templateId,
        string $idempotencyKey
    ): NotificationDeliveryLog {
        $now = now();

        if ($channel === 'in_app') {
            $notificationId = $this->insertDatabaseNotification($recipient, [
                'title' => $title,
                'message' => $message,
                'notification_type' => $type,
                'channel' => 'in_app',
                'template_id' => $templateId,
                'sender_id' => $sender->id,
            ]);

            return NotificationDeliveryLog::query()->create([
                'notification_id' => $notificationId,
                'template_id' => $templateId,
                'recipient_id' => $recipient->id,
                'recipient_type' => $recipientType,
                'sender_id' => $sender->id,
                'channel' => 'in_app',
                'notification_type' => $type,
                'title' => $title,
                'message' => $message,
                'status' => 'delivered',
                'provider_key' => 'database',
                'provider_response' => 'Stored in-app notification',
                'idempotency_key' => $idempotencyKey,
                'sent_at' => $now,
                'delivered_at' => $now,
            ]);
        }

        return NotificationDeliveryLog::query()->create([
            'notification_id' => null,
            'template_id' => $templateId,
            'recipient_id' => $recipient->id,
            'recipient_type' => $recipientType,
            'sender_id' => $sender->id,
            'channel' => $channel,
            'notification_type' => $type,
            'title' => $title,
            'message' => $message,
            'status' => 'failed',
            'provider_key' => $channel,
            'provider_response' => 'External provider dispatch adapter is not operational for live sending yet.',
            'idempotency_key' => $idempotencyKey,
            'failed_at' => $now,
        ]);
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

        $providerKey = $channel === 'push' ? 'firebase' : $channel;
        $setting = IntegrationSetting::query()
            ->where('provider_key', $providerKey)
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
