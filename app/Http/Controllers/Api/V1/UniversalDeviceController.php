<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DevicePlatform;
use App\Http\Resources\Api\V1\UserDeviceResource;
use App\Services\Notifications\UniversalDeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UniversalDeviceController extends BaseApiController
{
    public function registerAnonymous(Request $request, UniversalDeviceService $service): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'platform' => ['required', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'app_type' => ['required', 'string', Rule::in(['customer', 'partner'])],
            'device_id' => ['nullable', 'string', 'max:150'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ]);

        $res = $service->registerAnonymousDevice($validated);

        return $this->success(
            data: new UserDeviceResource($res['device']),
            message: $res['created'] ? 'Anonymous device registered.' : 'Anonymous device updated.',
            status: $res['created'] ? 201 : 200,
        );
    }

    public function refreshAnonymous(Request $request, UniversalDeviceService $service): JsonResponse
    {
        $validated = $request->validate([
            'old_fcm_token' => ['nullable', 'string', 'min:16', 'max:4096'],
            'new_fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'app_type' => ['required', 'string', Rule::in(['customer', 'partner'])],
            'platform' => ['nullable', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'device_id' => ['nullable', 'string', 'max:150'],
        ]);

        $device = $service->refreshAnonymousToken($validated);

        return $this->success(
            data: new UserDeviceResource($device),
            message: 'Anonymous device token refreshed.',
        );
    }

    public function firstOpen(Request $request, UniversalDeviceService $service): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'min:16', 'max:4096'],
            'platform' => ['required', 'string', Rule::in(array_column(DevicePlatform::cases(), 'value'))],
            'app_type' => ['required', 'string', Rule::in(['customer', 'partner'])],
            'device_id' => ['nullable', 'string', 'max:150'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'delay_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ]);

        $res = $service->registerFirstOpen(
            $validated,
            (int) ($validated['delay_minutes'] ?? 25)
        );

        return $this->success(
            data: [
                'device' => new UserDeviceResource($res['device']),
                'welcome_scheduled' => $res['scheduled'] !== null,
                'welcome_scheduled_for' => $res['scheduled']?->scheduled_for?->toIso8601String(),
            ],
            message: $res['scheduled']
                ? 'First-open recorded and delayed welcome notification scheduled.'
                : 'Device recorded; welcome notification already scheduled or delivered.',
            status: 200,
        );
    }
}
