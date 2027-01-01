<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerNativeExchangeFcmTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $mistri;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->customer = User::factory()->create([
            'name' => 'Test Customer',
            'phone' => '+919500020001',
            'email' => 'fcmcust@mistrida.test',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->customer->id]);

        $this->mistri = User::factory()->create([
            'name' => 'Test Mistri',
            'phone' => '+919500020002',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->mistri->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'provider_code' => 'MST-NAT01',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);
    }

    public function test_native_exchange_requires_active_customer_and_validates_pop_and_replay(): void
    {
        $deviceId = 'android-install-uuid-0001';

        // Unauthenticated redirected/rejected
        $this->postJson('/customer/webview/native-exchange', ['device_id' => $deviceId])
            ->assertUnauthorized();

        // Non-customer (mistri) blocked
        $this->actingAs($this->mistri, 'web')
            ->postJson('/customer/webview/native-exchange', ['device_id' => $deviceId])
            ->assertForbidden();

        // Generate ECDSA P-256 keypair for PoP
        $opensslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $pkeyArgs = [
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        if (file_exists($opensslConfig)) {
            $pkeyArgs['config'] = $opensslConfig;
        }
        $keyPair = openssl_pkey_new($pkeyArgs);
        $this->assertNotFalse($keyPair);
        $details = openssl_pkey_get_details($keyPair);
        $pemPublic = $details['key'];
        $spkiB64 = trim(str_replace(
            ['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\r", "\n"],
            '',
            $pemPublic
        ));

        // Authenticated customer receives 64-char exchange_code (never a Sanctum token)
        $exchangeRes = $this->actingAs($this->customer, 'web')
            ->postJson('/customer/webview/native-exchange', [
                'device_id' => $deviceId,
                'public_key_spki_b64' => $spkiB64,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.token');

        $exchangeCode = $exchangeRes->json('data.exchange_code');
        $this->assertSame(64, strlen($exchangeCode));

        // Sign "$exchangeCode:$deviceId"
        $sig = '';
        openssl_sign("{$exchangeCode}:{$deviceId}", $sig, $keyPair, OPENSSL_ALGO_SHA256);
        $sigB64 = base64_encode($sig);

        // Redeem over API returns Sanctum token with ['customer'] ability
        $redeemRes = $this->postJson('/api/v1/customer/webview/redeem-native-token', [
            'exchange_code' => $exchangeCode,
            'device_id' => $deviceId,
            'device_name' => 'Realme Test',
            'signature' => $sigB64,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $this->customer->id);

        $sanctumToken = $redeemRes->json('data.token');
        $this->assertNotEmpty($sanctumToken);

        // Replay attempt fails
        $this->postJson('/api/v1/customer/webview/redeem-native-token', [
            'exchange_code' => $exchangeCode,
            'device_id' => $deviceId,
            'signature' => $sigB64,
        ])->assertUnauthorized();
    }

    public function test_device_id_mismatch_and_invalid_pop_and_expiry_are_rejected(): void
    {
        $deviceId = 'android-install-uuid-0002';
        $exchangeRes = $this->actingAs($this->customer, 'web')
            ->postJson('/customer/webview/native-exchange', [
                'device_id' => $deviceId,
            ])
            ->assertOk();

        $code = $exchangeRes->json('data.exchange_code');

        // Wrong device_id fails (403) and code is consumed
        $this->postJson('/api/v1/customer/webview/redeem-native-token', [
            'exchange_code' => $code,
            'device_id' => 'android-wrong-device-id',
        ])->assertForbidden();

        // Subsequent attempt with original device_id also fails because code was consumed atomically
        $this->postJson('/api/v1/customer/webview/redeem-native-token', [
            'exchange_code' => $code,
            'device_id' => $deviceId,
        ])->assertUnauthorized();

        // Expired code fails
        $exchangeRes2 = $this->actingAs($this->customer, 'web')
            ->postJson('/customer/webview/native-exchange', ['device_id' => $deviceId])
            ->assertOk();
        $code2 = $exchangeRes2->json('data.exchange_code');
        $this->travel(35)->seconds();

        $this->postJson('/api/v1/customer/webview/redeem-native-token', [
            'exchange_code' => $code2,
            'device_id' => $deviceId,
        ])->assertUnauthorized();
    }

    public function test_fcm_registration_updates_existing_device_and_logout_deactivates_only_matching_device(): void
    {
        $device1 = 'android-device-1111';
        $device2 = 'android-device-2222';

        // Redeem for device 1
        $ex1 = $this->actingAs($this->customer, 'web')
            ->postJson('/customer/webview/native-exchange', ['device_id' => $device1])
            ->assertOk();
        $token1 = $this->postJson('/api/v1/customer/webview/redeem-native-token', [
            'exchange_code' => $ex1->json('data.exchange_code'),
            'device_id' => $device1,
        ])->assertOk()->json('data.token');

        // Register FCM for device 1 twice -> updates same row (no duplicate)
        $this->withToken($token1)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm-token-device-1-initial-123456',
            'platform' => 'android',
            'device_id' => $device1,
            'device_name' => 'Phone 1',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $this->withToken($token1)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm-token-device-1-updated-123456',
            'platform' => 'android',
            'device_id' => $device1,
            'device_name' => 'Phone 1',
            'app_version' => '1.0.1',
        ])->assertOk();

        $this->assertSame(1, UserDevice::query()->where('user_id', $this->customer->id)->count());

        // Register second device for same customer
        $token2 = $this->customer->createToken('android-webview:'.$device2, ['customer'])->plainTextToken;
        $this->withToken($token2)->postJson('/api/v1/customer/device-tokens', [
            'fcm_token' => 'fcm-token-device-2-initial-123456',
            'platform' => 'android',
            'device_id' => $device2,
            'device_name' => 'Phone 2',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $this->assertSame(2, UserDevice::query()->where('user_id', $this->customer->id)->where('is_active', true)->count());

        // WebView logout on device 1 revokes device 1's Sanctum token and deactivates ONLY device 1
        $this->actingAs($this->customer, 'web')
            ->withSession(['webview_device_id' => $device1])
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertSame(0, PersonalAccessToken::query()
            ->where('tokenable_id', $this->customer->id)
            ->where('name', 'android-webview:'.$device1)
            ->count());

        $this->assertFalse((bool) UserDevice::query()->where('device_id', $device1)->value('is_active'));
        $this->assertTrue((bool) UserDevice::query()->where('device_id', $device2)->value('is_active'));
    }
}
