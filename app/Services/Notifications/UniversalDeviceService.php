<?php

namespace App\Services\Notifications;

use App\Enums\DevicePlatform;
use App\Jobs\DispatchScheduledNotificationJob;
use App\Models\ScheduledNotification;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UniversalDeviceService
{
    public const APP_CUSTOMER = 'customer';
    public const APP_PARTNER = 'partner';

    /**
     * Register or update an anonymous device before login.
     * Never strips ownership from an already-authenticated active device.
     *
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, created: bool}
     */
    public function registerAnonymousDevice(array $data): array
    {
        $appType = $this->normalizeAppType((string) ($data['app_type'] ?? self::APP_CUSTOMER));
        $platform = DevicePlatform::from((string) $data['platform']);
        $token = trim((string) $data['fcm_token']);
        $tokenHash = hash('sha256', $token);
        $deviceId = isset($data['device_id']) && trim((string) $data['device_id']) !== ''
            ? trim((string) $data['device_id'])
            : null;

        return DB::transaction(function () use ($appType, $platform, $token, $tokenHash, $deviceId, $data): array {
            $existingByToken = UserDevice::query()
                ->where('fcm_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($existingByToken !== null) {
                if ($existingByToken->user_id !== null && $existingByToken->is_active) {
                    // Already linked to an authenticated user; update heartbeat only without leaking/removing ownership
                    $existingByToken->forceFill([
                        'app_version' => $data['app_version'] ?? $existingByToken->app_version,
                        'last_active_at' => now(),
                        'first_opened_at' => $existingByToken->first_opened_at ?? now(),
                    ])->save();

                    return ['device' => $existingByToken->fresh(), 'created' => false];
                }

                $existingByToken->forceFill([
                    'user_id' => null,
                    'app_type' => $appType,
                    'platform' => $platform,
                    'device_id' => $deviceId ?? $existingByToken->device_id,
                    'fcm_token' => $token,
                    'device_name' => $data['device_name'] ?? $existingByToken->device_name,
                    'app_version' => $data['app_version'] ?? $existingByToken->app_version,
                    'is_active' => true,
                    'last_active_at' => now(),
                    'first_opened_at' => $existingByToken->first_opened_at ?? now(),
                    'last_token_updated_at' => now(),
                    'revoked_at' => null,
                    'revocation_reason' => null,
                ])->save();

                return ['device' => $existingByToken->fresh(), 'created' => false];
            }

            if ($deviceId !== null) {
                $existingAnonymous = UserDevice::query()
                    ->whereNull('user_id')
                    ->where('app_type', $appType)
                    ->where('platform', $platform->value)
                    ->where('device_id', $deviceId)
                    ->lockForUpdate()
                    ->first();

                if ($existingAnonymous !== null) {
                    $existingAnonymous->forceFill([
                        'fcm_token' => $token,
                        'device_name' => $data['device_name'] ?? $existingAnonymous->device_name,
                        'app_version' => $data['app_version'] ?? $existingAnonymous->app_version,
                        'is_active' => true,
                        'last_active_at' => now(),
                        'first_opened_at' => $existingAnonymous->first_opened_at ?? now(),
                        'last_token_updated_at' => now(),
                        'revoked_at' => null,
                        'revocation_reason' => null,
                    ])->save();

                    return ['device' => $existingAnonymous->fresh(), 'created' => false];
                }
            }

            $device = UserDevice::query()->create([
                'user_id' => null,
                'app_type' => $appType,
                'platform' => $platform,
                'device_id' => $deviceId,
                'fcm_token' => $token,
                'device_name' => $data['device_name'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'is_active' => true,
                'last_active_at' => now(),
                'first_opened_at' => now(),
                'last_token_updated_at' => now(),
            ]);

            return ['device' => $device, 'created' => true];
        });
    }

    /**
     * Rotate an anonymous device's FCM token safely.
     *
     * @param  array<string, mixed>  $data
     */
    public function refreshAnonymousToken(array $data): UserDevice
    {
        $appType = $this->normalizeAppType((string) ($data['app_type'] ?? self::APP_CUSTOMER));
        $newToken = trim((string) $data['new_fcm_token']);
        $newHash = hash('sha256', $newToken);

        return DB::transaction(function () use ($appType, $newToken, $newHash, $data): UserDevice {
            $foreignActive = UserDevice::query()
                ->where('fcm_token_hash', $newHash)
                ->whereNotNull('user_id')
                ->where('is_active', true)
                ->exists();

            if ($foreignActive) {
                throw ValidationException::withMessages([
                    'new_fcm_token' => 'This token belongs to an active authenticated account.',
                ]);
            }

            $device = null;
            if (! empty($data['old_fcm_token'])) {
                $oldHash = hash('sha256', trim((string) $data['old_fcm_token']));
                $device = UserDevice::query()
                    ->whereNull('user_id')
                    ->where('fcm_token_hash', $oldHash)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $device && ! empty($data['device_id'])) {
                $device = UserDevice::query()
                    ->whereNull('user_id')
                    ->where('app_type', $appType)
                    ->where('device_id', trim((string) $data['device_id']))
                    ->lockForUpdate()
                    ->first();
            }

            if (! $device) {
                $device = UserDevice::query()->create([
                    'user_id' => null,
                    'app_type' => $appType,
                    'platform' => DevicePlatform::from((string) ($data['platform'] ?? 'android')),
                    'device_id' => ! empty($data['device_id']) ? trim((string) $data['device_id']) : null,
                    'fcm_token' => $newToken,
                    'is_active' => true,
                    'last_active_at' => now(),
                    'first_opened_at' => now(),
                    'last_token_updated_at' => now(),
                ]);

                return $device;
            }

            $device->forceFill([
                'fcm_token' => $newToken,
                'is_active' => true,
                'last_active_at' => now(),
                'last_token_updated_at' => now(),
                'revoked_at' => null,
                'revocation_reason' => null,
            ])->save();

            return $device->fresh();
        });
    }

    /**
     * Record explicit first-open event and schedule a single delayed Welcome notification
     * if this device has never been scheduled or welcomed before.
     *
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, scheduled: ?ScheduledNotification}
     */
    public function registerFirstOpen(array $data, int $delayMinutes = 25): array
    {
        $delayMinutes = max(1, min(1440, $delayMinutes));
        $reg = $this->registerAnonymousDevice($data);
        /** @var UserDevice $device */
        $device = $reg['device'];

        return DB::transaction(function () use ($device, $delayMinutes): array {
            $locked = UserDevice::query()->whereKey($device->id)->lockForUpdate()->firstOrFail();

            if ($locked->welcome_sent_at !== null || $locked->welcome_scheduled_at !== null) {
                return ['device' => $locked, 'scheduled' => null];
            }

            $isPartner = $locked->app_type === self::APP_PARTNER;
            $title = $isPartner ? 'Welcome to Mistri Da Partner!' : 'Welcome to Mistri Da!';
            $message = $isPartner
                ? 'Complete your profile and KYC to start receiving nearby service bookings.'
                : 'Discover verified electricians, plumbers, AC technicians, and home experts near you.';
            $actionUrl = $isPartner ? '/partner' : '/services';

            $scheduledFor = now()->addMinutes($delayMinutes);
            $idempotencyKey = "first-open-welcome:device:{$locked->id}";

            $scheduled = ScheduledNotification::query()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'title' => $title,
                    'message' => $message,
                    'notification_type' => 'general',
                    'action_url' => $actionUrl,
                    'channel' => 'push',
                    'target_audience' => 'specific_device',
                    'target_app' => $locked->app_type,
                    'target_device_id' => $locked->id,
                    'scheduled_for' => $scheduledFor,
                    'status' => 'pending',
                    'batch_key' => Str::uuid()->toString(),
                ]
            );

            $locked->forceFill([
                'first_opened_at' => $locked->first_opened_at ?? now(),
                'welcome_scheduled_at' => $scheduled->scheduled_for,
            ])->save();

            if ($scheduled->wasRecentlyCreated) {
                DispatchScheduledNotificationJob::dispatch($scheduled->id)->delay($scheduled->scheduled_for);
            }

            return ['device' => $locked->fresh(), 'scheduled' => $scheduled];
        });
    }

    /**
     * Link an anonymous device (or upsert an owned device) to an authenticated Customer or Partner.
     *
     * @param  array<string, mixed>  $data
     * @return array{device: UserDevice, created: bool}
     */
    public function linkToAuthenticatedUser(User $user, string $appType, array $data): array
    {
        $appType = $this->normalizeAppType($appType);
        $platform = DevicePlatform::from((string) $data['platform']);
        $token = trim((string) $data['fcm_token']);
        $tokenHash = hash('sha256', $token);
        $deviceId = isset($data['device_id']) && trim((string) $data['device_id']) !== ''
            ? trim((string) $data['device_id'])
            : null;
        $allowAccountSwitch = ! empty($data['allow_account_switch']);

        return DB::transaction(function () use ($user, $appType, $platform, $token, $tokenHash, $deviceId, $allowAccountSwitch, $data): array {
            $foreignActive = UserDevice::query()
                ->where('fcm_token_hash', $tokenHash)
                ->whereNotNull('user_id')
                ->where('user_id', '!=', $user->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($foreignActive !== null) {
                if (! $allowAccountSwitch) {
                    throw ValidationException::withMessages([
                        'fcm_token' => 'This device token is already registered to another account.',
                    ]);
                }

                // Account switching on same physical device: deactivate previous user's binding
                $foreignActive->forceFill([
                    'is_active' => false,
                    'revoked_at' => now(),
                    'revocation_reason' => 'Switched to another account on this device',
                ])->save();
            }

            // Clean up inactive foreign rows holding the same token hash
            UserDevice::query()
                ->where('fcm_token_hash', $tokenHash)
                ->where(function ($q) use ($user): void {
                    $q->where('user_id', '!=', $user->id)->where('is_active', false);
                })
                ->delete();

            // 1. Check existing anonymous device with the same token hash
            $device = UserDevice::query()
                ->whereNull('user_id')
                ->where('fcm_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            // 2. Or existing anonymous device with same device_id + platform + app_type
            if (! $device && $deviceId !== null) {
                $device = UserDevice::query()
                    ->whereNull('user_id')
                    ->where('app_type', $appType)
                    ->where('platform', $platform->value)
                    ->where('device_id', $deviceId)
                    ->lockForUpdate()
                    ->first();
            }

            // 3. Or existing device already owned by this user
            if (! $device && $deviceId !== null) {
                $device = UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('device_id', $deviceId)
                    ->where('platform', $platform->value)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $device) {
                $device = UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('fcm_token_hash', $tokenHash)
                    ->lockForUpdate()
                    ->first();
            }

            $created = false;
            if (! $device) {
                $created = true;
                $device = new UserDevice([
                    'user_id' => $user->id,
                    'app_type' => $appType,
                    'platform' => $platform,
                ]);
            }

            $device->fill([
                'user_id' => $user->id,
                'app_type' => $appType,
                'platform' => $platform,
                'device_id' => $deviceId ?? $device->device_id,
                'fcm_token' => $token,
                'device_name' => $data['device_name'] ?? $device->device_name,
                'app_version' => $data['app_version'] ?? $device->app_version,
                'is_active' => true,
                'last_active_at' => now(),
                'first_opened_at' => $device->first_opened_at ?? now(),
                'last_token_updated_at' => now(),
                'revoked_at' => null,
                'revocation_reason' => null,
            ]);
            $device->save();

            return ['device' => $device->fresh(), 'created' => $created];
        });
    }

    private function normalizeAppType(string $appType): string
    {
        return strtolower(trim($appType)) === self::APP_PARTNER
            ? self::APP_PARTNER
            : self::APP_CUSTOMER;
    }
}
