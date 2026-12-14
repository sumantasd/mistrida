<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Admin\NotificationManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserNotificationController extends Controller
{
    public function index(Request $request, NotificationManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Notifications retrieved.',
            'data' => $service->paginateForUser($request->user()),
        ]);
    }

    public function unreadCount(Request $request, NotificationManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Unread notification count retrieved.',
            'data' => [
                'unread_count' => $service->unreadCountForUser($request->user()),
            ],
        ]);
    }

    public function markAsRead(Request $request, string $notificationId, NotificationManagementService $service): JsonResponse
    {
        $service->markAsReadForUser($request->user(), $notificationId);

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read.',
        ]);
    }

    public function markAllAsRead(Request $request, NotificationManagementService $service): JsonResponse
    {
        $count = $service->markAllAsReadForUser($request->user());

        return response()->json([
            'success' => true,
            'message' => 'All unread notifications marked as read.',
            'data' => [
                'marked_count' => $count,
            ],
        ]);
    }
}
