<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Reviews\Index as ReviewsIndex;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\MistriProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2ReviewsTest extends TestCase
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
            'phone' => '+9192222'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    protected function makeBooking(User $customer, User $mistri, Service $service, BookingStatus $status): Booking
    {
        static $seq = 800;
        $seq++;

        return Booking::query()->create([
            'booking_number' => 'BK-REV-'.$seq,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => $status,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '14:00',
            'address_snapshot' => ['line1' => 'Ballygunge', 'city' => 'Kolkata'],
            'problem_description' => 'Tap replacement',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 500,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'estimated_total_snapshot' => 500,
            'request_expires_at' => now()->addHour(),
        ]);
    }

    public function test_unauthorized_users_cannot_access_admin_reviews_or_submit_other_customer_reviews(): void
    {
        $staff = $this->makeUser('staff', '00001');
        $customer1 = $this->makeUser('customer', '00002');
        $customer2 = $this->makeUser('customer', '00003');
        $mistri = $this->makeUser('mistri', '00004');
        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Tap Fix', 'slug' => 'tap-fix', 'pricing_type' => 'fixed', 'base_price' => 500, 'is_active' => true]);
        $booking = $this->makeBooking($customer1, $mistri, $service, BookingStatus::Completed);

        $this->actingAs($staff, 'web')->get('/admin/reviews')->assertForbidden();
        Sanctum::actingAs($staff, ['staff']);
        $this->getJson('/api/v1/admin/reviews')->assertForbidden();

        // Customer2 cannot review Customer1's booking
        Sanctum::actingAs($customer2, ['customer']);
        $this->postJson("/api/v1/customer/bookings/{$booking->id}/review", [
            'rating' => 5,
            'comment' => 'Unauthorized',
        ])->assertForbidden();
    }

    public function test_review_submission_moderation_aggregation_notifications_and_mistri_isolation(): void
    {
        $admin = $this->makeUser('admin', '00011');
        $customer = $this->makeUser('customer', '00012');
        $mistri1 = $this->makeUser('mistri', '00013');
        $mistri2 = $this->makeUser('mistri', '00014');

        $profile1 = MistriProfile::query()->create([
            'user_id' => $mistri1->id,
            'provider_code' => 'MD-REV1',
            'verification_status' => MistriVerificationStatus::Verified,
        ]);

        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Switch Fix', 'slug' => 'switch-fix', 'pricing_type' => 'fixed', 'base_price' => 300, 'is_active' => true]);

        $completedBooking1 = $this->makeBooking($customer, $mistri1, $service, BookingStatus::Completed);
        $completedBooking2 = $this->makeBooking($customer, $mistri1, $service, BookingStatus::Completed);
        $pendingBooking = $this->makeBooking($customer, $mistri1, $service, BookingStatus::Pending);

        Sanctum::actingAs($customer, ['customer']);

        // Cannot review non-completed booking
        $this->postJson("/api/v1/customer/bookings/{$pendingBooking->id}/review", ['rating' => 5])->assertStatus(422);

        // Invalid rating rejected
        $this->postJson("/api/v1/customer/bookings/{$completedBooking1->id}/review", ['rating' => 6])->assertStatus(422);

        // Submit valid review 1 (5 stars) & 2 (3 stars)
        $r1 = $this->postJson("/api/v1/customer/bookings/{$completedBooking1->id}/review", [
            'rating' => 5,
            'comment' => 'Great work!',
            'dimensions' => ['punctuality' => 5, 'quality' => 5],
        ])->assertStatus(201);
        $reviewId1 = (int) $r1->json('data.id');

        // Duplicate review for same booking blocked
        $this->postJson("/api/v1/customer/bookings/{$completedBooking1->id}/review", ['rating' => 4])->assertStatus(422);

        $r2 = $this->postJson("/api/v1/customer/bookings/{$completedBooking2->id}/review", [
            'rating' => 3,
            'comment' => 'Average work.',
        ])->assertStatus(201);
        $reviewId2 = (int) $r2->json('data.id');

        // Customer lists own reviews
        $this->getJson('/api/v1/customer/reviews')->assertOk()->assertJsonPath('data.total', 2);

        // Before approval, Mistri approved rating summary is 0
        Sanctum::actingAs($mistri1, ['mistri']);
        $this->getJson('/api/v1/mistri/reviews/summary')->assertOk()
            ->assertJsonPath('data.total_reviews', 0)
            ->assertJsonPath('data.average_rating', 0);

        // Admin moderates: reject without reason fails; approve review1 -> Mistri gets in-app notification & avg=5.00
        Sanctum::actingAs($admin, ['admin']);
        $this->postJson("/api/v1/admin/reviews/{$reviewId2}/moderate", ['action' => 'reject'])->assertStatus(422);
        $this->postJson("/api/v1/admin/reviews/{$reviewId1}/moderate", ['action' => 'approve'])->assertOk();

        $profile1->refresh();
        $this->assertSame('5.00', (string) $profile1->avg_rating);
        $this->assertSame(1, $profile1->total_reviews);

        // Approve review2 -> avg becomes (5+3)/2 = 4.00, total=2
        $this->postJson("/api/v1/admin/reviews/{$reviewId2}/moderate", ['action' => 'approve'])->assertOk();
        $profile1->refresh();
        $this->assertSame('4.00', (string) $profile1->avg_rating);
        $this->assertSame(2, $profile1->total_reviews);

        // Flag review2 with reason -> excluded from approved aggregates -> avg returns to 5.00, total=1
        $this->postJson("/api/v1/admin/reviews/{$reviewId2}/moderate", [
            'action' => 'flag',
            'reason' => 'Needs verification',
        ])->assertOk();

        $profile1->refresh();
        $this->assertSame('5.00', (string) $profile1->avg_rating);
        $this->assertSame(1, $profile1->total_reviews);

        // Mistri1 sees 1 approved review; Mistri2 sees 0
        Sanctum::actingAs($mistri1, ['mistri']);
        $this->getJson('/api/v1/mistri/reviews')->assertOk()->assertJsonPath('data.total', 1);
        $this->assertSame(2, $mistri1->unreadNotifications()->count());

        Sanctum::actingAs($mistri2, ['mistri']);
        $this->getJson('/api/v1/mistri/reviews')->assertOk()->assertJsonPath('data.total', 0);

        // Livewire UI renders all tabs & moderation
        $this->actingAs($admin, 'web')->get('/admin/reviews')->assertOk();
        Livewire::actingAs($admin)
            ->test(ReviewsIndex::class)
            ->call('switchTab', 'analytics')
            ->assertSee('5.00')
            ->call('switchTab', 'history')
            ->assertSee('Needs verification');

        $this->assertTrue(ActivityLog::query()->where('action', 'review.approved')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'review.flagged')->exists());
    }
}
