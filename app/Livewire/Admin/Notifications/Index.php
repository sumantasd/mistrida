<?php

namespace App\Livewire\Admin\Notifications;

use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
use App\Models\ScheduledNotification;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Admin\NotificationManagementService;
use App\Services\Notifications\FirebaseFcmService;
use App\Services\Notifications\PartnerBookingNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'all';

    // Filters (All / History)
    public string $search = '';
    public string $typeFilter = '';
    public string $channelFilter = '';
    public string $statusFilter = '';
    public string $recipientTypeFilter = '';
    public string $fromDate = '';
    public string $toDate = '';

    // Send form
    public string $recipientGroup = 'selected_customers';
    /** @var list<int|string> */
    public array $selectedRecipientIds = [];
    public string $individualRecipientId = '';
    public string $selectedDeviceId = '';
    public string $scheduleMode = 'now';
    public string $scheduledFor = '';
    public string $sendTargetApp = 'customer';
    public string $sendTitle = '';
    public string $sendMessage = '';
    public string $sendActionUrl = '';
    public $sendImage = null;
    public ?string $sendExistingImagePath = null;
    public string $sendChannel = 'in_app';
    public string $sendType = 'general';
    public string $sendTemplateId = '';
    public string $idempotencyKey = '';
    public bool $showPreview = false;

    // Template form
    public ?int $editingTemplateId = null;
    public string $tplKey = '';
    public string $tplTitle = '';
    public string $tplContent = '';
    public $tplImage = null;
    public ?string $tplExistingImagePath = null;
    public string $tplChannel = 'in_app';
    public string $tplNotificationType = 'general';
    public string $tplActionUrl = '';
    public string $tplTargetApp = 'both';
    public bool $tplActive = true;

    // Event Settings
    public bool $bookingCreatedInApp = true;
    public bool $bookingStatusInApp = true;
    public bool $paymentConfirmedInApp = true;
    public bool $kycStatusInApp = true;

    // Firebase FCM Settings
    public bool $fcmEnabled = false;
    public string $fcmProjectId = '';
    public $fcmServiceAccountFile = null;
    public string $fcmServiceAccountJson = '';
    public bool $fcmConfirmReplace = false;
    public string $fcmTestPartnerId = '';

    // Detail modal
    public ?NotificationDeliveryLog $selectedLog = null;

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(NotificationManagementService $service, FirebaseFcmService $fcmService): void
    {
        abort_unless(auth()->user()?->can('notifications.view'), 403);

        if (! in_array($this->activeTab, ['all', 'send', 'templates', 'logs', 'settings', 'fcm'], true)) {
            $this->activeTab = 'all';
        }

        $this->idempotencyKey = Str::uuid()->toString();
        $this->loadEventSettings($service);
        $this->loadFcmState($fcmService);
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['all', 'send', 'templates', 'logs', 'settings', 'fcm'], true) ? $tab : 'all';
        $this->resetMessages();
        $this->resetPage();
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'typeFilter', 'channelFilter', 'statusFilter', 'recipientTypeFilter', 'fromDate', 'toDate'], true)) {
            $this->resetPage();
        }

        if ($property === 'recipientGroup') {
            $this->selectedRecipientIds = [];
            $this->individualRecipientId = '';
            $this->selectedDeviceId = '';
            $this->sendTargetApp = match ($this->recipientGroup) {
                'all_customers', 'selected_customers', 'individual_customer', 'anonymous_customers' => 'customer',
                'all_mistris', 'selected_mistris', 'individual_mistri', 'anonymous_partners' => 'partner',
                default => 'both',
            };
        }

        if ($property === 'sendTemplateId' && $this->sendTemplateId !== '') {
            $tpl = NotificationTemplate::query()->find((int) $this->sendTemplateId);
            if ($tpl) {
                $this->applyTemplateToSendForm($tpl);
            }
        }
    }

    public function useTemplate(int $id): void
    {
        $tpl = NotificationTemplate::query()->findOrFail($id);
        $this->applyTemplateToSendForm($tpl);
        $this->activeTab = 'send';
        $this->showPreview = false;
        $this->resetMessages();
    }

    protected function applyTemplateToSendForm(NotificationTemplate $tpl): void
    {
        $this->sendTemplateId = (string) $tpl->id;
        $this->sendTitle = $tpl->title;
        $this->sendMessage = $tpl->content;
        $this->sendChannel = $tpl->channel ?: 'in_app';
        $this->sendType = $tpl->notification_type ?: 'general';
        $this->sendActionUrl = (string) ($tpl->action_url ?? '');
        $this->sendTargetApp = $tpl->target_app ?: 'both';
        $this->sendImage = null;
        $this->sendExistingImagePath = $tpl->image_path;
    }

    public function removeSendImage(): void
    {
        $this->sendImage = null;
        $this->sendExistingImagePath = null;
    }

    public function removeTemplateImage(): void
    {
        $this->tplImage = null;
        $this->tplExistingImagePath = null;
    }

    public function previewSend(): void
    {
        $this->resetMessages();
        $this->validate([
            'sendTitle' => ['required', 'string', 'min:2', 'max:180'],
            'sendMessage' => ['required', 'string', 'min:2', 'max:2000'],
            'sendChannel' => ['required', 'in:'.implode(',', NotificationManagementService::CHANNELS)],
            'sendType' => ['required', 'in:'.implode(',', NotificationManagementService::TYPES)],
            'sendTargetApp' => ['required', 'in:customer,partner,both'],
            'sendActionUrl' => ['nullable', 'string', 'max:500'],
            'sendImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'scheduleMode' => ['required', 'in:now,later'],
            'scheduledFor' => ['required_if:scheduleMode,later', 'nullable', 'date'],
        ]);
        $this->showPreview = true;
    }

    public function sendNotification(NotificationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.send'), 403);

        $this->validate([
            'sendTitle' => ['required', 'string', 'min:2', 'max:180'],
            'sendMessage' => ['required', 'string', 'min:2', 'max:2000'],
            'sendChannel' => ['required', 'in:'.implode(',', NotificationManagementService::CHANNELS)],
            'sendType' => ['required', 'in:'.implode(',', NotificationManagementService::TYPES)],
            'sendTargetApp' => ['required', 'in:customer,partner,both'],
            'sendActionUrl' => ['nullable', 'string', 'max:500'],
            'sendImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'scheduleMode' => ['required', 'in:now,later'],
            'scheduledFor' => ['required_if:scheduleMode,later', 'nullable', 'date'],
        ]);

        try {
            $imagePath = $this->sendImage
                ? $this->sendImage->store('notifications/banners', 'public')
                : $this->sendExistingImagePath;

            $isDeviceAudience = in_array($this->recipientGroup, ['anonymous_customers', 'anonymous_partners', 'all_active_devices', 'specific_device'], true);

            if ($this->scheduleMode === 'later') {
                $scheduled = $service->scheduleNotification([
                    'title' => $this->sendTitle,
                    'message' => $this->sendMessage,
                    'channel' => $this->sendChannel,
                    'notification_type' => $this->sendType,
                    'template_id' => $this->sendTemplateId ?: null,
                    'image_path' => $imagePath,
                    'action_url' => $this->sendActionUrl ?: null,
                    'target_audience' => $this->recipientGroup,
                    'target_app' => $this->sendTargetApp,
                    'recipient_ids' => $isDeviceAudience ? null : $this->resolveTargetRecipientIds(),
                    'target_device_id' => $this->recipientGroup === 'specific_device' ? ($this->selectedDeviceId ?: null) : null,
                    'scheduled_for' => $this->scheduledFor,
                    'idempotency_key' => $this->idempotencyKey,
                ], auth()->user());

                $this->flashMessage = "Notification scheduled for {$scheduled->scheduled_for->timezone('Asia/Kolkata')->format('d M Y, h:i A')}.";
            } elseif ($isDeviceAudience) {
                $deviceIds = $this->resolveTargetDeviceIds();
                $logs = $service->sendToDevices($deviceIds, [
                    'title' => $this->sendTitle,
                    'message' => $this->sendMessage,
                    'channel' => $this->sendChannel,
                    'notification_type' => $this->sendType,
                    'template_id' => $this->sendTemplateId ?: null,
                    'image_path' => $imagePath,
                    'action_url' => $this->sendActionUrl ?: null,
                    'target_audience' => $this->recipientGroup,
                    'target_app' => $this->sendTargetApp,
                    'idempotency_key' => $this->idempotencyKey,
                ], auth()->user());

                $this->flashMessage = 'Dispatched notification across '.count($logs).' device delivery record(s).';
            } else {
                $ids = $this->resolveTargetRecipientIds();
                $logs = $service->sendToRecipients($ids, [
                    'title' => $this->sendTitle,
                    'message' => $this->sendMessage,
                    'channel' => $this->sendChannel,
                    'notification_type' => $this->sendType,
                    'template_id' => $this->sendTemplateId ?: null,
                    'image_path' => $imagePath,
                    'action_url' => $this->sendActionUrl ?: null,
                    'target_audience' => $this->recipientGroup,
                    'target_app' => $this->sendTargetApp,
                    'idempotency_key' => $this->idempotencyKey,
                ], auth()->user());

                $this->flashMessage = 'Dispatched notification across '.count($logs).' delivery record(s).';
            }

            $this->showPreview = false;
            $this->selectedRecipientIds = [];
            $this->individualRecipientId = '';
            $this->selectedDeviceId = '';
            $this->scheduleMode = 'now';
            $this->scheduledFor = '';
            $this->sendTitle = '';
            $this->sendMessage = '';
            $this->sendActionUrl = '';
            $this->sendImage = null;
            $this->sendExistingImagePath = null;
            $this->sendTemplateId = '';
            $this->idempotencyKey = Str::uuid()->toString();
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function cancelScheduled(int $id, NotificationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.send'), 403);

        try {
            $service->cancelScheduledNotification($id, auth()->user());
            $this->flashMessage = 'Scheduled notification cancelled.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function retryLog(int $logId, NotificationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.send'), 403);

        try {
            $log = NotificationDeliveryLog::query()->findOrFail($logId);
            $updated = $service->retryDeliveryLog($log, auth()->user());
            $this->flashMessage = "Retry processed (status: {$updated->status}).";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function inspectLog(int $logId): void
    {
        abort_unless(auth()->user()?->can('notifications.view'), 403);
        $this->selectedLog = NotificationDeliveryLog::query()
            ->with(['recipient:id,name', 'sender:id,name', 'template:id,key,title'])
            ->findOrFail($logId);
    }

    public function closeLog(): void
    {
        $this->selectedLog = null;
    }

    public function saveTemplate(NotificationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.templates.manage'), 403);

        $this->validate([
            'tplKey' => ['required', 'alpha_dash', 'max:80'],
            'tplTitle' => ['required', 'string', 'max:150'],
            'tplContent' => ['required', 'string', 'max:2000'],
            'tplChannel' => ['required', 'in:'.implode(',', NotificationManagementService::CHANNELS)],
            'tplNotificationType' => ['required', 'in:'.implode(',', NotificationManagementService::TYPES)],
            'tplTargetApp' => ['required', 'in:customer,partner,both'],
            'tplActionUrl' => ['nullable', 'string', 'max:500'],
            'tplImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        try {
            $tpl = $this->editingTemplateId ? NotificationTemplate::query()->findOrFail($this->editingTemplateId) : null;
            $tplImagePath = $this->tplImage
                ? $this->tplImage->store('notifications/templates', 'public')
                : $this->tplExistingImagePath;

            $saved = $service->saveTemplate([
                'key' => $this->tplKey,
                'title' => $this->tplTitle,
                'content' => $this->tplContent,
                'image_path' => $tplImagePath,
                'channel' => $this->tplChannel,
                'notification_type' => $this->tplNotificationType,
                'action_url' => $this->tplActionUrl ?: null,
                'target_app' => $this->tplTargetApp,
                'is_active' => $this->tplActive,
            ], auth()->user(), $tpl);

            $this->reset(['editingTemplateId', 'tplKey', 'tplTitle', 'tplContent', 'tplImage', 'tplExistingImagePath', 'tplActionUrl']);
            $this->tplChannel = 'in_app';
            $this->tplNotificationType = 'general';
            $this->tplTargetApp = 'both';
            $this->tplActive = true;
            $this->flashMessage = "Template '{$saved->key}' saved.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function editTemplate(int $id): void
    {
        $tpl = NotificationTemplate::query()->findOrFail($id);
        $this->editingTemplateId = $tpl->id;
        $this->tplKey = $tpl->key;
        $this->tplTitle = $tpl->title;
        $this->tplContent = $tpl->content;
        $this->tplImage = null;
        $this->tplExistingImagePath = $tpl->image_path;
        $this->tplChannel = $tpl->channel;
        $this->tplNotificationType = $tpl->notification_type ?: 'general';
        $this->tplActionUrl = (string) ($tpl->action_url ?? '');
        $this->tplTargetApp = $tpl->target_app ?: 'both';
        $this->tplActive = $tpl->is_active;
    }

    public function deleteTemplate(int $id, NotificationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.templates.manage'), 403);

        try {
            $tpl = NotificationTemplate::query()->findOrFail($id);
            $service->deleteTemplate($tpl, auth()->user());
            $this->flashMessage = 'Template deleted.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function saveSettings(NotificationManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.settings.manage'), 403);

        $service->updateEventSettings([
            'booking_created_in_app' => $this->bookingCreatedInApp,
            'booking_status_in_app' => $this->bookingStatusInApp,
            'payment_confirmed_in_app' => $this->paymentConfirmedInApp,
            'kyc_status_in_app' => $this->kycStatusInApp,
        ], auth()->user());

        $this->loadEventSettings($service);
        $this->flashMessage = 'Notification settings updated.';
    }

    public function saveFcmConfig(FirebaseFcmService $fcmService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.settings.manage'), 403);

        try {
            $json = $this->fcmServiceAccountJson;
            if ($this->fcmServiceAccountFile !== null) {
                $json = (string) file_get_contents($this->fcmServiceAccountFile->getRealPath());
            }

            $fcmService->saveConfiguration(
                projectId: $this->fcmProjectId,
                serviceAccountJson: $json,
                actor: auth()->user(),
                confirmReplace: $this->fcmConfirmReplace,
                isEnabled: $this->fcmEnabled,
            );

            $this->fcmServiceAccountFile = null;
            $this->fcmServiceAccountJson = '';
            $this->fcmConfirmReplace = false;
            $this->loadFcmState($fcmService);
            $this->flashMessage = 'Firebase Cloud Messaging configuration saved securely.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function toggleFcm(FirebaseFcmService $fcmService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.settings.manage'), 403);

        try {
            $updated = $fcmService->toggleEnabled(! $fcmService->isEnabled(), auth()->user());
            $this->loadFcmState($fcmService);
            $this->flashMessage = 'Firebase Push Notifications '.($updated->is_enabled ? 'enabled.' : 'disabled.');
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function testFcmConnection(FirebaseFcmService $fcmService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.settings.manage'), 403);

        try {
            $res = $fcmService->testConnection(auth()->user());
            if ($res['ok']) {
                $this->flashMessage = $res['message'];
            } else {
                $this->errorMessage = $res['message'];
            }
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function sendFcmTestNotification(PartnerBookingNotificationService $deliveryService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.send') || auth()->user()?->can('notifications.settings.manage'), 403);

        if ($this->fcmTestPartnerId === '') {
            $this->errorMessage = 'Select a Partner to send a test notification.';
            return;
        }

        $partner = User::query()->role('mistri')->findOrFail((int) $this->fcmTestPartnerId);
        $res = $deliveryService->sendTestNotification($partner, auth()->user());
        $this->flashMessage = $res['message'];
    }

    public function toggleDeviceStatus(int $deviceId): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.settings.manage'), 403);

        $device = UserDevice::query()->findOrFail($deviceId);
        $next = ! $device->is_active;
        $device->update([
            'is_active' => $next,
            'revoked_at' => $next ? null : now(),
            'revocation_reason' => $next ? null : 'Disabled by Admin',
        ]);

        $this->flashMessage = 'Partner device token '.($next ? 'enabled.' : 'disabled.');
    }

    public function removeDeviceToken(int $deviceId): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('notifications.settings.manage'), 403);

        UserDevice::query()->whereKey($deviceId)->delete();
        $this->flashMessage = 'Partner device token removed.';
    }

    protected function loadFcmState(FirebaseFcmService $fcmService): void
    {
        $status = $fcmService->getPublicStatus();
        $this->fcmEnabled = (bool) $status['is_enabled'];
        $this->fcmProjectId = (string) $status['project_id'];
    }

    /**
     * @return list<int>
     */
    protected function resolveTargetDeviceIds(): array
    {
        return match ($this->recipientGroup) {
            'anonymous_customers' => UserDevice::query()->whereNull('user_id')->where('app_type', 'customer')->where('is_active', true)->pluck('id')->all(),
            'anonymous_partners' => UserDevice::query()->whereNull('user_id')->where('app_type', 'partner')->where('is_active', true)->pluck('id')->all(),
            'all_active_devices' => UserDevice::query()->where('is_active', true)->pluck('id')->all(),
            'specific_device' => $this->selectedDeviceId !== '' ? [(int) $this->selectedDeviceId] : [],
            default => [],
        };
    }

    /**
     * @return list<int>
     */
    protected function resolveTargetRecipientIds(): array
    {
        return match ($this->recipientGroup) {
            'all_customers' => User::query()->role('customer')->pluck('id')->all(),
            'all_mistris' => User::query()->role('mistri')->pluck('id')->all(),
            'both_customers_and_mistris' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))->pluck('id')->all(),
            'all_users' => User::query()->pluck('id')->all(),
            'individual_customer', 'individual_mistri' => $this->individualRecipientId !== '' ? [(int) $this->individualRecipientId] : [],
            default => array_values(array_map('intval', $this->selectedRecipientIds)),
        };
    }

    protected function loadEventSettings(NotificationManagementService $service): void
    {
        $events = $service->getEventSettings();
        $this->bookingCreatedInApp = $events['booking_created_in_app'];
        $this->bookingStatusInApp = $events['booking_status_in_app'];
        $this->paymentConfirmedInApp = $events['payment_confirmed_in_app'];
        $this->kycStatusInApp = $events['kyc_status_in_app'];
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(NotificationManagementService $service, FirebaseFcmService $fcmService): View
    {
        return view('livewire.admin.notifications.index', [
            'logs' => $service->paginateDeliveryLogs([
                'search' => $this->search,
                'notification_type' => $this->typeFilter,
                'channel' => $this->channelFilter,
                'status' => $this->statusFilter,
                'recipient_type' => $this->recipientTypeFilter,
                'from_date' => $this->fromDate,
                'to_date' => $this->toDate,
            ]),
            'batchSummaries' => in_array($this->activeTab, ['all', 'logs'], true) ? $service->paginateBatchSummaries(8) : collect(),
            'scheduledNotifications' => in_array($this->activeTab, ['all', 'logs', 'send'], true)
                ? ScheduledNotification::query()->latest('id')->limit(20)->get()
                : collect(),
            'deviceStats' => $service->getDeviceStats(),
            'allDevicesList' => $this->activeTab === 'send'
                ? UserDevice::query()->with('user:id,name,phone')->where('is_active', true)->latest('id')->limit(100)->get()
                : collect(),
            'anonymousDevices' => $this->activeTab === 'fcm'
                ? UserDevice::query()->whereNull('user_id')->latest('id')->limit(50)->get()
                : collect(),
            'templates' => NotificationTemplate::query()->latest('id')->get(),
            'channels' => $service->getChannelAvailability(),
            'fcmStatus' => $fcmService->getPublicStatus(),
            'customerDevices' => $this->activeTab === 'fcm'
                ? UserDevice::query()
                    ->with('user:id,name,phone')
                    ->whereHas('user', fn ($q) => $q->role('customer'))
                    ->latest('id')
                    ->limit(50)
                    ->get()
                : collect(),
            'partnerDevices' => $this->activeTab === 'fcm'
                ? UserDevice::query()
                    ->with('user:id,name,phone')
                    ->whereHas('user', fn ($q) => $q->role('mistri'))
                    ->latest('id')
                    ->limit(50)
                    ->get()
                : collect(),
            'partnersList' => $this->activeTab === 'fcm'
                ? User::query()->role('mistri')->orderBy('name')->limit(100)->get(['id', 'name', 'phone'])
                : collect(),
            'customersList' => User::query()->role('customer')->orderBy('name')->limit(200)->get(['id', 'name', 'phone']),
            'mistrisList' => User::query()->role('mistri')->orderBy('name')->limit(200)->get(['id', 'name', 'phone']),
            'recipients' => User::query()
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))
                ->with('roles:id,name')
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'name', 'phone']),
        ]);
    }
}
