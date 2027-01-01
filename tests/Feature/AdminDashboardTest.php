<?php

namespace Tests\Feature;

use App\Enums\AuthAuditStatus;
use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Dashboard as AdminDashboardComponent;
use App\Models\AuthAuditLog;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_guest_cannot_access_admin_dashboard(): void
    {
        $this->get('/md-control-center')->assertRedirect('/md-control-center/login');
    }

    public function test_customer_and_mistri_cannot_access_admin_dashboard(): void
    {
        foreach (['customer', 'mistri'] as $role) {
            $user = User::create([
                'name' => ucfirst($role).' User',
                'phone' => $role === 'customer' ? '+919800000001' : '+919800000002',
                'status' => UserStatus::Active,
            ]);
            $user->assignRole($role);

            $this->actingAs($user, 'web')
                ->get('/md-control-center')
                ->assertForbidden();
        }
    }

    public function test_inactive_admin_cannot_access_admin_dashboard(): void
    {
        $inactiveAdmin = User::create([
            'name' => 'Suspended Admin',
            'email' => 'suspended@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Suspended,
        ]);
        $inactiveAdmin->assignRole('admin');

        $this->actingAs($inactiveAdmin, 'web')
            ->get('/md-control-center')
            ->assertForbidden();
    }

    public function test_active_super_admin_admin_and_staff_can_view_dashboard(): void
    {
        foreach (['super_admin', 'admin', 'staff'] as $role) {
            $user = User::create([
                'name' => ucfirst($role).' User',
                'email' => "{$role}@example.test",
                'password' => 'Str0ng!Pass#99',
                'status' => UserStatus::Active,
            ]);
            $user->assignRole($role);

            $this->actingAs($user, 'web')
                ->get('/md-control-center')
                ->assertOk()
                ->assertSee('Admin Dashboard')
                ->assertSee('Total Customers')
                ->assertSee('Total Mistris')
                ->assertSee('Verified Mistris')
                ->assertSee('Pending Verifications')
                ->assertSee('Coming Soon');
        }
    }

    public function test_dashboard_renders_clean_empty_state_when_database_has_no_profiles_or_logs(): void
    {
        $admin = $this->createActiveAdmin('super_admin', 'empty@example.test');

        $this->actingAs($admin, 'web')
            ->get('/md-control-center')
            ->assertOk()
            ->assertSee('No customers registered yet')
            ->assertSee('No Mistris registered yet')
            ->assertSee('No pending verifications')
            ->assertSee('No authentication events recorded yet');
    }

    public function test_dashboard_displays_real_kpis_masked_identifiers_and_audit_activity(): void
    {
        $admin = $this->createActiveAdmin('super_admin', 'super@example.test');

        $customerUser1 = User::create([
            'name' => 'Rohan Das',
            'phone' => '+919876543210',
            'status' => UserStatus::Active,
        ]);
        $customerUser1->assignRole('customer');
        CustomerProfile::create(['user_id' => $customerUser1->id]);

        $customerUser2 = User::create([
            'name' => 'Anita Sen',
            'phone' => '+919876543211',
            'status' => UserStatus::Active,
        ]);
        $customerUser2->assignRole('customer');
        CustomerProfile::create(['user_id' => $customerUser2->id]);

        $verifiedMistriUser = User::create([
            'name' => 'Kalyan Mistri',
            'phone' => '+919811112222',
            'status' => UserStatus::Active,
        ]);
        $verifiedMistriUser->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $verifiedMistriUser->id,
            'provider_code' => 'MST-1001',
            'experience_years' => 6,
            'service_area_summary' => 'Salt Lake, Kolkata',
            'verification_status' => MistriVerificationStatus::Verified,
        ]);

        $pendingMistriUser = User::create([
            'name' => 'Bikash Paul',
            'phone' => '+919833334444',
            'status' => UserStatus::Active,
        ]);
        $pendingMistriUser->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $pendingMistriUser->id,
            'provider_code' => 'MST-1002',
            'experience_years' => 3,
            'service_area_summary' => 'Howrah',
            'verification_status' => MistriVerificationStatus::Pending,
        ]);

        $pendingMistriUser2 = User::create([
            'name' => 'Suman Roy',
            'phone' => '+919855556666',
            'status' => UserStatus::Active,
        ]);
        $pendingMistriUser2->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $pendingMistriUser2->id,
            'provider_code' => 'MST-1003',
            'experience_years' => 4,
            'service_area_summary' => 'Behala',
            'verification_status' => MistriVerificationStatus::Pending,
        ]);

        AuthAuditLog::create([
            'user_id' => $admin->id,
            'event' => 'admin_login_success',
            'auth_method' => 'password',
            'identifier_masked' => 'su***@example.test',
            'status' => AuthAuditStatus::Success,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $serviceData = app(AdminDashboardService::class)->getDashboardData($admin);

        $this->assertSame(2, $serviceData['kpis']['total_customers']);
        $this->assertSame(3, $serviceData['kpis']['total_mistris']);
        $this->assertSame(1, $serviceData['kpis']['verified_mistris']);
        $this->assertSame(2, $serviceData['kpis']['pending_verifications']);
        $this->assertCount(7, $serviceData['registration_trends']);

        $response = $this->actingAs($admin, 'web')->get('/md-control-center');

        $response->assertOk()
            ->assertSee('Rohan Das')
            ->assertSee('Kalyan Mistri')
            ->assertSee('Bikash Paul')
            ->assertSee('MST-1001')
            ->assertSee('MST-1002')
            ->assertSee('admin_login_success')
            ->assertSee('su***@example.test')
            ->assertDontSee('+919876543210')
            ->assertDontSee('+919811112222')
            ->assertDontSee('+919833334444')
            ->assertDontSee('APP_KEY')
            ->assertDontSee('DB_PASSWORD');
    }

    public function test_staff_without_audit_or_directory_permissions_does_not_receive_restricted_lists(): void
    {
        $staff = $this->createActiveAdmin('staff', 'staff.limited@example.test');

        $customerUser = User::create([
            'name' => 'Hidden Customer',
            'phone' => '+919900001111',
            'status' => UserStatus::Active,
        ]);
        $customerUser->assignRole('customer');
        CustomerProfile::create(['user_id' => $customerUser->id]);

        AuthAuditLog::create([
            'user_id' => $staff->id,
            'event' => 'sensitive_event',
            'auth_method' => 'password',
            'identifier_masked' => 'st***@example.test',
            'status' => AuthAuditStatus::Success,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $this->actingAs($staff, 'web')
            ->get('/md-control-center')
            ->assertOk()
            ->assertDontSee('Hidden Customer')
            ->assertDontSee('sensitive_event');
    }

    public function test_livewire_dashboard_component_can_refresh_real_data(): void
    {
        $admin = $this->createActiveAdmin('admin', 'livewire@example.test');

        $component = Livewire::actingAs($admin)
            ->test(AdminDashboardComponent::class)
            ->assertSet('dashboard.kpis.total_customers', 0);

        $customerUser = User::create([
            'name' => 'Livewire Customer',
            'phone' => '+919988776655',
            'status' => UserStatus::Active,
        ]);
        $customerUser->assignRole('customer');
        CustomerProfile::create(['user_id' => $customerUser->id]);

        $component->call('refreshData')
            ->assertSet('dashboard.kpis.total_customers', 1)
            ->assertSee('Livewire Customer');
    }

    public function test_dashboard_renders_reference_sections_and_date_range_filter(): void
    {
        $superAdmin = $this->createActiveAdmin('super_admin', 'ref.super@example.test');

        $this->actingAs($superAdmin, 'web')
            ->get('/md-control-center')
            ->assertOk()
            ->assertSee('Revenue Trends')
            ->assertSee('Booking Trends')
            ->assertSee('Booking Status Distribution')
            ->assertSee('Pending Actions')
            ->assertSee('Recent Bookings')
            ->assertSee('Top Performing Mistris')
            ->assertSee('Quick Actions')
            ->assertSee('Repair &amp; Maintenance', false)
            ->assertSee('Payments &amp; Finance', false)
            ->assertSee('Maintenance &amp; Backup', false);

        Livewire::actingAs($superAdmin)
            ->test(AdminDashboardComponent::class)
            ->set('dateRangeDays', 30)
            ->assertSet('dashboard.days', 30)
            ->assertCount('dashboard.registration_trends', 30)
            ->assertCount('dashboard.booking_trends', 30)
            ->assertCount('dashboard.revenue_trends', 30);
    }

    public function test_dashboard_booking_kpis_revenue_accuracy_refunds_timezone_and_permissions(): void
    {
        $superAdmin = $this->createActiveAdmin('super_admin', 'kpi.super@example.test');
        $staff = $this->createActiveAdmin('staff', 'kpi.staff@example.test');

        $customer = User::create(['name' => 'Test Cust', 'phone' => '+919777700001', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);

        $mistri = User::create(['name' => 'Test Mistri', 'phone' => '+919777700002', 'status' => UserStatus::Active]);
        $mistri->assignRole('mistri');
        MistriProfile::create(['user_id' => $mistri->id, 'provider_code' => 'MD-KPI1', 'verification_status' => MistriVerificationStatus::Verified]);

        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Fan Fix', 'slug' => 'fan-fix', 'pricing_type' => 'fixed', 'base_price' => 500, 'is_active' => true]);

        $makeBooking = function (string $num, BookingStatus $status, float $total = 1000.00, ?string $createdAt = null) use ($customer, $mistri, $service): Booking {
            $b = Booking::query()->create([
                'booking_number' => $num,
                'customer_id' => $customer->id,
                'mistri_id' => $mistri->id,
                'service_id' => $service->id,
                'status' => $status,
                'scheduled_date' => now()->toDateString(),
                'scheduled_time' => '10:00',
                'address_snapshot' => ['line1' => 'Salt Lake', 'city' => 'Kolkata'],
                'problem_description' => 'Service',
                'service_name_snapshot' => $service->name,
                'pricing_type_snapshot' => 'fixed',
                'service_base_price_snapshot' => $total,
                'inspection_fee_snapshot' => 0,
                'addons_total_snapshot' => 0,
                'estimated_total_snapshot' => $total,
                'request_expires_at' => now()->addHour(),
            ]);
            if ($createdAt) {
                Booking::query()->whereKey($b->id)->update(['created_at' => $createdAt]);
            }

            return $b;
        };

        $b1 = $makeBooking('BK-D1', BookingStatus::Completed, 1000.00);
        $b2 = $makeBooking('BK-D2', BookingStatus::Pending, 500.00);
        $b3 = $makeBooking('BK-D3', BookingStatus::Confirmed, 800.00);
        $b4 = $makeBooking('BK-D4', BookingStatus::InProgress, 600.00);
        $b5 = $makeBooking('BK-D5', BookingStatus::Cancelled, 400.00, now('Asia/Kolkata')->subDays(2)->utc()->toDateTimeString());

        // Paid (1000), Partially Refunded (800 - 200 = 600), Refunded (400 - 400 = 0), Pending (500 - excluded), Failed (600 - excluded)
        Payment::query()->create(['payment_number' => 'PAY-D1', 'booking_id' => $b1->id, 'customer_id' => $customer->id, 'mistri_id' => $mistri->id, 'payment_method' => PaymentMethod::CashOnService, 'status' => PaymentStatus::Paid, 'amount' => 1000, 'refunded_amount' => 0, 'currency' => 'INR', 'paid_at' => now()]);
        Payment::query()->create(['payment_number' => 'PAY-D2', 'booking_id' => $b3->id, 'customer_id' => $customer->id, 'mistri_id' => $mistri->id, 'payment_method' => PaymentMethod::OnlineGateway, 'status' => PaymentStatus::PartiallyRefunded, 'amount' => 800, 'refunded_amount' => 200, 'currency' => 'INR', 'paid_at' => now('Asia/Kolkata')->subDays(2)->utc()]);
        Payment::query()->create(['payment_number' => 'PAY-D3', 'booking_id' => $b5->id, 'customer_id' => $customer->id, 'mistri_id' => $mistri->id, 'payment_method' => PaymentMethod::OnlineGateway, 'status' => PaymentStatus::Refunded, 'amount' => 400, 'refunded_amount' => 400, 'currency' => 'INR', 'paid_at' => now('Asia/Kolkata')->subDays(2)->utc()]);
        Payment::query()->create(['payment_number' => 'PAY-D4', 'booking_id' => $b2->id, 'customer_id' => $customer->id, 'mistri_id' => $mistri->id, 'payment_method' => PaymentMethod::CashOnService, 'status' => PaymentStatus::Pending, 'amount' => 500, 'refunded_amount' => 0, 'currency' => 'INR']);
        Payment::query()->create(['payment_number' => 'PAY-D5', 'booking_id' => $b4->id, 'customer_id' => $customer->id, 'mistri_id' => $mistri->id, 'payment_method' => PaymentMethod::OnlineGateway, 'status' => PaymentStatus::Failed, 'amount' => 600, 'refunded_amount' => 0, 'currency' => 'INR']);

        $data = app(AdminDashboardService::class)->getDashboardData($superAdmin, 7);

        $this->assertSame(5, $data['kpis']['total_bookings']);
        $this->assertSame(4, $data['kpis']['todays_bookings']);
        $this->assertSame(1, $data['kpis']['pending_bookings']);
        $this->assertSame(1, $data['kpis']['accepted_confirmed_bookings']);
        $this->assertSame(1, $data['kpis']['ongoing_bookings']);
        $this->assertSame(1, $data['kpis']['completed_bookings']);
        $this->assertSame(1, $data['kpis']['cancelled_rejected_expired_bookings']);

        // Gross: 1000 + 800 + 400 = 2200. Refunded: 200 + 400 = 600. Net: 1600.
        $this->assertSame(2200.0, $data['kpis']['gross_revenue']);
        $this->assertSame(600.0, $data['kpis']['total_refunded']);
        $this->assertSame(1600.0, $data['kpis']['net_revenue']);
        $this->assertSame(1000.0, $data['kpis']['todays_net_revenue']);
        $this->assertSame(1, $data['kpis']['pending_payments_count']);
        $this->assertSame(500.0, $data['kpis']['pending_payments_amount']);

        // Staff (has bookings.view, lacks payments.view) sees bookings but zeroed/hidden revenue.
        $staffData = app(AdminDashboardService::class)->getDashboardData($staff, 7);
        $this->assertSame(5, $staffData['kpis']['total_bookings']);
        $this->assertFalse($staffData['permissions']['can_view_payments']);
        $this->assertSame(0.0, $staffData['kpis']['net_revenue']);
    }

    public function test_todays_bookings_and_revenue_are_accurate_before_and_after_1830_ist_and_across_midnight(): void
    {
        $superAdmin = $this->createActiveAdmin('super_admin', 'tz@mistrida.local');
        $customer = User::create(['name' => 'TZ Customer', 'phone' => '+919777700001', 'status' => UserStatus::Active]);
        $mistri = User::create(['name' => 'TZ Mistri', 'phone' => '+919777700002', 'status' => UserStatus::Active]);
        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical-tz', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Fan Fix', 'slug' => 'fan-fix-tz', 'pricing_type' => 'fixed', 'base_price' => 300, 'is_active' => true]);

        $createBookingAt = function (string $code, CarbonImmutable $whenIst) use ($customer, $mistri, $service): Booking {
            CarbonImmutable::setTestNow($whenIst);
            \Illuminate\Support\Carbon::setTestNow($whenIst);

            $bk = Booking::query()->create([
                'booking_number' => $code,
                'customer_id' => $customer->id,
                'mistri_id' => $mistri->id,
                'service_id' => $service->id,
                'status' => BookingStatus::Completed,
                'scheduled_date' => $whenIst->toDateString(),
                'scheduled_time' => '10:00:00',
                'address_snapshot' => ['line1' => 'Salt Lake', 'city' => 'Kolkata'],
                'problem_description' => 'Timezone test',
                'service_name_snapshot' => $service->name,
                'pricing_type_snapshot' => 'fixed',
                'service_base_price_snapshot' => 300,
                'inspection_fee_snapshot' => 0,
                'addons_total_snapshot' => 0,
                'estimated_total_snapshot' => 300,
                'request_expires_at' => $whenIst->addHour(),
            ]);

            Payment::query()->create([
                'payment_number' => 'PAY-'.$code,
                'booking_id' => $bk->id,
                'customer_id' => $customer->id,
                'mistri_id' => $mistri->id,
                'payment_method' => PaymentMethod::CashOnService,
                'status' => PaymentStatus::Paid,
                'amount' => 300,
                'refunded_amount' => 0,
                'currency' => 'INR',
                'paid_at' => $whenIst,
            ]);

            return $bk;
        };

        try {
            // 1. 12:30 IST on 2026-12-13 (before 18:30 IST)
            $t1230 = CarbonImmutable::parse('2026-12-13 12:30:00', 'Asia/Kolkata');
            $createBookingAt('BK-TZ-1', $t1230);
            $data1230 = app(AdminDashboardService::class)->getDashboardData($superAdmin, 7);
            $this->assertSame(1, $data1230['kpis']['todays_bookings']);
            $this->assertSame(300.0, $data1230['kpis']['todays_net_revenue']);

            // 2. 20:00 IST on 2026-12-13 (after 18:30 IST — previously failed!)
            $t2000 = CarbonImmutable::parse('2026-12-13 20:00:00', 'Asia/Kolkata');
            $createBookingAt('BK-TZ-2', $t2000);
            $data2000 = app(AdminDashboardService::class)->getDashboardData($superAdmin, 7);
            $this->assertSame(2, $data2000['kpis']['todays_bookings']);
            $this->assertSame(600.0, $data2000['kpis']['todays_net_revenue']);

            // 3. 23:55 IST on 2026-12-13 (just before midnight IST)
            $t2355 = CarbonImmutable::parse('2026-12-13 23:55:00', 'Asia/Kolkata');
            $createBookingAt('BK-TZ-3', $t2355);
            $data2355 = app(AdminDashboardService::class)->getDashboardData($superAdmin, 7);
            $this->assertSame(3, $data2355['kpis']['todays_bookings']);
            $this->assertSame(900.0, $data2355['kpis']['todays_net_revenue']);

            // 4. 00:05 IST on 2026-12-14 (after midnight — previous day's 3 bookings drop out)
            $t0005 = CarbonImmutable::parse('2026-12-14 00:05:00', 'Asia/Kolkata');
            $createBookingAt('BK-TZ-4', $t0005);
            $data0005 = app(AdminDashboardService::class)->getDashboardData($superAdmin, 7);
            $this->assertSame(4, $data0005['kpis']['total_bookings']);
            $this->assertSame(1, $data0005['kpis']['todays_bookings']);
            $this->assertSame(300.0, $data0005['kpis']['todays_net_revenue']);
        } finally {
            CarbonImmutable::setTestNow();
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    private function createActiveAdmin(string $role, string $email): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Admin',
            'email' => $email,
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }
}
