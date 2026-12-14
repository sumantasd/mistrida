<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserStatus;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function makeUser(string $role, string $phone, string $name): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function makeBooking(User $customer, User $mistri, Service $service, string $number, BookingStatus $status, float $total = 499.0): Booking
    {
        return Booking::create([
            'booking_number' => $number,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => $status,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:30:00',
            'address_snapshot' => 'Salt Lake Sector V, Kolkata',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => $total,
            'estimated_total_snapshot' => $total,
            'request_expires_at' => now()->addHours(2),
            'problem_description' => 'Service needed',
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
        ]);
    }

    public function test_customer_with_zero_bookings_sees_accurate_zeros_and_premium_empty_state(): void
    {
        $customer = $this->makeUser('customer', '+919876543210', 'Rohan Sen');

        $this->actingAs($customer)
            ->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('Welcome back, Rohan Sen')
            ->assertSee('My Bookings')
            ->assertSee('Total Bookings')
            ->assertSee('No Bookings Yet')
            ->assertSee('Explore Services')
            ->assertSee(route('website.services'));
    }

    public function test_dashboard_summary_filters_and_customer_isolation_work_accurately(): void
    {
        $customerA = $this->makeUser('customer', '+919876543211', 'Ananya Roy');
        $customerB = $this->makeUser('customer', '+919876543212', 'Other Customer');
        $mistri = $this->makeUser('mistri', '+919876543213', 'Ramesh Mistri');

        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true, 'sort_order' => 1]);
        $service = Service::create([
            'category_id' => $cat->id,
            'name' => 'Fan Installation',
            'slug' => 'fan-installation',
            'pricing_type' => 'fixed',
            'base_price' => 399,
            'is_active' => true,
        ]);

        $bActive = $this->makeBooking($customerA, $mistri, $service, 'BK-A-101', BookingStatus::Pending, 399);
        $bDone = $this->makeBooking($customerA, $mistri, $service, 'BK-A-102', BookingStatus::Completed, 599);
        $bCancelled = $this->makeBooking($customerA, $mistri, $service, 'BK-A-103', BookingStatus::Cancelled, 299);
        $bOther = $this->makeBooking($customerB, $mistri, $service, 'BK-B-999', BookingStatus::Pending, 999);

        // Customer A sees only their own bookings and summary
        $this->actingAs($customerA);
        $this->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('BK-A-101')
            ->assertSee('BK-A-102')
            ->assertSee('BK-A-103')
            ->assertSee('Ramesh Mistri')
            ->assertSee('399.00')
            ->assertSee('Pay on Service')
            ->assertDontSee('BK-B-999');

        // Active tab filter
        Livewire::test(CustomerDashboard::class)
            ->call('setTab', 'active')
            ->assertSee('BK-A-101')
            ->assertDontSee('BK-A-102')
            ->assertDontSee('BK-A-103');

        // Completed tab filter
        Livewire::test(CustomerDashboard::class)
            ->call('setTab', 'completed')
            ->assertSee('BK-A-102')
            ->assertDontSee('BK-A-101');

        // Cancelled tab filter
        Livewire::test(CustomerDashboard::class)
            ->call('setTab', 'cancelled')
            ->assertSee('BK-A-103')
            ->assertDontSee('BK-A-101');

        // Status dropdown filter
        Livewire::test(CustomerDashboard::class)
            ->set('statusFilter', BookingStatus::Completed->value)
            ->assertSee('BK-A-102')
            ->assertDontSee('BK-A-101');

        // Details navigation for own booking works, other customer's booking is blocked
        $this->get(route('customer.bookings.show', $bActive->id))->assertOk();
        $this->get(route('customer.bookings.show', $bOther->id))->assertForbidden();
    }
}
