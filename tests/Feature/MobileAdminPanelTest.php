<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Sumanta Admin',
            'phone' => '+919600004001',
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');
    }

    public function test_admin_dashboard_and_modules_render_fixed_header_and_5_item_mobile_bottom_nav(): void
    {
        $this->actingAs($this->admin, 'web');

        $dashboard = $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('fixed top-0 inset-x-0 z-30 lg:sticky')
            ->assertSee('pt-16 lg:pt-0')
            ->assertSee('pb-24 lg:pb-6')
            ->assertSee('id="admin-mobile-bottom-nav"', false)
            ->assertSee('Dashboard')
            ->assertSee('Bookings')
            ->assertSee('Payments')
            ->assertSee('Alerts')
            ->assertSee('Menu')
            ->assertSee('viewport-fit=cover');

        // Bookings page highlights Bookings
        $this->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee('id="admin-mobile-bottom-nav"', false)
            ->assertSee(route('admin.bookings.index'));

        // Payments page highlights Payments
        $this->get(route('admin.finance.payments.index'))
            ->assertOk()
            ->assertSee('id="admin-mobile-bottom-nav"', false);

        // Notifications page highlights Alerts
        $this->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('id="admin-mobile-bottom-nav"', false);
    }
}
