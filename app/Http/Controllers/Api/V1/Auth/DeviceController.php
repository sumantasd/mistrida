<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Requests\Api\V1\Auth\StoreDeviceRequest;
use App\Http\Requests\Api\V1\Auth\UpdateDeviceRequest;
use App\Http\Resources\Api\V1\UserDeviceResource;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DeviceController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $devices = $user->devices()
            ->latest('last_active_at')
            ->latest('id')
            ->get();

        return $this->success(
            data: UserDeviceResource::collection($devices),
            message: 'Devices retrieved successfully.',
        );
    }

    public function store(StoreDeviceRequest $request, DeviceService $deviceService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $result = $deviceService->registerOrUpsert(
                user: $user,
                data: $request->safe()->only(['platform', 'device_id', 'fcm_token', 'device_name', 'app_version']),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (ConflictHttpException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return $this->success(
            data: new UserDeviceResource($result['device']),
            message: $result['created'] ? 'Device registered successfully.' : 'Device updated successfully.',
            status: $result['created'] ? 201 : 200,
        );
    }

    public function update(UpdateDeviceRequest $request, UserDevice $device, DeviceService $deviceService): JsonResponse
    {
        Gate::authorize('update', $device);

        try {
            $updated = $deviceService->updateDevice(
                device: $device,
                data: $request->safe()->only(['fcm_token', 'device_name', 'app_version', 'last_active_at']),
            );
        } catch (ConflictHttpException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return $this->success(
            data: new UserDeviceResource($updated),
            message: 'Device updated successfully.',
        );
    }

    public function destroy(UserDevice $device): JsonResponse
    {
        Gate::authorize('delete', $device);

        $device->delete();

        return $this->success(
            data: null,
            message: 'Device unregistered successfully.',
        );
    }

    public function destroyAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $deletedCount = $user->devices()->delete();

        return $this->success(
            data: ['deleted_count' => $deletedCount],
            message: 'All devices unregistered successfully.',
        );
    }
}
