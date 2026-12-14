<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AuthAuditLog;
use App\Services\Admin\AuditLogQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAuditLogController extends Controller
{
    public function activityLogs(Request $request, AuditLogQueryService $service): JsonResponse
    {
        $paginator = $service->paginateActivityLogs($request->only([
            'search', 'actor_id', 'module', 'action', 'from_date', 'to_date',
        ]));

        $paginator->through(fn (ActivityLog $log) => $service->formatActivityLog($log));

        return response()->json([
            'success' => true,
            'message' => 'Admin activity logs retrieved.',
            'data' => $paginator,
        ]);
    }

    public function showActivityLog(int $id, AuditLogQueryService $service): JsonResponse
    {
        $log = ActivityLog::query()->with('actor:id,name')->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Admin activity log retrieved.',
            'data' => $service->formatActivityLog($log),
        ]);
    }

    public function authLogs(Request $request, AuditLogQueryService $service): JsonResponse
    {
        $paginator = $service->paginateAuthLogs($request->only([
            'search', 'user_id', 'event', 'status', 'ip_address', 'from_date', 'to_date',
        ]));

        $paginator->through(fn (AuthAuditLog $log) => $service->formatAuthLog($log));

        return response()->json([
            'success' => true,
            'message' => 'Authentication and security logs retrieved.',
            'data' => $paginator,
        ]);
    }

    public function showAuthLog(int $id, AuditLogQueryService $service): JsonResponse
    {
        $log = AuthAuditLog::query()->with('user:id,name')->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Authentication log retrieved.',
            'data' => $service->formatAuthLog($log),
        ]);
    }
}
