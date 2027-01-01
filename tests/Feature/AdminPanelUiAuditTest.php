<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\TopbarWidgets;
use App\Models\Booking;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelUiAuditTest extends TestCase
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
            'phone' => '+9199988'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_all_19_admin_menu_routes_render_for_super_admin_and_block_customers(): void
    {
        $superAdmin = $this->makeUser('super_admin', '00001');
        $customer = $this->makeUser('customer', '00002');

        $adminUrls = [
            '/md-control-center',
            '/admin/customers',
            '/admin/mistris',
            '/admin/mistris?verification=pending&view=applications',
            '/admin/kyc',
            '/admin/services',
            '/admin/services/categories',
            '/admin/bookings',
            '/admin/bookings?status=pending&view=new',
            '/admin/bookings/assignments',
            '/admin/finance/transactions',
            '/admin/finance/gateway',
            '/admin/subscriptions',
            '/admin/offers',
            '/admin/reviews',
            '/admin/support',
            '/admin/notifications',
            '/admin/staff',
            '/admin/roles',
            '/admin/reports',
            '/admin/website',
            '/admin/locations/cities',
            '/admin/locations/service-areas',
            '/admin/settings',
            '/admin/audit-logs',
            '/admin/maintenance',
        ];

        foreach ($adminUrls as $url) {
            $this->actingAs($customer, 'web')->get($url)->assertForbidden();
            $this->actingAs($superAdmin, 'web')->get($url)->assertOk();
        }

        // Verify Mistri Applications & Bookings New Requests active highlighting
        $this->actingAs($superAdmin, 'web')
            ->get('/admin/mistris?verification=pending&view=applications')
            ->assertOk()
            ->assertSee('Applications');

        $this->actingAs($superAdmin, 'web')
            ->get('/admin/bookings?status=pending&view=new')
            ->assertOk()
            ->assertSee('New Requests');
    }

    public function test_sidebar_permission_visibility_global_search_and_notifications(): void
    {
        $superAdmin = $this->makeUser('super_admin', '10001');
        $staffBookingsOnly = $this->makeUser('staff', '10002');
        $staffBookingsOnly->syncPermissions(['bookings.view']);

        $customer = $this->makeUser('customer', '10003');
        $mistri = $this->makeUser('mistri', '10004');
        MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MST-UI-1',
            'verification_status' => MistriVerificationStatus::Verified,
        ]);

        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $srv = Service::create(['category_id' => $cat->id, 'name' => 'Switchboard Repair', 'slug' => 'switchboard-repair', 'pricing_type' => 'fixed', 'base_price' => 250, 'is_active' => true]);

        Booking::query()->create([
            'booking_number' => 'BK-AUDIT-999',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $srv->id,
            'status' => BookingStatus::Pending,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'address_snapshot' => ['line' => 'Kolkata'],
            'problem_description' => 'Sparking switch',
            'service_name_snapshot' => 'Switchboard Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 250,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'estimated_total_snapshot' => 250,
            'request_expires_at' => now()->addHour(),
        ]);

        // Restricted staff sees Bookings in sidebar, not Maintenance & Backup or Roles
        $this->actingAs($staffBookingsOnly, 'web')
            ->get('/md-control-center')
            ->assertOk()
            ->assertSee('Bookings')
            ->assertDontSee('Maintenance &amp; Backup', false)
            ->assertDontSee('Roles &amp; Permissions', false);

        // Global search returns booking for staff with bookings.view, but NOT customer/service links
        $this->actingAs($staffBookingsOnly, 'web');
        Livewire::test(TopbarWidgets::class)
            ->set('query', 'BK-AUDIT-999')
            ->assertSee('BK-AUDIT-999')
            ->set('query', 'Switchboard')
            ->assertDontSee('Service Catalog');

        // Notification dropdown unread badge & mark-as-read
        $notifId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notifId,
            'type' => 'App\\Notifications\\WebsiteInquiryNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $superAdmin->id,
            'data' => json_encode([
                'title' => 'New Website Inquiry INQ-UI-1',
                'message' => 'Test inquiry notification',
                'inquiry_number' => 'INQ-UI-1',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($superAdmin, 'web');
        Livewire::test(TopbarWidgets::class)
            ->call('toggleNotifications')
            ->assertSee('Notifications (1 unread)')
            ->assertSee('New Website Inquiry INQ-UI-1')
            ->call('markAsRead', $notifId)
            ->assertSee('Notifications (0 unread)');
    }
}
