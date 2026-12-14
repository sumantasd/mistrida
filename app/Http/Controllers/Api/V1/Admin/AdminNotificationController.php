<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationDeliveryLog;
use App\Models\NotificationTemplate;
use App\Services\Admin\NotificationManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminNotificationController extends Controller
{
    public function index(Request $request, NotificationManagementService $service): JsonResponse
    {
        $logs = $service->paginateDeliveryLogs($request->only([
            'search', 'notification_type', 'channel', 'status', 'recipient_type', 'from_date', 'to_date',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Notification delivery logs retrieved.',
            'data' => $logs,
        ]);
    }

    public function show(int $logId): JsonResponse
    {
        $log = NotificationDeliveryLog::query()
            ->with(['recipient:id,name', 'sender:id,name', 'template:id,key,title'])
            ->findOrFail($logId);

        return response()->json([
            'success' => true,
            'message' => 'Notification details retrieved.',
            'data' => $log,
        ]);
    }

    public function send(Request $request, NotificationManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'recipient_ids' => ['required', 'array', 'min:1'],
            'recipient_ids.*' => ['integer', 'exists:users,id'],
            'title' => ['required', 'string', 'min:2', 'max:180'],
            'message' => ['required', 'string', 'min:2', 'max:2000'],
            'channel' => ['required', 'in:in_app,email,whatsapp,sms,push'],
            'notification_type' => ['required', 'in:general,booking_update,payment_update,kyc_update,promotional,system_alert'],
            'template_id' => ['nullable', 'integer', 'exists:notification_templates,id'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ]);

        $logs = $service->sendToRecipients($validated['recipient_ids'], $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Notification dispatch recorded.',
            'data' => $logs,
        ], 201);
    }

    public function retry(Request $request, int $logId, NotificationManagementService $service): JsonResponse
    {
        $log = NotificationDeliveryLog::query()->findOrFail($logId);
        $updated = $service->retryDeliveryLog($log, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Notification retry processed.',
            'data' => $updated,
        ]);
    }

    public function templates(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Notification templates retrieved.',
            'data' => NotificationTemplate::query()->latest('id')->paginate(20),
        ]);
    }

    public function storeTemplate(Request $request, NotificationManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'alpha_dash', 'max:80'],
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:2000'],
            'channel' => ['required', 'in:in_app,email,whatsapp,sms,push'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Notification template created.',
            'data' => $service->saveTemplate($validated, $request->user()),
        ], 201);
    }

    public function destroyTemplate(Request $request, int $templateId, NotificationManagementService $service): JsonResponse
    {
        $template = NotificationTemplate::query()->findOrFail($templateId);
        $service->deleteTemplate($template, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Notification template deleted.',
        ]);
    }

    public function settings(NotificationManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Notification settings retrieved.',
            'data' => [
                'channels' => $service->getChannelAvailability(),
                'events' => $service->getEventSettings(),
            ],
        ]);
    }

    public function updateSettings(Request $request, NotificationManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'booking_created_in_app' => ['required', 'boolean'],
            'booking_status_in_app' => ['required', 'boolean'],
            'payment_confirmed_in_app' => ['required', 'boolean'],
            'kyc_status_in_app' => ['required', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Notification settings updated.',
            'data' => $service->updateEventSettings($validated, $request->user()),
        ]);
    }
}
