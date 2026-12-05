<?php

namespace App\Services\Auth;

use App\Enums\AuthAuditStatus;
use App\Enums\DevicePlatform;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DeviceService
{
    public function __construct(
        private readonly AuthAuditService $audit,
    ) {}

    /**
     * Register or safely upsert a device for the authenticated user.
     *
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, created: bool}
     */
    public function registerOrUpsert(
        User $user,
        array $data,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $platform = $data['platform'] instanceof DevicePlatform
            ? $data['platform']
            : DevicePlatform::from((string) $data['platform']);

        $fcmToken = filled($data['fcm_token'] ?? null) ? (string) $data['fcm_token'] : null;
        $tokenHash = $fcmToken !== null ? hash('sha256', $fcmToken) : null;
        $deviceId = filled($data['device_id'] ?? null) ? (string) $data['device_id'] : null;

        try {
            return $this->attemptRegisterOrUpsert($user, $platform, $deviceId, $fcmToken, $tokenHash, $data, $ipAddress, $userAgent);
        } catch (QueryException $e) {
            if ($this->isFcmTokenHashUniqueViolation($e)) {
                return $this->recoverFromTokenHashCollision($user, $platform, $deviceId, $tokenHash, $data);
            }

            if ($this->isDevicePlatformUniqueViolation($e) && $deviceId !== null) {
                return $this->recoverFromDevicePlatformCollision($user, $platform, $deviceId, $fcmToken, $tokenHash, $data);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, created: bool}
     */
    private function attemptRegisterOrUpsert(
        User $user,
        DevicePlatform $platform,
        ?string $deviceId,
        ?string $fcmToken,
        ?string $tokenHash,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
    ): array {
        return DB::transaction(function () use ($user, $platform, $deviceId, $fcmToken, $tokenHash, $data, $ipAddress, $userAgent) {
            if ($tokenHash !== null) {
                $existingByToken = UserDevice::query()
                    ->where('fcm_token_hash', $tokenHash)
                    ->lockForUpdate()
                    ->first();

                if ($existingByToken !== null) {
                    if ($existingByToken->user_id !== $user->id) {
                        throw new ConflictHttpException('This device token is already registered to another account.');
                    }

                    $existingByToken->forceFill([
                        'platform' => $platform,
                        'device_id' => $deviceId ?? $existingByToken->device_id,
                        'device_name' => $data['device_name'] ?? $existingByToken->device_name,
                        'app_version' => $data['app_version'] ?? $existingByToken->app_version,
                        'last_active_at' => now(),
                    ])->save();

                    return [
                        'device' => $existingByToken->fresh(),
                        'created' => false,
                    ];
                }
            }

            if ($deviceId !== null) {
                $existingByDevice = UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('device_id', $deviceId)
                    ->where('platform', $platform->value)
                    ->lockForUpdate()
                    ->first();

                if ($existingByDevice !== null) {
                    $existingByDevice->forceFill([
                        'fcm_token' => array_key_exists('fcm_token', $data) ? $fcmToken : $existingByDevice->fcm_token,
                        'device_name' => $data['device_name'] ?? $existingByDevice->device_name,
                        'app_version' => $data['app_version'] ?? $existingByDevice->app_version,
                        'last_active_at' => now(),
                    ])->save();

                    return [
                        'device' => $existingByDevice->fresh(),
                        'created' => false,
                    ];
                }
            }

            $device = $this->createDeviceRecord($user, $platform, $deviceId, $fcmToken, $data);

            $this->audit->record(
                event: 'device_registered',
                authMethod: 'sanctum',
                status: AuthAuditStatus::Success,
                identifier: $user->phone ?? $user->email,
                userId: $user->id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                meta: ['platform' => $platform->value, 'has_fcm_token' => $fcmToken !== null],
            );

            return [
                'device' => $device->fresh(),
                'created' => true,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function createDeviceRecord(
        User $user,
        DevicePlatform $platform,
        ?string $deviceId,
        ?string $fcmToken,
        array $data,
    ): UserDevice {
        return UserDevice::create([
            'user_id' => $user->id,
            'platform' => $platform,
            'device_id' => $deviceId,
            'fcm_token' => $fcmToken,
            'device_name' => $data['device_name'] ?? null,
            'app_version' => $data['app_version'] ?? null,
            'last_active_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, created: bool}
     */
    private function recoverFromTokenHashCollision(
        User $user,
        DevicePlatform $platform,
        ?string $deviceId,
        ?string $tokenHash,
        array $data,
    ): array {
        if ($tokenHash === null) {
            throw new ConflictHttpException('This device token is already registered.');
        }

        return DB::transaction(function () use ($user, $platform, $deviceId, $tokenHash, $data) {
            $winning = UserDevice::query()
                ->where('fcm_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($winning === null || $winning->user_id !== $user->id) {
                throw new ConflictHttpException('This device token is already registered to another account.');
            }

            $winning->forceFill([
                'platform' => $platform,
                'device_id' => $deviceId ?? $winning->device_id,
                'device_name' => $data['device_name'] ?? $winning->device_name,
                'app_version' => $data['app_version'] ?? $winning->app_version,
                'last_active_at' => now(),
            ])->save();

            return [
                'device' => $winning->fresh(),
                'created' => false,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, created: bool}
     */
    private function recoverFromDevicePlatformCollision(
        User $user,
        DevicePlatform $platform,
        string $deviceId,
        ?string $fcmToken,
        ?string $tokenHash,
        array $data,
    ): array {
        try {
            return DB::transaction(function () use ($user, $platform, $deviceId, $fcmToken, $tokenHash, $data) {
                if ($tokenHash !== null) {
                    $tokenOwner = UserDevice::query()
                        ->where('fcm_token_hash', $tokenHash)
                        ->lockForUpdate()
                        ->first();

                    if ($tokenOwner !== null && $tokenOwner->user_id !== $user->id) {
                        throw new ConflictHttpException('This device token is already registered to another account.');
                    }
                }

                $winning = UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('device_id', $deviceId)
                    ->where('platform', $platform->value)
                    ->lockForUpdate()
                    ->first();

                if ($winning === null) {
                    throw new ConflictHttpException('Device registration conflict. Please try again.');
                }

                $winning->forceFill([
                    'fcm_token' => array_key_exists('fcm_token', $data) ? $fcmToken : $winning->fcm_token,
                    'device_name' => $data['device_name'] ?? $winning->device_name,
                    'app_version' => $data['app_version'] ?? $winning->app_version,
                    'last_active_at' => now(),
                ])->save();

                return [
                    'device' => $winning->fresh(),
                    'created' => false,
                ];
            });
        } catch (QueryException $e) {
            if ($this->isFcmTokenHashUniqueViolation($e)) {
                throw new ConflictHttpException('This device token is already registered.');
            }

            throw $e;
        }
    }

    /**
     * Update an owned device's permitted fields safely.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDevice(UserDevice $device, array $data): UserDevice
    {
        try {
            return DB::transaction(function () use ($device, $data) {
                $locked = UserDevice::query()
                    ->whereKey($device->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (array_key_exists('fcm_token', $data) && filled($data['fcm_token'])) {
                    $tokenHash = hash('sha256', (string) $data['fcm_token']);
                    $conflict = UserDevice::query()
                        ->where('fcm_token_hash', $tokenHash)
                        ->whereKeyNot($locked->id)
                        ->lockForUpdate()
                        ->first();

                    if ($conflict !== null) {
                        $message = $conflict->user_id !== $locked->user_id
                            ? 'This device token is already registered to another account.'
                            : 'This device token is already registered on another device.';

                        throw new ConflictHttpException($message);
                    }
                }

                $updates = [
                    'last_active_at' => $data['last_active_at'] ?? now(),
                ];

                if (array_key_exists('fcm_token', $data)) {
                    $updates['fcm_token'] = filled($data['fcm_token']) ? (string) $data['fcm_token'] : null;
                }
                if (array_key_exists('device_name', $data)) {
                    $updates['device_name'] = $data['device_name'];
                }
                if (array_key_exists('app_version', $data)) {
                    $updates['app_version'] = $data['app_version'];
                }

                $locked->forceFill($updates)->save();

                return $locked->fresh();
            });
        } catch (QueryException $e) {
            if ($this->isFcmTokenHashUniqueViolation($e)) {
                throw new ConflictHttpException('This device token is already registered.');
            }

            throw $e;
        }
    }

    private function isFcmTokenHashUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();

        return (string) $sqlState === '23000'
            && str_contains(mb_strtolower($e->getMessage()), 'fcm_token_hash');
    }

    private function isDevicePlatformUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();
        $message = mb_strtolower($e->getMessage());

        return (string) $sqlState === '23000'
            && (
                str_contains($message, 'user_devices_user_device_platform_unique')
                || (str_contains($message, 'user_devices.user_id') && str_contains($message, 'user_devices.device_id'))
            );
    }
}
