<?php

namespace Tests\Feature;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Models\ActivityLog;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Booking\BookingSettingsService;
use App\Services\Otp\OtpService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9195555'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_unauthorized_users_cannot_access_system_settings_web_or_api(): void
    {
        $adminWithoutPerm = $this->makeUser('admin', '00001');
        $staff = $this->makeUser('staff', '00002');

        $this->get('/admin/settings')->assertRedirect('/md-control-center/login');

        foreach ([$adminWithoutPerm, $staff] as $user) {
            $this->actingAs($user, 'web')->get('/admin/settings')->assertForbidden();
            Sanctum::actingAs($user, ['admin']);
            $this->getJson('/api/v1/admin/settings')->assertForbidden();
            $this->putJson('/api/v1/admin/settings/general', [])->assertForbidden();
        }
    }

    public function test_general_booking_otp_and_integration_settings_work_end_to_end_with_masking_and_audit(): void
    {
        $superAdmin = $this->makeUser('super_admin', '00011');
        $this->actingAs($superAdmin, 'web')->get('/admin/settings')->assertOk();

        // General settings validation & save
        Livewire::actingAs($superAdmin)
            ->test(SettingsIndex::class)
            ->set('supportEmail', 'not-an-email')
            ->call('saveGeneral')
            ->assertHasErrors(['supportEmail'])
            ->set('platformName', 'Mistri Da India')
            ->set('supportEmail', 'help@mistrida.in')
            ->set('timezone', 'Asia/Kolkata')
            ->call('saveGeneral')
            ->assertHasNoErrors();

        // Booking settings update affects BookingSettingsService immediately
        Livewire::actingAs($superAdmin)
            ->test(SettingsIndex::class)
            ->set('responseTimeoutMinutes', 45)
            ->set('cancellationWindowMinutes', 15)
            ->set('maxAdvanceBookingDays', 14)
            ->call('saveBooking')
            ->assertHasNoErrors();

        $bookingSettings = app(BookingSettingsService::class);
        $this->assertSame(45, $bookingSettings->responseTimeoutMinutes());
        $this->assertSame(15, $bookingSettings->cancellationWindowMinutes());
        $this->assertSame(14, $bookingSettings->maxAdvanceBookingDays());

        // Cannot activate unconfigured WhatsApp OTP provider
        Sanctum::actingAs($superAdmin, ['super_admin']);
        $this->putJson('/api/v1/admin/settings/auth-otp', [
            'active_provider' => 'whatsapp',
            'development_mode' => false,
            'otp_length' => 6,
            'expiry_seconds' => 180,
            'resend_cooldown_seconds' => 45,
            'max_attempts' => 4,
            'rate_limit_per_hour' => 5,
        ])->assertStatus(422);

        // Save valid OTP settings on development driver and verify OtpService uses them
        $this->putJson('/api/v1/admin/settings/auth-otp', [
            'active_provider' => 'development',
            'development_mode' => true,
            'otp_length' => 6,
            'expiry_seconds' => 180,
            'resend_cooldown_seconds' => 45,
            'max_attempts' => 4,
            'rate_limit_per_hour' => 5,
        ])->assertOk();

        $otp = app(OtpService::class)->send('+919888811111', OtpChannel::WhatsApp, OtpPurpose::Login);
        $this->assertGreaterThan(150, now()->diffInSeconds($otp->expires_at));
        $this->assertLessThanOrEqual(180, now()->diffInSeconds($otp->expires_at));

        // Integration: cannot enable without required credentials
        $this->putJson('/api/v1/admin/settings/integrations/google_maps', [
            'is_enabled' => true,
            'environment' => 'sandbox',
        ])->assertStatus(422);

        // Save Google Maps with secret key -> masked in API, encrypted in DB, preserved when blank
        $resp = $this->putJson('/api/v1/admin/settings/integrations/google_maps', [
            'is_enabled' => true,
            'environment' => 'sandbox',
            'api_key' => 'AIzaSySecretMapsKey9876',
            'region' => 'IN',
        ])->assertOk();

        $this->assertStringNotContainsString('AIzaSySecretMapsKey9876', $resp->getContent());
        $this->assertSame('*******************9876', $resp->json('data.masked_fields.api_key'));

        // Update region without resending api_key -> existing secret preserved
        $this->putJson('/api/v1/admin/settings/integrations/google_maps', [
            'is_enabled' => true,
            'environment' => 'production',
            'region' => 'IN',
        ])->assertOk();

        $stored = IntegrationSetting::query()->where('provider_key', 'google_maps')->firstOrFail();
        $this->assertSame('AIzaSySecretMapsKey9876', $stored->encrypted_credentials['api_key']);

        // Activity logs recorded without secrets
        $this->assertTrue(ActivityLog::query()->where('action', 'settings.general_updated')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'settings.booking_updated')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'settings.auth_otp_updated')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'settings.integration_updated')->exists());
        $this->assertDatabaseMissing('activity_logs', ['summary' => 'AIzaSySecretMapsKey9876']);
    }
}
