<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Settings\Index as AdminSettingsIndex;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Admin\WebsiteCmsService;
use App\Services\BusinessContactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GlobalBusinessContactTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');
        Permission::findOrCreate('auth.settings.manage', 'web');
        $adminRole->givePermissionTo('auth.settings.manage');

        $this->admin = User::factory()->create(['name' => 'Admin', 'phone' => '9800000001', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create([
            'name' => 'Customer User',
            'phone' => '9800000002',
            'email' => 'cust-personal@example.com',
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');

        $this->partner = User::factory()->create([
            'name' => 'Partner User',
            'phone' => '9800000003',
            'email' => 'partner-personal@example.com',
            'status' => UserStatus::Active,
        ]);
        $this->partner->assignRole('mistri');
    }

    public function test_admin_can_update_global_business_contact_and_propagate_across_website_and_legal_pages(): void
    {
        app(WebsiteCmsService::class)->ensureInitialContent();

        // Warm cache with initial default values
        $initial = app(BusinessContactService::class)->get();
        $this->assertSame('+91 7029737769', $initial['phone_international']);
        $this->assertSame('support@mistrida.com', $initial['email']);

        // Update via Admin Settings -> Global Business Information
        $this->actingAs($this->admin);
        Livewire::test(AdminSettingsIndex::class)
            ->call('switchTab', 'business_info')
            ->call('startEditBusinessInfo')
            ->set('businessName', 'Mistrida Technologies')
            ->set('phoneCountryCode', '+91')
            ->set('phoneNumber', '8111222333')
            ->set('businessEmail', 'helpdesk@mistrida.com')
            ->set('addressLine', '45 Station Road')
            ->set('areaLocality', 'Ranaghat Bazar')
            ->set('city', 'Ranaghat')
            ->set('district', 'Nadia')
            ->set('state', 'West Bengal')
            ->set('country', 'India')
            ->set('pinCode', '741201')
            ->set('websiteUrl', 'https://mistrida.com')
            ->set('confirmBusinessInfoSave', true)
            ->call('saveBusinessInfo')
            ->assertSet('errorMessage', null)
            ->assertSet('editingBusinessInfo', false);

        // Cache invalidated & refreshed immediately
        $fresh = app(BusinessContactService::class)->get();
        $this->assertSame('+91 8111222333', $fresh['phone_international']);
        $this->assertSame('tel:+918111222333', $fresh['phone_href']);
        $this->assertSame('helpdesk@mistrida.com', $fresh['email']);
        $this->assertSame('mailto:helpdesk@mistrida.com', $fresh['email_href']);
        $this->assertStringContainsString('45 Station Road', $fresh['full_address']);

        // Audit log recorded with old & new values
        $log = ActivityLog::query()->where('action', 'business_contact.updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->actor_id);

        // Homepage footer, Contact Us, Partner Login/Guest, and Legal pages reflect updated values
        $this->get('/')
            ->assertOk()
            ->assertSee('tel:+918111222333', false)
            ->assertSee('+91 8111222333')
            ->assertSee('mailto:helpdesk@mistrida.com', false)
            ->assertSee('45 Station Road')
            ->assertDontSee('+91 7029737769');

        $this->get('/contact')
            ->assertOk()
            ->assertSee('tel:+918111222333', false)
            ->assertSee('mailto:helpdesk@mistrida.com', false)
            ->assertSee('45 Station Road');

        $this->get('/grievance-redressal-policy')
            ->assertOk()
            ->assertSee('tel:+918111222333', false)
            ->assertSee('mailto:helpdesk@mistrida.com', false)
            ->assertSee('45 Station Road');

        \Illuminate\Support\Facades\Auth::guard('web')->logout();

        $this->get('/partner/login')
            ->assertOk()
            ->assertSee('mailto:helpdesk@mistrida.com', false);

        // Customer & Partner personal contact records remain untouched
        $this->assertSame('9800000002', $this->customer->fresh()->phone);
        $this->assertSame('cust-personal@example.com', $this->customer->fresh()->email);
        $this->assertSame('9800000003', $this->partner->fresh()->phone);
        $this->assertSame('partner-personal@example.com', $this->partner->fresh()->email);
    }

    public function test_unauthorized_users_cannot_access_or_modify_global_business_settings(): void
    {
        $this->get('/admin/settings')->assertRedirect('/md-control-center/login');
        $this->actingAs($this->customer)->get('/admin/settings')->assertForbidden();
        $this->actingAs($this->partner)->get('/admin/settings')->assertForbidden();
    }
}
