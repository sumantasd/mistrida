<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Jobs\SendCustomerBookingFcmJob;
use App\Models\Booking;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\NotificationDeliveryLog;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Booking\BookingService;
use App\Services\Notifications\FirebaseFcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BookingCustomerNotificationPipelineTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $otherCustomer;
    private User $mistri;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->customer = User::factory()->create([
            'name' => 'Customer One',
            'phone' => '9876543210',
            'email' => 'customer1@mistrida.test',
        ]);
        $this->customer->assignRole('customer');

        $this->otherCustomer = User::factory()->create([
            'name' => 'Other Customer',
            'phone' => '9876543211',
            'email' => 'customer2@mistrida.test',
        ]);
        $this->otherCustomer->assignRole('customer');

        $this->mistri = User::factory()->create([
            'name' => 'Partner One',
            'phone' => '9876543212',
            'email' => 'partner1@mistrida.test',
            'status' => 'active',
        ]);
        $this->mistri->assignRole('mistri');

        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'provider_code' => 'MISTRI-TEST-01',
            'is_available' => true,
            'verification_status' => 'verified',
        ]);

        $category = ServiceCategory::query()->create([
            'name' => 'Plumbing',
            'slug' => 'plumbing-notif-test',
            'is_active' => true,
        ]);

        $this->service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair-notif-test',
            'base_price' => 199,
            'inspection_fee' => 49,
            'estimated_duration_minutes' => 45,
            'is_active' => true,
        ]);

        IntegrationSetting::query()->updateOrCreate(
            ['category' => 'push_notification', 'provider_key' => 'firebase_fcm'],
            [
                'is_enabled' => true,
                'public_config' => ['project_id' => 'mistrida-b4611'],
                'encrypted_credentials' => [
                    'project_id' => 'mistrida-b4611',
                    'client_email' => 'fcm@mistrida-b4611.iam.gserviceaccount.com',
                    'private_key' => "-----BEGIN PRIVATE KEY-----\nTEST\n-----END PRIVATE KEY-----",
                ],
            ]
        );
    }

    private function createBooking(BookingStatus $status = BookingStatus::Pending): Booking
    {
        return Booking::query()->create([
            'booking_number' => 'BK-TEST-' . strtoupper(substr(md5(uniqid('', true)), 0, 6)),
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $this->service->id,
            'service_name_snapshot' => $this->service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 199,
            'inspection_fee_snapshot' => 49,
            'estimated_total_snapshot' => 248,
            'status' => $status,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => now()->addMinutes(45)->format('h:i A'),
            'request_expires_at' => now()->addMinutes(30),
            'address_snapshot' => '12 MG Road, Kolkata',
            'problem_description' => 'Leaking tap',
        ]);
    }

    public function test_partner_acceptance_creates_in_app_notification_and_dispatches_push_for_customer(): void
    {
        Bus::fake([SendCustomerBookingFcmJob::class]);

        $device = UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-accept-1',
            'fcm_token' => 'fcm_customer_accept_token_1234567890',
            'is_active' => true,
        ]);

        // Unrelated customer's device must never be targeted
        UserDevice::query()->create([
            'user_id' => $this->otherCustomer->id,
            'platform' => 'android',
            'device_id' => 'other-dev-1',
            'fcm_token' => 'fcm_other_customer_token_1234567890',
            'is_active' => true,
        ]);

        $booking = $this->createBooking(BookingStatus::Pending);

        $confirmed = app(BookingService::class)->acceptBooking($this->mistri, $booking->id);

        $this->assertSame(BookingStatus::Confirmed, $confirmed->status);

        $inAppRow = DB::table('notifications')
            ->where('notifiable_id', $this->customer->id)
            ->first();

        $this->assertNotNull($inAppRow);
        $data = json_decode($inAppRow->data, true);
        $this->assertSame('Booking Confirmed', $data['title']);
        $this->assertSame((string) $booking->id, $data['booking_id']);
        $this->assertSame('confirmed', $data['status']);

        $inAppLog = NotificationDeliveryLog::query()
            ->where('booking_id', $booking->id)
            ->where('channel', 'in_app')
            ->first();

        $this->assertNotNull($inAppLog);
        $this->assertSame($this->customer->id, $inAppLog->recipient_id);
        $this->assertSame($inAppRow->id, $inAppLog->notification_id);
        $this->assertSame('customer', $inAppLog->target_app);

        $pushLog = NotificationDeliveryLog::query()
            ->where('booking_id', $booking->id)
            ->where('channel', 'push')
            ->first();

        $this->assertNotNull($pushLog);
        $this->assertSame($device->id, $pushLog->user_device_id);
        $this->assertSame('queued', $pushLog->status);
        $this->assertSame($inAppRow->id, $pushLog->notification_id);
        $this->assertSame('customer', $pushLog->target_app);

        Bus::assertDispatched(SendCustomerBookingFcmJob::class, function (SendCustomerBookingFcmJob $job) use ($pushLog, $booking) {
            return $job->deliveryLogIds === [$pushLog->id]
                && $job->title === 'Booking Confirmed'
                && ($job->payloadData['booking_id'] ?? null) === (string) $booking->id
                && ($job->payloadData['status'] ?? null) === 'confirmed';
        });
    }

    public function test_missing_fcm_token_logs_failed_push_delivery_without_crashing_acceptance(): void
    {
        Bus::fake([SendCustomerBookingFcmJob::class]);

        $booking = $this->createBooking(BookingStatus::Pending);

        $confirmed = app(BookingService::class)->acceptBooking($this->mistri, $booking->id);

        $this->assertSame(BookingStatus::Confirmed, $confirmed->status);

        $failedLog = NotificationDeliveryLog::query()
            ->where('booking_id', $booking->id)
            ->where('channel', 'push')
            ->first();

        $this->assertNotNull($failedLog);
        $this->assertSame('failed', $failedLog->status);
        $this->assertSame('No active FCM device token registered for this user.', $failedLog->error_message);
        $this->assertSame('customer', $failedLog->target_app);

        Bus::assertNotDispatched(SendCustomerBookingFcmJob::class);
    }

    public function test_only_active_customer_devices_receive_push_logs_and_multiple_active_devices_are_supported(): void
    {
        Bus::fake([SendCustomerBookingFcmJob::class]);

        $activeOne = UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-active-1',
            'fcm_token' => 'fcm_active_1_token_1234567890',
            'is_active' => true,
        ]);

        $activeTwo = UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-active-2',
            'fcm_token' => 'fcm_active_2_token_1234567890',
            'is_active' => true,
        ]);

        $inactive = UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-inactive',
            'fcm_token' => 'fcm_inactive_token_1234567890',
            'is_active' => false,
        ]);

        $booking = $this->createBooking(BookingStatus::Pending);
        app(BookingService::class)->acceptBooking($this->mistri, $booking->id);

        $pushLogs = NotificationDeliveryLog::query()
            ->where('booking_id', $booking->id)
            ->where('channel', 'push')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $pushLogs);
        $this->assertEqualsCanonicalizing(
            [$activeOne->id, $activeTwo->id],
            $pushLogs->pluck('user_device_id')->all()
        );
        $this->assertNotContains($inactive->id, $pushLogs->pluck('user_device_id')->all());

        Bus::assertDispatched(SendCustomerBookingFcmJob::class, function (SendCustomerBookingFcmJob $job) use ($pushLogs) {
            return count($job->deliveryLogIds) === 2
                && empty(array_diff($pushLogs->pluck('id')->all(), $job->deliveryLogIds));
        });
    }

    public function test_duplicate_notification_is_prevented_by_idempotency_key(): void
    {
        Bus::fake([SendCustomerBookingFcmJob::class]);

        UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-idem',
            'fcm_token' => 'fcm_idem_token_1234567890',
            'is_active' => true,
        ]);

        $booking = $this->createBooking(BookingStatus::Confirmed);

        $service = app(BookingService::class);
        $ref = new \ReflectionMethod($service, 'notifyCustomerStatus');
        $ref->setAccessible(true);

        $ref->invoke($service, $booking, 'Booking Confirmed', 'First call');
        $ref->invoke($service, $booking, 'Booking Confirmed', 'Duplicate call');

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->customer->id)->count());
        $this->assertSame(1, NotificationDeliveryLog::query()->where('booking_id', $booking->id)->where('channel', 'in_app')->count());
        $this->assertSame(1, NotificationDeliveryLog::query()->where('booking_id', $booking->id)->where('channel', 'push')->count());
    }

    public function test_after_commit_prevents_fcm_dispatch_when_outer_transaction_rolls_back(): void
    {
        Bus::fake([SendCustomerBookingFcmJob::class]);

        UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-rollback',
            'fcm_token' => 'fcm_rollback_token_1234567890',
            'is_active' => true,
        ]);

        $booking = $this->createBooking(BookingStatus::Pending);

        try {
            DB::transaction(function () use ($booking): void {
                app(BookingService::class)->acceptBooking($this->mistri, $booking->id);
                throw new \RuntimeException('Simulated rollback');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated rollback', $e->getMessage());
        }

        Bus::assertNotDispatched(SendCustomerBookingFcmJob::class);
        $this->assertSame(0, NotificationDeliveryLog::query()->where('booking_id', $booking->id)->count());
    }

    public function test_send_customer_booking_fcm_job_handles_provider_failure_gracefully(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'fake-access-token', 'expires_in' => 3600], 200),
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNREGISTERED', 'message' => 'Requested entity was not found.']], 404),
        ]);

        $device = UserDevice::query()->create([
            'user_id' => $this->customer->id,
            'platform' => 'android',
            'device_id' => 'cust-dev-fail',
            'fcm_token' => 'fcm_unregistered_token_1234567890',
            'is_active' => true,
        ]);

        $booking = $this->createBooking(BookingStatus::Confirmed);

        $log = NotificationDeliveryLog::create([
            'recipient_id' => $this->customer->id,
            'recipient_type' => 'customer',
            'sender_id' => $this->mistri->id,
            'user_device_id' => $device->id,
            'booking_id' => $booking->id,
            'channel' => 'push',
            'notification_type' => 'booking_status',
            'target_app' => 'customer',
            'title' => 'Booking Confirmed',
            'message' => 'Your booking is confirmed.',
            'status' => 'queued',
            'idempotency_key' => "customer_booking.{$booking->id}.confirmed.fcm.{$device->id}",
        ]);

        $mockFcm = $this->createMock(FirebaseFcmService::class);
        $mockFcm->expects($this->once())
            ->method('sendToDevice')
            ->with(
                $this->callback(fn (UserDevice $d) => $d->id === $device->id),
                'Booking Confirmed',
                'Your booking is confirmed.',
                $this->arrayHasKey('booking_id')
            )
            ->willReturn([
                'ok' => false,
                'status' => 'failed',
                'error' => 'Requested entity was not found.',
            ]);

        $job = new SendCustomerBookingFcmJob(
            deliveryLogIds: [$log->id],
            title: 'Booking Confirmed',
            body: 'Your booking is confirmed.',
            payloadData: ['booking_id' => (string) $booking->id],
        );

        $job->handle($mockFcm);

        $freshLog = $log->fresh();
        $this->assertSame('failed', $freshLog->status);
        $this->assertSame('Requested entity was not found.', $freshLog->error_message);
        $this->assertNotNull($freshLog->failed_at);
    }
}
