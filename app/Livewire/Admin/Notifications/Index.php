<?php

namespace App\Livewire\Admin\Notifications;

use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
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
    public string $recipientGroup = 'selected';
    /** @var list<int|string> */
    public array $selectedRecipientIds = [];
    public string $sendTitle = '';
    public string $sendMessage = '';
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
    public string $tplChannel = 'in_app';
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

        if ($property === 'sendTemplateId' && $this->sendTemplateId !== '') {
            $tpl = NotificationTemplate::query()->find((int) $this->sendTemplateId);
            if ($tpl) {
                $this->sendTitle = $tpl->title;
                $this->sendMessage = $tpl->content;
                $this->sendChannel = $tpl->channel;
            }
        }
    }

    public function previewSend(): void
    {
        $this->resetMessages();
        $this->validate([
            'sendTitle' => ['required', 'string', 'min:2', 'max:180'],
            'sendMessage' => ['required', 'string', 'min:2', 'max:2000'],
            'sendChannel' => ['required', 'in:in_app,email,whatsapp,sms,push'],
            'sendType' => ['required', 'in:general,booking_update,payment_update,kyc_update,promotional,system_alert'],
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
            'sendChannel' => ['required', 'in:in_app,email,whatsapp,sms,push'],
            'sendType' => ['required', 'in:general,booking_update,payment_update,kyc_update,promotional,system_alert'],
        ]);

        try {
            $ids = $this->resolveTargetRecipientIds();
            $logs = $service->sendToRecipients($ids, [
                'title' => $this->sendTitle,
                'message' => $this->sendMessage,
                'channel' => $this->sendChannel,
                'notification_type' => $this->sendType,
                'template_id' => $this->sendTemplateId ?: null,
                'idempotency_key' => $this->idempotencyKey,
            ], auth()->user());

            $this->showPreview = false;
            $this->selectedRecipientIds = [];
            $this->sendTitle = '';
            $this->sendMessage = '';
            $this->idempotencyKey = Str::uuid()->toString();
            $this->flashMessage = 'Dispatched notification to '.count($logs).' recipient(s).';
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
            'tplChannel' => ['required', 'in:in_app,email,whatsapp,sms,push'],
        ]);

        try {
            $tpl = $this->editingTemplateId ? NotificationTemplate::query()->findOrFail($this->editingTemplateId) : null;
            $saved = $service->saveTemplate([
                'key' => $this->tplKey,
                'title' => $this->tplTitle,
                'content' => $this->tplContent,
                'channel' => $this->tplChannel,
                'is_active' => $this->tplActive,
            ], auth()->user(), $tpl);

            $this->reset(['editingTemplateId', 'tplKey', 'tplTitle', 'tplContent']);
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
        $this->tplChannel = $tpl->channel;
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
    protected function resolveTargetRecipientIds(): array
    {
        if ($this->recipientGroup === 'all_customers') {
            return User::query()->role('customer')->pluck('id')->all();
        }
        if ($this->recipientGroup === 'all_mistris') {
            return User::query()->role('mistri')->pluck('id')->all();
        }

        return array_values(array_map('intval', $this->selectedRecipientIds));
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
            'templates' => NotificationTemplate::query()->latest('id')->get(),
            'channels' => $service->getChannelAvailability(),
            'fcmStatus' => $fcmService->getPublicStatus(),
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
            'recipients' => User::query()
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'mistri']))
                ->with('roles:id,name')
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name']),
        ]);
    }
}
