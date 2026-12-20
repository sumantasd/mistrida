<?php

namespace App\Http\Controllers\Api\V1\Mistri;

use App\Enums\DevicePlatform;
use App\Http\Controllers\Controller;
use App\Models\UserDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MistriDeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'platform' => ['required', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'device_id' => ['nullable', 'string', 'max:150'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ]);

        $partner = $request->user();
        $token = trim((string) $validated['fcm_token']);
        $tokenHash = hash('sha256', $token);

        $foreignActive = UserDevice::query()
            ->where('fcm_token_hash', $tokenHash)
            ->where('user_id', '!=', $partner->id)
            ->where('is_active', true)
            ->exists();

        if ($foreignActive) {
            return response()->json([
                'success' => false,
                'message' => 'This device token is already registered to another partner account.',
            ], 422);
        }

        // Remove any inactive foreign rows holding the same token hash before upsert
        UserDevice::query()
            ->where('fcm_token_hash', $tokenHash)
            ->where('user_id', '!=', $partner->id)
            ->where('is_active', false)
            ->delete();

        $deviceId = isset($validated['device_id']) && trim((string) $validated['device_id']) !== ''
            ? trim((string) $validated['device_id'])
            : null;

        $device = null;
        if ($deviceId !== null) {
            $device = UserDevice::query()
                ->where('user_id', $partner->id)
                ->where('device_id', $deviceId)
                ->where('platform', $validated['platform'])
                ->first();
        }

        if (! $device) {
            $device = UserDevice::query()
                ->where('user_id', $partner->id)
                ->where('fcm_token_hash', $tokenHash)
                ->first();
        }

        $now = now();
        if ($device) {
            $device->update([
                'platform' => $validated['platform'],
                'device_id' => $deviceId ?? $device->device_id,
                'fcm_token' => $token,
                'device_name' => $validated['device_name'] ?? $device->device_name,
                'app_version' => $validated['app_version'] ?? $device->app_version,
                'is_active' => true,
                'revoked_at' => null,
                'revocation_reason' => null,
                'last_active_at' => $now,
                'last_token_updated_at' => $now,
            ]);
        } else {
            $device = UserDevice::query()->create([
                'user_id' => $partner->id,
                'platform' => $validated['platform'],
                'device_id' => $deviceId,
                'fcm_token' => $token,
                'device_name' => $validated['device_name'] ?? null,
                'app_version' => $validated['app_version'] ?? null,
                'is_active' => true,
                'last_active_at' => $now,
                'last_token_updated_at' => $now,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Device token registered.',
            'data' => [
                'id' => $device->id,
                'platform' => $device->platform?->value,
                'device_id' => $device->device_id,
                'device_name' => $device->device_name,
                'app_version' => $device->app_version,
                'is_active' => (bool) $device->is_active,
                'last_token_updated_at' => $device->last_token_updated_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function refresh(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_fcm_token' => ['nullable', 'string', 'min:16', 'max:4096'],
            'new_fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'platform' => ['nullable', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'device_id' => ['nullable', 'string', 'max:150'],
        ]);

        $partner = $request->user();
        $newToken = trim((string) $validated['new_fcm_token']);
        $newHash = hash('sha256', $newToken);

        $foreignActive = UserDevice::query()
            ->where('fcm_token_hash', $newHash)
            ->where('user_id', '!=', $partner->id)
            ->where('is_active', true)
            ->exists();

        if ($foreignActive) {
            return response()->json([
                'success' => false,
                'message' => 'This device token is already registered to another partner account.',
            ], 422);
        }

        $device = null;
        if (! empty($validated['old_fcm_token'])) {
            $oldHash = hash('sha256', trim((string) $validated['old_fcm_token']));
            $device = UserDevice::query()
                ->where('user_id', $partner->id)
                ->where('fcm_token_hash', $oldHash)
                ->first();
        }

        if (! $device && ! empty($validated['device_id'])) {
            $device = UserDevice::query()
                ->where('user_id', $partner->id)
                ->where('device_id', trim((string) $validated['device_id']))
                ->first();
        }

        $now = now();
        if ($device) {
            $device->update([
                'fcm_token' => $newToken,
                'is_active' => true,
                'revoked_at' => null,
                'revocation_reason' => null,
                'last_active_at' => $now,
                'last_token_updated_at' => $now,
            ]);
        } else {
            $device = UserDevice::query()->create([
                'user_id' => $partner->id,
                'platform' => $validated['platform'] ?? DevicePlatform::Android->value,
                'device_id' => $validated['device_id'] ?? null,
                'fcm_token' => $newToken,
                'is_active' => true,
                'last_active_at' => $now,
                'last_token_updated_at' => $now,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Device token rotated.',
            'data' => [
                'id' => $device->id,
                'platform' => $device->platform?->value,
                'device_id' => $device->device_id,
                'is_active' => (bool) $device->is_active,
                'last_token_updated_at' => $device->last_token_updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['nullable', 'string', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:150'],
        ]);

        if (empty($validated['fcm_token']) && empty($validated['device_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Provide fcm_token or device_id to remove.',
            ], 422);
        }

        $partner = $request->user();
        $query = UserDevice::query()->where('user_id', $partner->id);

        if (! empty($validated['fcm_token'])) {
            $query->where('fcm_token_hash', hash('sha256', trim((string) $validated['fcm_token'])));
        } else {
            $query->where('device_id', trim((string) $validated['device_id']));
        }

        $updated = $query->update([
            'is_active' => false,
            'revoked_at' => now(),
            'revocation_reason' => 'Removed by partner on logout',
        ]);

        return response()->json([
            'success' => true,
            'message' => $updated > 0 ? 'Device token deactivated.' : 'No matching device found.',
        ]);
    }
}
