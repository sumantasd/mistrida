<?php

namespace Tests\Feature;

use App\Enums\AuthAuditStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Models\AuthAuditLog;
use App\Models\CustomerProfile;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\OtpVerification;
use App\Models\User;
use App\Models\UserDevice;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_phase_1_tables_migrate_successfully(): void
    {
        $expectedTables = [
            'users',
            'personal_access_tokens',
            'roles',
            'permissions',
            'model_has_roles',
            'model_has_permissions',
            'role_has_permissions',
            'customer_profiles',
            'mistri_profiles',
            'otp_verifications',
            'auth_audit_logs',
            'user_devices',
            'integration_settings',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_multiple_users_can_have_nullable_email_and_password_with_unique_phone(): void
    {
        $userA = User::create([
            'name' => 'Customer One',
            'phone' => '+919876543210',
            'email' => null,
            'password' => null,
            'status' => UserStatus::Active,
        ]);

        $userB = User::create([
            'name' => 'Customer Two',
            'phone' => '+919876543211',
            'email' => null,
            'password' => null,
        ]);

        $this->assertNull($userA->email);
        $this->assertNull($userB->email);
        $this->assertSame(UserStatus::Active, $userB->fresh()->status);

        $this->expectException(QueryException::class);

        User::create([
            'name' => 'Duplicate Phone',
            'phone' => '+919876543210',
        ]);
    }

    public function test_customer_and_mistri_profiles_and_pending_verification_default(): void
    {
        $user = User::create([
            'name' => 'Multi Role User',
            'phone' => '+919800000001',
        ]);

        $customerProfile = CustomerProfile::create([
            'user_id' => $user->id,
            'alternate_phone' => '+919800000002',
        ]);

        $mistriProfile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-0001',
            'experience_years' => 5,
            'service_area_summary' => 'Salt Lake, Kolkata',
        ]);

        $freshMistri = $mistriProfile->fresh();

        $this->assertTrue($user->customerProfile->is($customerProfile));
        $this->assertTrue($user->mistriProfile->is($mistriProfile));
        $this->assertSame(MistriVerificationStatus::Pending, $freshMistri->verification_status);
        $this->assertFalse($freshMistri->isVerified());
    }

    public function test_spatie_role_and_permission_seeder_and_multi_role_support(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(RoleAndPermissionSeeder::class); // idempotent check

        $user = User::create([
            'name' => 'Admin Staff',
            'email' => 'admin@mistrida.local',
            'password' => 'secret-password',
        ]);

        $user->assignRole(['customer', 'admin']);

        $this->assertTrue($user->hasRole('customer'));
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue($user->can('mistris.verify'));
        $this->assertFalse($user->can('auth.settings.manage'));
    }

    public function test_sanctum_api_auth_works_with_spatie_web_guard_middleware(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);

        Route::middleware(['auth:sanctum', 'role:customer'])
            ->get('/api/v1/_test/customer-ping', fn () => response()->json(['ok' => true]));

        $customer = User::create([
            'name' => 'Api Customer',
            'phone' => '+919811111111',
        ]);
        $customer->assignRole('customer');

        $mistri = User::create([
            'name' => 'Api Mistri',
            'phone' => '+919822222222',
        ]);
        $mistri->assignRole('mistri');

        $customerToken = $customer->createToken('flutter-android', ['customer:*'])->plainTextToken;
        $mistriToken = $mistri->createToken('flutter-android', ['mistri:*'])->plainTextToken;

        $this->withToken($customerToken)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id);

        $this->withToken($customerToken)
            ->getJson('/api/v1/_test/customer-ping')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->app['auth']->forgetGuards();

        $this->withToken($mistriToken)
            ->getJson('/api/v1/_test/customer-ping')
            ->assertForbidden();
    }

    public function test_otp_verification_hides_hash_and_casts_expiry_and_audit_log(): void
    {
        $otp = OtpVerification::create([
            'identifier' => '+919833333333',
            'channel' => OtpChannel::WhatsApp,
            'purpose' => OtpPurpose::Login,
            'otp_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(5),
            'resend_available_at' => now()->addMinute(),
        ]);

        $this->assertArrayNotHasKey('otp_hash', $otp->toArray());
        $this->assertTrue(Hash::check('123456', $otp->otp_hash));
        $this->assertNotNull($otp->expires_at);

        $audit = AuthAuditLog::create([
            'event' => 'otp_sent',
            'auth_method' => 'whatsapp_otp',
            'identifier_masked' => '******3333',
            'status' => AuthAuditStatus::Success,
            'meta' => ['channel' => 'whatsapp'],
        ]);

        $this->assertSame(AuthAuditStatus::Success, $audit->fresh()->status);
    }

    public function test_user_device_computes_sha256_fcm_token_hash_and_enforces_uniqueness(): void
    {
        $user = User::create([
            'name' => 'Device User',
            'phone' => '+919844444444',
        ]);

        $rawToken = str_repeat('fcm_token_sample_', 15);
        $device = UserDevice::create([
            'user_id' => $user->id,
            'platform' => 'android',
            'fcm_token' => $rawToken,
        ]);

        $this->assertSame(hash('sha256', $rawToken), $device->fcm_token_hash);

        $this->expectException(QueryException::class);

        UserDevice::create([
            'user_id' => $user->id,
            'platform' => 'android',
            'fcm_token' => $rawToken,
        ]);
    }

    public function test_integration_credentials_are_encrypted_in_db_and_hidden_from_serialization(): void
    {
        $setting = IntegrationSetting::create([
            'category' => 'auth',
            'provider_key' => 'whatsapp_otp',
            'is_enabled' => true,
            'is_default' => true,
            'public_config' => ['otp_expiry_seconds' => 300],
            'encrypted_credentials' => ['api_key' => 'super-secret-provider-key'],
        ]);

        $rawEncrypted = DB::table('integration_settings')
            ->where('id', $setting->id)
            ->value('encrypted_credentials');

        $this->assertIsString($rawEncrypted);
        $this->assertStringNotContainsString('super-secret-provider-key', $rawEncrypted);
        $this->assertSame('super-secret-provider-key', $setting->fresh()->encrypted_credentials['api_key']);
        $this->assertArrayNotHasKey('encrypted_credentials', $setting->toArray());
    }
}
