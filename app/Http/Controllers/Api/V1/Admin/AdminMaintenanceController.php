<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackupRecord;
use App\Services\Admin\MaintenanceBackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminMaintenanceController extends Controller
{
    public function health(MaintenanceBackupService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'System health retrieved.',
            'data' => $service->getSystemHealth(),
        ]);
    }

    public function storage(MaintenanceBackupService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Storage overview retrieved.',
            'data' => $service->getStorageOverview(),
        ]);
    }

    public function cleanupTemp(Request $request, MaintenanceBackupService $service): JsonResponse
    {
        $count = $service->cleanupTempFiles($request->user());

        return response()->json([
            'success' => true,
            'message' => "Cleaned {$count} temporary file(s).",
            'data' => ['deleted_count' => $count],
        ]);
    }

    public function backups(Request $request, MaintenanceBackupService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Backup history retrieved.',
            'data' => $service->paginateBackups($request->only(['type', 'status', 'search'])),
        ]);
    }

    public function createDatabaseBackup(Request $request, MaintenanceBackupService $service): JsonResponse
    {
        $record = $service->createDatabaseBackup($request->user(), 'manual');

        return response()->json([
            'success' => $record->status === 'successful',
            'message' => $record->status === 'successful' ? 'Database backup created & verified.' : 'Database backup failed.',
            'data' => $record,
        ], $record->status === 'successful' ? 201 : 500);
    }

    public function createFileBackup(Request $request, MaintenanceBackupService $service): JsonResponse
    {
        $record = $service->createFileBackup($request->user(), 'manual');

        return response()->json([
            'success' => $record->status === 'successful',
            'message' => $record->status === 'successful' ? 'File backup created & verified.' : 'File backup failed.',
            'data' => $record,
        ], $record->status === 'successful' ? 201 : 500);
    }

    public function verifyBackup(Request $request, int $backupId, MaintenanceBackupService $service): JsonResponse
    {
        $record = BackupRecord::query()->findOrFail($backupId);
        $verified = $service->verifyBackup($record, $request->user());

        return response()->json([
            'success' => $verified->is_verified,
            'message' => $verified->is_verified ? 'Backup integrity verified.' : 'Backup verification failed.',
            'data' => $verified,
        ]);
    }

    public function downloadBackup(Request $request, int $backupId, MaintenanceBackupService $service): StreamedResponse
    {
        $record = BackupRecord::query()->findOrFail($backupId);

        return $service->downloadBackup($record, $request->user());
    }

    public function deleteBackup(Request $request, int $backupId, MaintenanceBackupService $service): JsonResponse
    {
        $record = BackupRecord::query()->findOrFail($backupId);
        $service->deleteBackup($record, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Backup deleted.',
        ]);
    }

    public function restoreBackup(Request $request, int $backupId, MaintenanceBackupService $service): JsonResponse
    {
        $validated = $request->validate([
            'confirmation_phrase' => ['required', 'string'],
        ]);

        $record = BackupRecord::query()->findOrFail($backupId);
        $result = $service->initiateSafeRestore($record, $validated['confirmation_phrase'], $request->user());

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $result,
        ]);
    }

    public function schedule(MaintenanceBackupService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Backup schedule settings retrieved.',
            'data' => $service->getScheduleSettings(),
        ]);
    }

    public function updateSchedule(Request $request, MaintenanceBackupService $service): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'daily_db_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'weekly_files_day' => ['required', 'integer', 'min:0', 'max:6'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $service->saveScheduleSettings($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Backup schedule updated.',
            'data' => $service->getScheduleSettings(),
        ]);
    }

    public function maintenanceStatus(MaintenanceBackupService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Maintenance mode status retrieved.',
            'data' => $service->getMaintenanceSettings(),
        ]);
    }

    public function updateMaintenance(Request $request, MaintenanceBackupService $service): JsonResponse
    {
        $validated = $request->validate([
            'maintenance_mode' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
            'expected_return_at' => ['nullable', 'string', 'max:100'],
        ]);

        $service->saveMaintenanceSettings($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Maintenance mode updated.',
            'data' => $service->getMaintenanceSettings(),
        ]);
    }
}
