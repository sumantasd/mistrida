<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\DevicePlatform;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Resources\Api\V1\UserDeviceResource;
use App\Models\UserDevice;
use App\Services\Notifications\UniversalDeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerDeviceTokenController extends BaseApiController
{
    public function store(Request $request, UniversalDeviceService $universalDeviceService): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'platform' => ['required', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'device_id' => ['nullable', 'string', 'max:150'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'allow_account_switch' => ['nullable', 'boolean'],
        ]);

        try {
            $res = $universalDeviceService->linkToAuthenticatedUser(
                $request->user(),
                UniversalDeviceService::APP_CUSTOMER,
                $validated
            );
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?? $e->getMessage();

            return $this->error($msg, 422);
        }

        return $this->success(
            data: new UserDeviceResource($res['device']),
            message: $res['created'] ? 'Customer device token registered.' : 'Customer device token updated.',
            status: $res['created'] ? 201 : 200,
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_fcm_token' => ['nullable', 'string', 'min:16', 'max:4096'],
            'new_fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'platform' => ['nullable', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'device_id' => ['nullable', 'string', 'max:150'],
        ]);

        $customer = $request->user();
        $newToken = trim((string) $validated['new_fcm_token']);
        $newHash = hash('sha256', $newToken);

        $foreignActive = UserDevice::query()
            ->where('fcm_token_hash', $newHash)
            ->where('user_id', '!=', $customer->id)
            ->where('is_active', true)
            ->exists();

        if ($foreignActive) {
            return $this->error('This device token is already registered to another account.', 422);
        }

        $device = null;
        if (! empty($validated['old_fcm_token'])) {
            $oldHash = hash('sha256', trim((string) $validated['old_fcm_token']));
            $device = UserDevice::query()
                ->where('user_id', $customer->id)
                ->where('fcm_token_hash', $oldHash)
                ->first();
        }

        if (! $device && ! empty($validated['device_id'])) {
            $device = UserDevice::query()
                ->where('user_id', $customer->id)
                ->where('device_id', trim((string) $validated['device_id']))
                ->first();
        }

        if (! $device) {
            $device = new UserDevice([
                'user_id' => $customer->id,
                'platform' => $validated['platform'] ?? DevicePlatform::Android->value,
                'device_id' => $validated['device_id'] ?? null,
            ]);
        }

        $device->fill([
            'fcm_token' => $newToken,
            'is_active' => true,
            'last_active_at' => now(),
            'last_token_updated_at' => now(),
            'revoked_at' => null,
            'revocation_reason' => null,
        ]);
        $device->save();

        return $this->success(
            data: new UserDeviceResource($device),
            message: 'Customer device token refreshed.',
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['nullable', 'string', 'min:16', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:150'],
        ]);

        if (empty($validated['fcm_token']) && empty($validated['device_id'])) {
            return $this->error('Either fcm_token or device_id is required.', 422);
        }

        $customer = $request->user();
        $query = UserDevice::query()->where('user_id', $customer->id);

        if (! empty($validated['fcm_token'])) {
            $query->where('fcm_token_hash', hash('sha256', trim((string) $validated['fcm_token'])));
        } else {
            $query->where('device_id', trim((string) $validated['device_id']));
        }

        $updated = $query->update([
            'is_active' => false,
            'revoked_at' => now(),
            'revocation_reason' => 'Customer logout / unregistered',
        ]);

        return $this->success(
            data: ['unregistered_count' => $updated],
            message: 'Customer device token unregistered.',
        );
    }
}
