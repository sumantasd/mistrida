<?php

namespace Tests\Feature;

use App\Enums\DevicePlatform;
use App\Models\AuthAuditLog;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\AuthAuditService;
use App\Services\Auth\DeviceService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DeviceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createCustomerWithToken(string $phone = '+919866660001'): array
    {
        $user = User::create(['name' => 'Device Customer', 'phone' => $phone]);
        $user->assignRole('customer');
        CustomerProfile::create(['user_id' => $user->id]);

        return [$user, $user->createToken('flutter-customer', ['customer'])->plainTextToken];
    }

    private function createMistriWithToken(string $phone = '+919866660002'): array
    {
        $user = User::create(['name' => 'Device Mistri', 'phone' => $phone]);
        $user->assignRole('mistri');
        MistriProfile::create(['user_id' => $user->id, 'provider_code' => 'MST-DEV00001']);

        return [$user, $user->createToken('flutter-mistri', ['mistri'])->plainTextToken];
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/auth/devices')->assertUnauthorized();
        $this->postJson('/api/v1/auth/devices', ['platform' => 'android'])->assertUnauthorized();
        $this->deleteJson('/api/v1/auth/devices')->assertUnauthorized();
    }

    public function test_customer_and_mistri_can_register_and_list_devices_without_exposing_raw_tokens(): void
    {
        Log::spy();
        [$customer, $customerToken] = $this->createCustomerWithToken();
        [$mistri, $mistriToken] = $this->createMistriWithToken();

        $fakeCustomerFcm = 'fake_fcm_customer_token_'.str_repeat('a', 20);
        $fakeMistriFcm = 'fake_fcm_mistri_token_'.str_repeat('b', 20);

        $cResp = $this->withToken($customerToken)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'device_id' => 'pixel-8-001',
            'fcm_token' => $fakeCustomerFcm,
            'device_name' => 'Pixel 8',
            'app_version' => '1.0.0',
        ]);

        $cResp->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonPath('data.has_fcm_token', true)
            ->assertJsonMissingPath('data.fcm_token')
            ->assertJsonMissingPath('data.fcm_token_hash');

        $this->assertStringNotContainsString($fakeCustomerFcm, $cResp->getContent());

        $this->app['auth']->forgetGuards();

        $mResp = $this->withToken($mistriToken)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'device_id' => 'moto-g-001',
            'fcm_token' => $fakeMistriFcm,
            'device_name' => 'Moto G',
            'app_version' => '1.0.0',
        ]);

        $mResp->assertStatus(201)
            ->assertJsonPath('data.has_fcm_token', true);

        $this->app['auth']->forgetGuards();

        $listResp = $this->withToken($customerToken)->getJson('/api/v1/auth/devices');
        $listResp->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.device_id', 'pixel-8-001')
            ->assertJsonPath('data.0.has_fcm_token', true);

        $this->assertStringNotContainsString($fakeCustomerFcm, $listResp->getContent());
        $this->assertStringNotContainsString(hash('sha256', $fakeCustomerFcm), $listResp->getContent());

        $auditJson = AuthAuditLog::all()->toJson();
        $this->assertStringNotContainsString($fakeCustomerFcm, $auditJson);
        $this->assertStringNotContainsString($fakeMistriFcm, $auditJson);
        Log::shouldNotHaveReceived('info');
    }

    public function test_same_user_repeated_token_and_device_id_upsert_without_duplicating(): void
    {
        [$customer, $token] = $this->createCustomerWithToken();
        $fakeFcm = 'fake_fcm_upsert_token_'.str_repeat('c', 20);

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'device_id' => 'dev-100',
            'fcm_token' => $fakeFcm,
            'device_name' => 'Old Name',
            'app_version' => '1.0.0',
        ])->assertStatus(201);

        // Repeat same FCM token with updated metadata
        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'fcm_token' => $fakeFcm,
            'device_name' => 'New Name',
            'app_version' => '1.1.0',
        ])->assertOk()
            ->assertJsonPath('data.device_name', 'New Name')
            ->assertJsonPath('data.app_version', '1.1.0');

        $this->assertDatabaseCount('user_devices', 1);

        // Upsert by device_id + platform with a rotated FCM token
        $rotatedFcm = 'fake_fcm_rotated_token_'.str_repeat('d', 20);
        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'device_id' => 'dev-100',
            'fcm_token' => $rotatedFcm,
            'app_version' => '1.2.0',
        ])->assertOk()
            ->assertJsonPath('data.app_version', '1.2.0');

        $this->assertDatabaseCount('user_devices', 1);
        $this->assertSame(
            hash('sha256', $rotatedFcm),
            UserDevice::firstOrFail()->fcm_token_hash
        );
    }

    public function test_patch_updates_fcm_token_and_cross_user_patch_or_delete_is_denied(): void
    {
        [$customer, $customerToken] = $this->createCustomerWithToken();
        [$otherUser, $otherToken] = $this->createMistriWithToken();

        $device = UserDevice::create([
            'user_id' => $customer->id,
            'platform' => 'android',
            'device_name' => 'Customer Phone',
            'fcm_token' => 'fake_fcm_initial_token_'.str_repeat('e', 20),
        ]);

        $newFcm = 'fake_fcm_patched_token_'.str_repeat('f', 20);
        $patchResp = $this->withToken($customerToken)->patchJson("/api/v1/auth/devices/{$device->id}", [
            'fcm_token' => $newFcm,
            'device_name' => 'Updated Phone',
            'app_version' => '2.0.0',
        ]);

        $patchResp->assertOk()
            ->assertJsonPath('data.device_name', 'Updated Phone')
            ->assertJsonPath('data.has_fcm_token', true);
        $this->assertStringNotContainsString($newFcm, $patchResp->getContent());
        $this->assertSame(hash('sha256', $newFcm), $device->fresh()->fcm_token_hash);

        $this->app['auth']->forgetGuards();

        // Cross-user PATCH & DELETE denied
        $this->withToken($otherToken)->patchJson("/api/v1/auth/devices/{$device->id}", [
            'device_name' => 'Hijacked',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->withToken($otherToken)->deleteJson("/api/v1/auth/devices/{$device->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('user_devices', ['id' => $device->id, 'user_id' => $customer->id]);
    }

    public function test_unregister_one_and_unregister_all_devices(): void
    {
        [$customer, $customerToken] = $this->createCustomerWithToken();
        [$otherUser] = $this->createMistriWithToken();

        $d1 = UserDevice::create(['user_id' => $customer->id, 'platform' => 'android', 'device_name' => 'D1']);
        UserDevice::create(['user_id' => $customer->id, 'platform' => 'web', 'device_name' => 'D2']);
        $otherDevice = UserDevice::create(['user_id' => $otherUser->id, 'platform' => 'ios', 'device_name' => 'Other']);

        $this->withToken($customerToken)->deleteJson("/api/v1/auth/devices/{$d1->id}")->assertOk();
        $this->assertDatabaseMissing('user_devices', ['id' => $d1->id]);

        $this->withToken($customerToken)->deleteJson('/api/v1/auth/devices')
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        $this->assertDatabaseCount('user_devices', 1);
        $this->assertDatabaseHas('user_devices', ['id' => $otherDevice->id]);
    }

    public function test_duplicate_token_belonging_to_another_user_returns_409_and_client_user_id_is_ignored(): void
    {
        [$customer, $customerToken] = $this->createCustomerWithToken();
        [$otherUser, $otherToken] = $this->createMistriWithToken();

        $sharedFcm = 'fake_fcm_shared_token_'.str_repeat('g', 20);

        $this->withToken($customerToken)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'fcm_token' => $sharedFcm,
            'user_id' => $otherUser->id, // must be ignored
        ])->assertStatus(201);

        $this->assertDatabaseHas('user_devices', [
            'user_id' => $customer->id,
            'fcm_token_hash' => hash('sha256', $sharedFcm),
        ]);
        $this->assertDatabaseMissing('user_devices', [
            'user_id' => $otherUser->id,
            'fcm_token_hash' => hash('sha256', $sharedFcm),
        ]);

        $this->app['auth']->forgetGuards();

        $this->withToken($otherToken)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'fcm_token' => $sharedFcm,
        ])->assertStatus(409);
    }

    public function test_validation_and_multiple_null_fcm_tokens(): void
    {
        [$customer, $token] = $this->createCustomerWithToken();

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'windows_phone',
        ])->assertStatus(422)->assertJsonValidationErrors('platform');

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'fcm_token' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors('fcm_token');

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'fcm_token' => null,
            'device_name' => 'No Push 1',
        ])->assertStatus(201)->assertJsonPath('data.has_fcm_token', false);

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'web',
            'fcm_token' => null,
            'device_name' => 'No Push 2',
        ])->assertStatus(201)->assertJsonPath('data.has_fcm_token', false);

        $this->assertDatabaseCount('user_devices', 2);
    }

    public function test_cross_user_fcm_token_conflict_on_patch_returns_409(): void
    {
        [$customer, $customerToken] = $this->createCustomerWithToken();
        [$mistri] = $this->createMistriWithToken();

        $mistriFcm = 'fake_fcm_mistri_owned_'.str_repeat('m', 20);
        UserDevice::create([
            'user_id' => $mistri->id,
            'platform' => 'android',
            'fcm_token' => $mistriFcm,
        ]);

        $customerDevice = UserDevice::create([
            'user_id' => $customer->id,
            'platform' => 'android',
            'fcm_token' => 'fake_fcm_customer_old_'.str_repeat('n', 20),
        ]);

        $resp = $this->withToken($customerToken)->patchJson("/api/v1/auth/devices/{$customerDevice->id}", [
            'fcm_token' => $mistriFcm,
        ]);

        $resp->assertStatus(409)
            ->assertJsonPath('success', false);
        $this->assertStringNotContainsString('SQLSTATE', $resp->getContent());
        $this->assertStringNotContainsString($mistriFcm, $resp->getContent());
    }

    public function test_metadata_only_patch_preserves_fcm_token_and_null_patch_clears_it(): void
    {
        [$customer, $token] = $this->createCustomerWithToken();
        $initialFcm = 'fake_fcm_preserve_token_'.str_repeat('p', 20);
        $initialHash = hash('sha256', $initialFcm);

        $device = UserDevice::create([
            'user_id' => $customer->id,
            'platform' => 'android',
            'device_name' => 'Original Name',
            'app_version' => '1.0.0',
            'fcm_token' => $initialFcm,
        ]);

        // Metadata-only PATCH (fcm_token omitted)
        $this->withToken($token)->patchJson("/api/v1/auth/devices/{$device->id}", [
            'device_name' => 'Renamed Phone',
            'app_version' => '1.5.0',
        ])->assertOk()
            ->assertJsonPath('data.device_name', 'Renamed Phone')
            ->assertJsonPath('data.app_version', '1.5.0')
            ->assertJsonPath('data.has_fcm_token', true);

        $device->refresh();
        $this->assertSame($initialFcm, $device->fcm_token);
        $this->assertSame($initialHash, $device->fcm_token_hash);

        // PATCH with fcm_token: null clears both token and hash
        $this->withToken($token)->patchJson("/api/v1/auth/devices/{$device->id}", [
            'fcm_token' => null,
        ])->assertOk()
            ->assertJsonPath('data.has_fcm_token', false)
            ->assertJsonPath('data.device_name', 'Renamed Phone');

        $device->refresh();
        $this->assertNull($device->fcm_token);
        $this->assertNull($device->fcm_token_hash);
    }

    public function test_unique_user_device_platform_constraint_and_concurrency_recovery(): void
    {
        [$customer, $token] = $this->createCustomerWithToken();

        // Repeated POST with same (user_id, device_id, platform) and null token does not duplicate
        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'device_id' => 'shared-hw-001',
            'fcm_token' => null,
            'device_name' => 'First',
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/auth/devices', [
            'platform' => 'android',
            'device_id' => 'shared-hw-001',
            'fcm_token' => null,
            'device_name' => 'Second',
        ])->assertOk()->assertJsonPath('data.device_name', 'Second');

        $this->assertDatabaseCount('user_devices', 1);

        // Simulate a race where createDeviceRecord hits user_devices_user_device_platform_unique
        $winning = UserDevice::firstOrFail();
        $simulatedRaceService = new class($this->app->make(AuthAuditService::class), $winning) extends DeviceService
        {
            public function __construct(AuthAuditService $audit, private readonly UserDevice $winning)
            {
                parent::__construct($audit);
            }

            protected function createDeviceRecord(
                User $user,
                DevicePlatform $platform,
                ?string $deviceId,
                ?string $fcmToken,
                array $data,
            ): UserDevice {
                throw new QueryException(
                    'sqlite',
                    'insert into "user_devices"',
                    [],
                    new \Exception('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: user_devices.user_id, user_devices.device_id, user_devices.platform')
                );
            }
        };

        $recovered = $simulatedRaceService->registerOrUpsert($customer, [
            'platform' => 'android',
            'device_id' => 'shared-hw-001',
            'device_name' => 'Race Recovered',
        ]);

        $this->assertFalse($recovered['created']);
        $this->assertSame($winning->id, $recovered['device']->id);
        $this->assertSame('Race Recovered', $recovered['device']->device_name);
        $this->assertDatabaseCount('user_devices', 1);

        // Verify raw DB unique constraint rejects direct duplicate insert
        $this->expectException(QueryException::class);
        UserDevice::create([
            'user_id' => $customer->id,
            'device_id' => 'shared-hw-001',
            'platform' => 'android',
        ]);
    }
}
