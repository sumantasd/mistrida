<?php

namespace App\Services\Booking;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\BookingAttachment;
use App\Models\BookingOtp;
use App\Models\BookingReassignment;
use App\Models\BookingStatusHistory;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\NotificationDeliveryLog;
use App\Models\PartnerWalletAccount;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Services\Admin\OffersMarketingService;
use App\Services\Admin\SubscriptionService;
use App\Services\Customer\CustomerAddressService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\PartnerWalletService;
use App\Services\Notifications\PartnerBookingNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingService
{
    private const TIMEZONE = 'Asia/Kolkata';

    private const ALLOWED_ATTACHMENT_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    private const ALLOWED_ATTACHMENT_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(
        private readonly BookingSettingsService $settings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * List eligible, verified, active Mistris for a given service (and optional area/date/time).
     *
     * @return Collection<int, User>
     */
    public function listEligibleMistris(
        int $serviceId,
        ?int $serviceAreaId = null,
        ?string $scheduledDate = null,
        ?string $scheduledTime = null,
        ?User $customer = null,
    ): Collection {
        $service = Service::query()->with('category')->findOrFail($serviceId);
        if (! $service->is_active || ! $service->category?->is_active) {
            throw ValidationException::withMessages(['service_id' => 'Selected service is not active.']);
        }

        $query = User::query()
            ->select(['id', 'name', 'status', 'avatar_path'])
            ->where('status', UserStatus::Active->value)
            ->whereHas('roles', fn ($q) => $q->where('name', 'mistri'))
            ->whereHas('mistriProfile', function ($q) use ($service, $serviceAreaId, $scheduledDate, $scheduledTime): void {
                $q->where('verification_status', MistriVerificationStatus::Verified->value)
                    ->whereHas('categories', fn ($c) => $c->where('service_categories.id', $service->category_id)
                        ->where('mistri_categories.is_active', true));

                if ($serviceAreaId !== null && $serviceAreaId > 0) {
                    $q->whereHas('serviceAreas', fn ($sa) => $sa->where('service_areas.id', $serviceAreaId));
                }

                if ($scheduledDate !== null && trim($scheduledDate) !== '') {
                    $dateStr = CarbonImmutable::parse($scheduledDate, self::TIMEZONE)->toDateString();
                    $q->whereDoesntHave('unavailableDates', fn ($u) => $u->where('start_date', '<=', $dateStr)
                        ->where('end_date', '>=', $dateStr));

                    if ($scheduledTime !== null && trim($scheduledTime) !== '') {
                        $dayOfWeek = CarbonImmutable::parse($dateStr, self::TIMEZONE)->dayOfWeek;
                        $timeStr = CarbonImmutable::parse($scheduledTime, self::TIMEZONE)->format('H:i:s');
                        $q->where(function ($availQ) use ($dayOfWeek, $timeStr): void {
                            $availQ->whereDoesntHave('availabilities')
                                ->orWhereHas('availabilities', fn ($slotQ) => $slotQ->where('day_of_week', $dayOfWeek)
                                    ->where('is_active', true)
                                    ->where('start_time', '<=', $timeStr)
                                    ->where('end_time', '>=', $timeStr));
                        });
                    }
                }
            })
            ->with([
                'mistriProfile:id,user_id,provider_code,bio,experience_years,service_area_summary,avg_rating,total_reviews,total_jobs_completed,verification_status',
            ]);

        $mistris = $query->get();

        if ($customer !== null && app(SubscriptionService::class)->hasBenefit($customer, 'priority_access')) {
            $mistris = $mistris
                ->sortByDesc(fn (User $m) => [
                    (float) ($m->mistriProfile?->avg_rating ?? 0),
                    (int) ($m->mistriProfile?->total_jobs_completed ?? 0),
                ])
                ->values()
                ->each(function (User $m, int $index): void {
                    $rating = (float) ($m->mistriProfile?->avg_rating ?? 0);
                    $m->setAttribute('is_premium_recommended', $rating >= 4.0 || $index === 0);
                });
        }

        return $mistris;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $attachments
     */
    public function createBooking(User $customer, array $data, array $attachments = []): Booking
    {
        if ($customer->status !== UserStatus::Active || ! $customer->hasRole('customer')) {
            throw new AuthorizationException('Only active customers can create booking requests.');
        }

        $service = Service::query()->with(['category', 'addons'])->findOrFail((int) $data['service_id']);
        if (! $service->is_active || ! $service->category?->is_active) {
            throw ValidationException::withMessages(['service_id' => 'Selected service is not currently active.']);
        }

        $mistri = User::query()->with('mistriProfile')->findOrFail((int) $data['mistri_id']);
        $areaId = isset($data['service_area_id']) && $data['service_area_id'] !== '' ? (int) $data['service_area_id'] : null;
        $customerAddressId = isset($data['customer_address_id']) && $data['customer_address_id'] !== '' ? (int) $data['customer_address_id'] : null;
        $customerLat = null;
        $customerLng = null;
        $distanceKm = null;
        $verifiedAddress = null;

        if ($customerAddressId !== null) {
            $verified = app(CustomerAddressService::class)->verifyAddressForCheckout($customer, $customerAddressId);
            $verifiedAddress = $verified['address'];
            $areaId = (int) $verified['service_area']->id;
            $customerLat = $verified['latitude'];
            $customerLng = $verified['longitude'];
            $distanceKm = $verified['distance_km'];
        }

        $scheduledDate = CarbonImmutable::parse((string) $data['scheduled_date'], self::TIMEZONE)->toDateString();
        $scheduledTime = CarbonImmutable::parse((string) $data['scheduled_time'], self::TIMEZONE)->format('H:i:s');
        $scheduledAt = CarbonImmutable::parse("{$scheduledDate} {$scheduledTime}", self::TIMEZONE);
        $nowIst = CarbonImmutable::now(self::TIMEZONE);

        if ($scheduledAt->lte($nowIst)) {
            throw ValidationException::withMessages(['scheduled_date' => 'Scheduled date and time must be in the future (Asia/Kolkata).']);
        }

        if ($scheduledAt->lt($nowIst->addHours(3))) {
            throw ValidationException::withMessages(['scheduled_time' => 'Bookings must be scheduled at least 3 hours in advance (Asia/Kolkata).']);
        }

        $this->assertMistriEligibleForService($mistri, $service, $areaId, $scheduledDate, $scheduledTime);
        $durationMins = max(30, (int) ($service->estimated_duration_mins ?? 60));

        $addonIds = array_values(array_unique(array_map('intval', (array) ($data['addon_ids'] ?? []))));
        $selectedAddons = $this->resolveValidatedServiceAddons($service, $addonIds);

        $mistriConfiguredPrice = $mistri->mistriProfile
            ? MistriServicePrice::query()
                ->where('mistri_profile_id', $mistri->mistriProfile->id)
                ->where('service_id', $service->id)
                ->where('is_active', true)
                ->value('price')
            : null;

        $basePrice = round((float) ($mistriConfiguredPrice !== null && (float) $mistriConfiguredPrice > 0 ? $mistriConfiguredPrice : $service->base_price), 2);
        $inspectionFee = round((float) $service->inspection_fee, 2);
        $addonsTotal = round((float) $selectedAddons->sum(fn (ServiceAddon $a) => (float) $a->price), 2);
        // Include optional inspection fee exactly once in server-calculated payable total
        $estimatedTotal = round($basePrice + $inspectionFee + $addonsTotal, 2);
        $couponCode = isset($data['coupon_code']) && trim((string) $data['coupon_code']) !== '' ? strtoupper(trim((string) $data['coupon_code'])) : null;
        $paymentMethod = (string) ($data['payment_method'] ?? PaymentMethod::CashOnService->value);
        if ($paymentMethod !== PaymentMethod::CashOnService->value) {
            throw ValidationException::withMessages(['payment_method' => 'Only Pay on Service is currently enabled for checkout.']);
        }

        $timeoutMinutes = $this->settings->responseTimeoutMinutes();
        $expiresAt = CarbonImmutable::now(config('app.timezone', self::TIMEZONE))->addMinutes($timeoutMinutes);

        $addressSnapshot = $verifiedAddress !== null
            ? [
                'line_1' => $verifiedAddress->address_line,
                'address_line' => $verifiedAddress->address_line,
                'address_type' => $verifiedAddress->address_type,
                'receiver_name' => $verifiedAddress->recipient_name,
                'receiver_mobile' => $verifiedAddress->phone,
                'house_flat_building' => $verifiedAddress->house_flat_building,
                'street_road' => $verifiedAddress->street_road,
                'area_locality' => $verifiedAddress->area_locality,
                'landmark' => $verifiedAddress->landmark,
                'additional_instructions' => $verifiedAddress->additional_instructions,
                'city' => $verifiedAddress->city,
                'state' => $verifiedAddress->state,
                'pincode' => $verifiedAddress->pincode,
                'resolved_service_area_name' => $verifiedAddress->serviceArea?->name,
            ]
            : (is_array($data['address'] ?? null)
                ? $data['address']
                : ['line_1' => trim((string) ($data['address_line'] ?? ''))]);

        return DB::transaction(function () use (
            $customer,
            $customerAddressId,
            $mistri,
            $service,
            $areaId,
            $customerLat,
            $customerLng,
            $distanceKm,
            $scheduledDate,
            $scheduledTime,
            $durationMins,
            $addressSnapshot,
            $data,
            $basePrice,
            $inspectionFee,
            $addonsTotal,
            $estimatedTotal,
            $couponCode,
            $expiresAt,
            $selectedAddons,
            $attachments
        ): Booking {
            // Lock Mistri profile row to serialize concurrent bookings for the same Mistri & slot
            if ($mistri->mistriProfile) {
                MistriProfile::query()->whereKey($mistri->mistriProfile->id)->lockForUpdate()->first();
            }

            $newStart = CarbonImmutable::parse("{$scheduledDate} {$scheduledTime}", self::TIMEZONE);
            $newEnd = $newStart->addMinutes($durationMins);

            $activeDayBookings = Booking::query()
                ->where('mistri_id', $mistri->id)
                ->whereDate('scheduled_date', $scheduledDate)
                ->whereIn('status', [
                    BookingStatus::Pending->value,
                    BookingStatus::Accepted->value,
                    BookingStatus::Confirmed->value,
                    BookingStatus::InProgress->value,
                ])
                ->get(['scheduled_time', 'estimated_duration_mins']);

            $slotConflict = $activeDayBookings->contains(function (Booking $bk) use ($scheduledDate, $newStart, $newEnd): bool {
                $bStart = CarbonImmutable::parse("{$scheduledDate} {$bk->scheduled_time}", self::TIMEZONE);
                $bEnd = $bStart->addMinutes(max(30, (int) ($bk->estimated_duration_mins ?? 60)));

                return $newStart->lt($bEnd) && $newEnd->gt($bStart);
            });

            if ($slotConflict) {
                throw ValidationException::withMessages([
                    'scheduled_time' => 'Selected Mistri already has an active booking overlapping this date and time.',
                ]);
            }

            $booking = Booking::create([
                'booking_number' => $this->generateUniqueBookingNumber(),
                'customer_id' => $customer->id,
                'customer_address_id' => $customerAddressId,
                'mistri_id' => $mistri->id,
                'service_id' => $service->id,
                'service_area_id' => $areaId,
                'customer_latitude' => $customerLat,
                'customer_longitude' => $customerLng,
                'distance_km_snapshot' => $distanceKm,
                'is_out_of_area' => false,
                'status' => BookingStatus::Pending,
                'is_priority_booking' => app(SubscriptionService::class)->hasBenefit($customer, 'booking_priority'),
                'scheduled_date' => $scheduledDate,
                'scheduled_time' => $scheduledTime,
                'estimated_duration_mins' => $durationMins,
                'address_snapshot' => $addressSnapshot,
                'problem_description' => trim((string) ($data['problem_description'] ?? '')),
                'service_name_snapshot' => $service->name,
                'pricing_type_snapshot' => $service->pricing_type,
                'service_base_price_snapshot' => $basePrice,
                'inspection_fee_snapshot' => $inspectionFee,
                'addons_total_snapshot' => $addonsTotal,
                'estimated_total_snapshot' => $estimatedTotal,
                'request_expires_at' => $expiresAt,
            ]);

            if ($couponCode !== null) {
                $redemption = app(OffersMarketingService::class)->redeemForBooking(
                    $couponCode,
                    $customer,
                    $booking,
                    $service,
                    $estimatedTotal
                );
                $booking->update([
                    'offer_id' => $redemption->offer_id,
                    'coupon_code_snapshot' => $redemption->coupon_code_snapshot,
                    'discount_amount_snapshot' => $redemption->discount_amount,
                    'estimated_total_snapshot' => $redemption->final_amount,
                ]);
            }

            foreach ($selectedAddons as $addon) {
                BookingAddon::create([
                    'booking_id' => $booking->id,
                    'service_addon_id' => $addon->id,
                    'addon_name_snapshot' => $addon->name,
                    'addon_price_snapshot' => $addon->price,
                ]);
            }

            foreach ($attachments as $file) {
                if ($file instanceof UploadedFile) {
                    $this->storeAttachment($booking, $customer, $file);
                }
            }

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => null,
                'to_status' => BookingStatus::Pending->value,
                'changed_by' => $customer->id,
                'remarks' => 'Booking request submitted to selected Mistri',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.created',
                summary: "Created booking [{$booking->booking_number}]",
                actor: $customer,
                subject: $booking,
                newValues: ['status' => BookingStatus::Pending->value, 'notes' => $booking->booking_number],
            );

            // Create Pay on Service (Pending/Unpaid) payment record without triggering online gateways
            app(FinanceService::class)->createPaymentRecord(
                booking: $booking,
                method: PaymentMethod::CashOnService,
                actor: $customer,
                notes: 'Pay on Service selected at booking checkout',
                reuseOpenPending: true
            );

            $loaded = $booking->load(['addons', 'attachments', 'statusHistories', 'payments', 'service:id,name', 'mistri:id,name', 'customer:id,name']);

            if ($loaded->mistri_id) {
                DB::afterCommit(function () use ($loaded): void {
                    app(PartnerBookingNotificationService::class)->notifyNewBooking($loaded, 'created');
                });
            }

            return $loaded;
        });
    }

    public function acceptBooking(User $mistri, int $bookingId): Booking
    {
        return DB::transaction(function () use ($mistri, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            if ($booking->mistri_id !== $mistri->id) {
                throw new AuthorizationException('You cannot accept a booking assigned to another Mistri.');
            }

            $profile = MistriProfile::query()->where('user_id', $mistri->id)->first();
            if ($mistri->status !== UserStatus::Active || $profile === null || ! $profile->isVerified()) {
                throw new AuthorizationException('Your Mistri account must be active and verified to accept bookings.');
            }

            $blockedService = $profile->servicePrices()
                ->where('service_id', $booking->service_id)
                ->where(fn ($q) => $q->where('is_active', false)
                    ->orWhereIn('status', [\App\Models\MistriServicePrice::STATUS_DISABLED, \App\Models\MistriServicePrice::STATUS_REMOVED]))
                ->exists();
            if ($blockedService) {
                throw ValidationException::withMessages([
                    'service_id' => 'This service has been disabled or removed from your account by Admin.',
                ]);
            }

            $walletAccount = PartnerWalletAccount::query()
                ->where('partner_id', $mistri->id)
                ->lockForUpdate()
                ->first();
            if ($walletAccount !== null && (float) $walletAccount->outstanding_balance > 0) {
                throw ValidationException::withMessages([
                    'status' => "You have an outstanding platform commission balance of ₹{$walletAccount->outstanding_balance}. Clear your outstanding balance to accept new bookings.",
                ]);
            }

            if ($booking->status !== BookingStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending bookings can be accepted.']);
            }

            if ($booking->request_expires_at->isPast()) {
                $this->markExpiredInsideTransaction($booking, null, 'Expired before acceptance attempt');

                throw ValidationException::withMessages(['status' => 'This booking request has expired and can no longer be accepted.']);
            }

            $overlapping = Booking::query()
                ->where('mistri_id', $mistri->id)
                ->where('id', '!=', $booking->id)
                ->whereDate('scheduled_date', $booking->scheduled_date->toDateString())
                ->where('scheduled_time', $booking->scheduled_time)
                ->whereIn('status', [
                    BookingStatus::Accepted->value,
                    BookingStatus::Confirmed->value,
                    BookingStatus::OnTheWay->value,
                    BookingStatus::Arrived->value,
                    BookingStatus::InProgress->value,
                    BookingStatus::AwaitingCustomerVerification->value,
                ])
                ->exists();

            if ($overlapping) {
                throw ValidationException::withMessages(['scheduled_time' => 'You already have an accepted or ongoing booking at this time slot.']);
            }

            $now = now();
            $booking->forceFill([
                'status' => BookingStatus::Confirmed,
                'accepted_at' => $now,
                'confirmed_at' => $now,
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::Pending->value,
                'to_status' => BookingStatus::Confirmed->value,
                'changed_by' => $mistri->id,
                'remarks' => 'Accepted and confirmed by selected Mistri',
                'created_at' => $now,
            ]);

            $this->activityLogger->log(
                action: 'booking.accepted',
                summary: "Mistri accepted and confirmed booking [{$booking->booking_number}]",
                actor: $mistri,
                subject: $booking,
                oldValues: ['status' => BookingStatus::Pending->value],
                newValues: ['status' => BookingStatus::Confirmed->value],
            );

            app(BookingOtpService::class)->issueOtp($booking, BookingOtp::PURPOSE_START_JOB);

            $this->notifyCustomerStatus(
                $booking,
                'Booking Confirmed',
                "Your booking {$booking->booking_number} is confirmed! Your Start Job verification code is available in Booking Details."
            );

            return $booking->fresh(['addons', 'statusHistories']);
        });
    }

    public function rejectBooking(User $mistri, int $bookingId, string $reason): Booking
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }

        return DB::transaction(function () use ($mistri, $bookingId, $trimmed): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            if ($booking->mistri_id !== $mistri->id) {
                throw new AuthorizationException('You cannot reject another Mistri\'s booking.');
            }

            if ($booking->status !== BookingStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending bookings can be rejected.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::Rejected,
                'rejected_at' => now(),
                'rejection_reason' => Str::limit($trimmed, 500, ''),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::Pending->value,
                'to_status' => BookingStatus::Rejected->value,
                'changed_by' => $mistri->id,
                'remarks' => Str::limit($trimmed, 500, ''),
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.rejected',
                summary: "Mistri rejected booking [{$booking->booking_number}]",
                actor: $mistri,
                subject: $booking,
                oldValues: ['status' => BookingStatus::Pending->value],
                newValues: ['status' => BookingStatus::Rejected->value, 'reason' => Str::limit($trimmed, 255, '')],
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function confirmBooking(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isCustomerOwner = $booking->customer_id === $actor->id && $actor->hasRole('customer');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.confirm');

            if (! $isCustomerOwner && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to confirm this booking.');
            }

            if ($booking->status !== BookingStatus::Accepted) {
                throw ValidationException::withMessages(['status' => 'Only accepted bookings can be confirmed.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::Confirmed,
                'confirmed_at' => now(),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::Accepted->value,
                'to_status' => BookingStatus::Confirmed->value,
                'changed_by' => $actor->id,
                'remarks' => $isAuthorizedAdmin ? 'Confirmed by Admin' : 'Confirmed by Customer',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.confirmed',
                summary: "Confirmed booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::Accepted->value],
                newValues: ['status' => BookingStatus::Confirmed->value],
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function canStartJourney(Booking $booking): bool
    {
        if (! in_array($booking->status, [BookingStatus::Accepted, BookingStatus::Confirmed], true)) {
            return false;
        }

        if ($booking->scheduled_date === null || ! $booking->scheduled_time) {
            return false;
        }

        $scheduledAt = CarbonImmutable::parse(
            "{$booking->scheduled_date->toDateString()} {$booking->scheduled_time}",
            self::TIMEZONE
        );

        return CarbonImmutable::now(self::TIMEZONE)->gte($scheduledAt->subHours(2));
    }

    public function startJourney(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isAssignedMistri = $booking->mistri_id === $actor->id && $actor->hasRole('mistri');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

            if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to start journey for this booking.');
            }

            if (! in_array($booking->status, [BookingStatus::Accepted, BookingStatus::Confirmed], true)) {
                throw ValidationException::withMessages(['status' => 'Only accepted or confirmed bookings can start a journey.']);
            }

            if (! $this->canStartJourney($booking)) {
                $scheduledAt = CarbonImmutable::parse(
                    "{$booking->scheduled_date->toDateString()} {$booking->scheduled_time}",
                    self::TIMEZONE
                );

                throw ValidationException::withMessages([
                    'status' => "Journey can only be started within 2 hours of the scheduled time ({$scheduledAt->format('d M Y, h:i A')} IST).",
                ]);
            }

            $fromStatus = $booking->status->value;
            $booking->forceFill([
                'status' => BookingStatus::OnTheWay,
                'journey_started_at' => now(),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => $fromStatus,
                'to_status' => BookingStatus::OnTheWay->value,
                'changed_by' => $actor->id,
                'remarks' => 'Mistri started journey to customer location',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.journey_started',
                summary: "Mistri started journey for booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => $fromStatus],
                newValues: ['status' => BookingStatus::OnTheWay->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Mistri is on the way',
                "Your Mistri has started the journey for booking {$booking->booking_number}."
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function markArrived(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isAssignedMistri = $booking->mistri_id === $actor->id && $actor->hasRole('mistri');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

            if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to mark arrival for this booking.');
            }

            if ($booking->status !== BookingStatus::OnTheWay) {
                throw ValidationException::withMessages(['status' => 'Arrival can only be marked after starting the journey.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::Arrived,
                'arrived_at' => now(),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::OnTheWay->value,
                'to_status' => BookingStatus::Arrived->value,
                'changed_by' => $actor->id,
                'remarks' => 'Mistri arrived at customer location',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.arrived',
                summary: "Mistri arrived at location for booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::OnTheWay->value],
                newValues: ['status' => BookingStatus::Arrived->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Mistri has arrived',
                "Your Mistri has arrived at your service location for booking {$booking->booking_number}."
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function startJob(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isAssignedMistri = $booking->mistri_id === $actor->id && $actor->hasRole('mistri');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

            if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to start job for this booking.');
            }

            if ($booking->status !== BookingStatus::Arrived) {
                throw ValidationException::withMessages(['status' => 'Job can only be started after marking arrival at the customer location.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::InProgress,
                'started_at' => now(),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::Arrived->value,
                'to_status' => BookingStatus::InProgress->value,
                'changed_by' => $actor->id,
                'remarks' => 'Work started at customer location',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.job_started',
                summary: "Started job for booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::Arrived->value],
                newValues: ['status' => BookingStatus::InProgress->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Work Started',
                "Your Mistri has started work on booking {$booking->booking_number}."
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function startBooking(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isAssignedMistri = $booking->mistri_id === $actor->id && $actor->hasRole('mistri');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

            if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to start this booking.');
            }

            if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Arrived], true)) {
                throw ValidationException::withMessages(['status' => 'Only confirmed or arrived bookings can be started.']);
            }

            $fromStatus = $booking->status->value;
            $booking->forceFill([
                'status' => BookingStatus::InProgress,
                'started_at' => now(),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => $fromStatus,
                'to_status' => BookingStatus::InProgress->value,
                'changed_by' => $actor->id,
                'remarks' => 'Service started',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.started',
                summary: "Started booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => $fromStatus],
                newValues: ['status' => BookingStatus::InProgress->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Work Started',
                "Your Mistri has started work on booking {$booking->booking_number}."
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    private function notifyCustomerStatus(Booking $booking, string $title, string $message): void
    {
        $idempotencyKey = "booking.{$booking->id}.{$booking->status->value}";
        if (NotificationDeliveryLog::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $actionUrl = route('customer.bookings.show', $booking);
        $notificationId = (string) \Illuminate\Support\Str::uuid();
        $now = now();

        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\BookingStatusNotification',
            'notifiable_type' => \App\Models\User::class,
            'notifiable_id' => $booking->customer_id,
            'data' => json_encode([
                'title' => $title,
                'message' => $message,
                'body' => $message,
                'type' => 'booking_status',
                'booking_id' => (string) $booking->id,
                'booking_number' => (string) $booking->booking_number,
                'status' => $booking->status->value,
                'deep_link' => $actionUrl,
                'action_url' => $actionUrl,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        NotificationDeliveryLog::create([
            'notification_id' => $notificationId,
            'recipient_id' => $booking->customer_id,
            'recipient_type' => 'customer',
            'sender_id' => $booking->mistri_id,
            'booking_id' => $booking->id,
            'channel' => 'in_app',
            'notification_type' => 'booking_status',
            'target_app' => 'customer',
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'status' => 'delivered',
            'idempotency_key' => $idempotencyKey,
            'sent_at' => $now,
            'delivered_at' => $now,
        ]);

        DB::afterCommit(function () use ($booking, $title, $message, $notificationId, $actionUrl): void {
            try {
                $fcmService = app(\App\Services\Notifications\FirebaseFcmService::class);
                $fcmSetting = $fcmService->getSetting();
                if (! $fcmSetting || ! $fcmSetting->is_enabled || ! $fcmService->isConfigured()) {
                    return;
                }

                $devices = \App\Models\UserDevice::query()
                    ->where('user_id', $booking->customer_id)
                    ->where('is_active', true)
                    ->whereNotNull('fcm_token')
                    ->where('fcm_token', '!=', '')
                    ->get();

                if ($devices->isEmpty()) {
                    $missingTokenKey = "customer_booking.{$booking->id}.{$booking->status->value}.fcm.no_device";
                    if (! NotificationDeliveryLog::query()->where('idempotency_key', $missingTokenKey)->exists()) {
                        NotificationDeliveryLog::create([
                            'notification_id' => $notificationId,
                            'recipient_id' => $booking->customer_id,
                            'recipient_type' => 'customer',
                            'sender_id' => $booking->mistri_id,
                            'booking_id' => $booking->id,
                            'channel' => 'push',
                            'notification_type' => 'booking_status',
                            'target_app' => 'customer',
                            'title' => $title,
                            'message' => $message,
                            'action_url' => $actionUrl,
                            'status' => 'failed',
                            'error_message' => 'No active FCM device token registered for this user.',
                            'idempotency_key' => $missingTokenKey,
                            'failed_at' => now(),
                        ]);
                    }

                    return;
                }

                $logIds = [];
                foreach ($devices as $device) {
                    $fcmKey = "customer_booking.{$booking->id}.{$booking->status->value}.fcm.{$device->id}";
                    if (NotificationDeliveryLog::query()->where('idempotency_key', $fcmKey)->exists()) {
                        continue;
                    }

                    $log = NotificationDeliveryLog::create([
                        'notification_id' => $notificationId,
                        'recipient_id' => $booking->customer_id,
                        'recipient_type' => 'customer',
                        'sender_id' => $booking->mistri_id,
                        'user_device_id' => $device->id,
                        'booking_id' => $booking->id,
                        'channel' => 'push',
                        'notification_type' => 'booking_status',
                        'target_app' => 'customer',
                        'title' => $title,
                        'message' => $message,
                        'action_url' => $actionUrl,
                        'status' => 'queued',
                        'idempotency_key' => $fcmKey,
                    ]);

                    $logIds[] = $log->id;
                }

                if ($logIds !== []) {
                    \App\Jobs\SendCustomerBookingFcmJob::dispatch(
                        deliveryLogIds: $logIds,
                        title: $title,
                        body: $message,
                        payloadData: [
                            'type' => 'booking_status',
                            'booking_id' => (string) $booking->id,
                            'booking_number' => (string) $booking->booking_number,
                            'status' => $booking->status->value,
                            'deep_link' => $actionUrl,
                            'action_url' => $actionUrl,
                        ],
                    );
                }
            } catch (\Throwable) {
                // Never fail booking transitions on push notification dispatch errors.
            }
        });
    }

    public function startJobWithOtp(User $actor, int $bookingId, string $otp): Booking
    {
        $preCheck = Booking::query()->findOrFail($bookingId);
        $isAssignedMistri = $preCheck->mistri_id === $actor->id && $actor->hasRole('mistri');
        $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

        if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
            throw new AuthorizationException('Unauthorized to start job for this booking.');
        }

        if ($preCheck->status !== BookingStatus::Arrived) {
            throw ValidationException::withMessages(['status' => 'Job can only be started after marking arrival at the customer location.']);
        }

        app(BookingOtpService::class)->verifyAndConsume(
            $preCheck,
            $actor,
            BookingOtp::PURPOSE_START_JOB,
            $otp
        );

        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            if ($booking->status !== BookingStatus::Arrived) {
                throw ValidationException::withMessages(['status' => 'Job can only be started after marking arrival at the customer location.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::InProgress,
                'started_at' => now(),
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::Arrived->value,
                'to_status' => BookingStatus::InProgress->value,
                'changed_by' => $actor->id,
                'remarks' => 'Start Job OTP verified; work started',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.job_started',
                summary: "Verified Start Job OTP and started booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::Arrived->value],
                newValues: ['status' => BookingStatus::InProgress->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Work Started',
                "Your Mistri has started work on booking {$booking->booking_number}."
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function requestCompletionVerification(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isAssignedMistri = $booking->mistri_id === $actor->id && $actor->hasRole('mistri');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

            if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to request completion for this booking.');
            }

            if ($booking->status !== BookingStatus::InProgress) {
                throw ValidationException::withMessages(['status' => 'Completion verification can only be requested while work is in progress.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::AwaitingCustomerVerification,
                'completion_requested_at' => now(),
            ])->save();

            app(BookingOtpService::class)->issueOtp($booking, BookingOtp::PURPOSE_COMPLETE_JOB, 10);

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::InProgress->value,
                'to_status' => BookingStatus::AwaitingCustomerVerification->value,
                'changed_by' => $actor->id,
                'remarks' => 'Mistri requested customer completion verification',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.completion_requested',
                summary: "Mistri requested completion verification for booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::InProgress->value],
                newValues: ['status' => BookingStatus::AwaitingCustomerVerification->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Awaiting Customer Verification',
                "Mistri has requested job completion verification for booking {$booking->booking_number}. Check the work and share your Completion Verification Code."
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function completeJobWithOtp(User $actor, int $bookingId, string $otp): Booking
    {
        $preCheck = Booking::query()->findOrFail($bookingId);
        $isAssignedMistri = $preCheck->mistri_id === $actor->id && $actor->hasRole('mistri');
        $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

        if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
            throw new AuthorizationException('Unauthorized to complete this booking.');
        }

        if ($preCheck->status !== BookingStatus::AwaitingCustomerVerification) {
            throw ValidationException::withMessages(['status' => 'Booking must be awaiting customer verification before completion.']);
        }

        app(BookingOtpService::class)->verifyAndConsume(
            $preCheck,
            $actor,
            BookingOtp::PURPOSE_COMPLETE_JOB,
            $otp
        );

        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            if ($booking->status !== BookingStatus::AwaitingCustomerVerification) {
                throw ValidationException::withMessages(['status' => 'Booking must be awaiting customer verification before completion.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::Completed,
                'completed_at' => now(),
            ])->save();

            MistriProfile::query()
                ->where('user_id', $booking->mistri_id)
                ->increment('total_jobs_completed');

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::AwaitingCustomerVerification->value,
                'to_status' => BookingStatus::Completed->value,
                'changed_by' => $actor->id,
                'remarks' => 'Completion OTP verified; service completed',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.completed',
                summary: "Verified Completion OTP and completed booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::AwaitingCustomerVerification->value],
                newValues: ['status' => BookingStatus::Completed->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Work Completed',
                "Your Mistri has completed booking {$booking->booking_number}."
            );

            app(PartnerWalletService::class)->settleBookingCommission($booking, $actor);

            return $booking->fresh(['statusHistories', 'commissionLedger']);
        });
    }

    public function refreshCustomerOtp(User $customer, int $bookingId, string $purpose): BookingOtp
    {
        $booking = Booking::query()->findOrFail($bookingId);
        if ((int) $booking->customer_id !== (int) $customer->id || ! $customer->hasRole('customer')) {
            throw new AuthorizationException('Only the booking owner can refresh verification codes.');
        }

        if ($purpose === BookingOtp::PURPOSE_START_JOB) {
            if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::OnTheWay, BookingStatus::Arrived], true)) {
                throw ValidationException::withMessages(['status' => 'Start Job code is no longer active for this booking.']);
            }

            return app(BookingOtpService::class)->issueOtp($booking, BookingOtp::PURPOSE_START_JOB, 10);
        }

        if ($purpose === BookingOtp::PURPOSE_COMPLETE_JOB) {
            if ($booking->status !== BookingStatus::AwaitingCustomerVerification) {
                throw ValidationException::withMessages(['status' => 'Completion code can only be refreshed while awaiting verification.']);
            }

            return app(BookingOtpService::class)->issueOtp($booking, BookingOtp::PURPOSE_COMPLETE_JOB, 10);
        }

        throw ValidationException::withMessages(['purpose' => 'Invalid verification code purpose.']);
    }

    public function completeBooking(User $actor, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isAssignedMistri = $booking->mistri_id === $actor->id && $actor->hasRole('mistri');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.update');

            if (! $isAssignedMistri && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to complete this booking.');
            }

            if ($booking->status !== BookingStatus::InProgress) {
                throw ValidationException::withMessages(['status' => 'Only in-progress bookings can be marked completed.']);
            }

            $booking->forceFill([
                'status' => BookingStatus::Completed,
                'completed_at' => now(),
            ])->save();

            MistriProfile::query()
                ->where('user_id', $booking->mistri_id)
                ->increment('total_jobs_completed');

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::InProgress->value,
                'to_status' => BookingStatus::Completed->value,
                'changed_by' => $actor->id,
                'remarks' => 'Service completed',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.completed',
                summary: "Completed booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => BookingStatus::InProgress->value],
                newValues: ['status' => BookingStatus::Completed->value],
            );

            $this->notifyCustomerStatus(
                $booking,
                'Work Completed',
                "Your Mistri has completed booking {$booking->booking_number}."
            );

            app(PartnerWalletService::class)->settleBookingCommission($booking, $actor);

            return $booking->fresh(['statusHistories', 'commissionLedger']);
        });
    }

    public function cancelBooking(User $actor, int $bookingId, string $reason): Booking
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['reason' => 'A cancellation reason is required.']);
        }

        return DB::transaction(function () use ($actor, $bookingId, $trimmed): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            $isCustomerOwner = $booking->customer_id === $actor->id && $actor->hasRole('customer');
            $isAuthorizedAdmin = $this->isActiveAdminWithPermission($actor, 'bookings.cancel');

            if (! $isCustomerOwner && ! $isAuthorizedAdmin) {
                throw new AuthorizationException('Unauthorized to cancel this booking.');
            }

            $cancellable = [BookingStatus::Pending, BookingStatus::Accepted, BookingStatus::Confirmed];
            if (! in_array($booking->status, $cancellable, true)) {
                throw ValidationException::withMessages(['status' => 'This booking can no longer be cancelled.']);
            }

            $oldStatus = $booking->status->value;

            $booking->forceFill([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => Str::limit($trimmed, 500, ''),
                'cancelled_by' => $actor->id,
            ])->save();

            app(OffersMarketingService::class)->releaseBookingRedemption($booking);

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => $oldStatus,
                'to_status' => BookingStatus::Cancelled->value,
                'changed_by' => $actor->id,
                'remarks' => Str::limit($trimmed, 500, ''),
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.cancelled',
                summary: "Cancelled booking [{$booking->booking_number}]",
                actor: $actor,
                subject: $booking,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => BookingStatus::Cancelled->value, 'reason' => Str::limit($trimmed, 255, '')],
            );

            return $booking->fresh(['statusHistories']);
        });
    }

    public function reassignBookingWithConsent(
        User $admin,
        int $bookingId,
        int $newMistriUserId,
        bool $customerConsentRecorded,
        string $consentMethod,
        string $consentNotes = '',
    ): Booking {
        if (! $this->isActiveAdminWithPermission($admin, 'bookings.reassign')) {
            throw new AuthorizationException('Unauthorized to reassign bookings.');
        }

        if (! $customerConsentRecorded || trim($consentMethod) === '') {
            throw ValidationException::withMessages([
                'customerConsent' => 'Explicit recorded customer consent and consent method are mandatory for reassignment.',
            ]);
        }

        return DB::transaction(function () use ($admin, $bookingId, $newMistriUserId, $consentMethod, $consentNotes): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $reassignable = [BookingStatus::Pending, BookingStatus::Rejected, BookingStatus::Expired];

            if (! in_array($booking->status, $reassignable, true)) {
                throw ValidationException::withMessages(['status' => 'Only pending, rejected, or expired bookings can be reassigned.']);
            }

            if ($booking->mistri_id === $newMistriUserId) {
                throw ValidationException::withMessages(['newMistriId' => 'Please select a different eligible Mistri.']);
            }

            $service = Service::query()->with('category')->findOrFail($booking->service_id);
            $newMistri = User::query()->with('mistriProfile')->findOrFail($newMistriUserId);

            $this->assertMistriEligibleForService(
                $newMistri,
                $service,
                $booking->service_area_id,
                $booking->scheduled_date?->toDateString(),
                $booking->scheduled_time
            );

            $oldMistriId = $booking->mistri_id;
            $oldStatus = $booking->status->value;
            $newExpiry = CarbonImmutable::now(config('app.timezone', self::TIMEZONE))->addMinutes($this->settings->responseTimeoutMinutes());

            BookingReassignment::create([
                'booking_id' => $booking->id,
                'from_mistri_id' => $oldMistriId,
                'to_mistri_id' => $newMistri->id,
                'reassigned_by' => $admin->id,
                'customer_consent_recorded' => true,
                'customer_consent_at' => now(),
                'consent_method' => Str::limit(trim($consentMethod), 60, ''),
                'consent_notes' => trim($consentNotes) !== '' ? Str::limit(trim($consentNotes), 500, '') : null,
                'created_at' => now(),
            ]);

            $booking->forceFill([
                'mistri_id' => $newMistri->id,
                'status' => BookingStatus::Pending,
                'request_expires_at' => $newExpiry,
                'rejected_at' => null,
                'rejection_reason' => null,
                'expired_at' => null,
            ])->save();

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => $oldStatus,
                'to_status' => BookingStatus::Pending->value,
                'changed_by' => $admin->id,
                'remarks' => "Reassigned to Mistri #{$newMistri->id} with recorded customer consent ({$consentMethod})",
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'booking.reassigned',
                summary: "Reassigned booking [{$booking->booking_number}] with customer consent",
                actor: $admin,
                subject: $booking,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => BookingStatus::Pending->value, 'notes' => "Consent: {$consentMethod}"],
            );

            $reassigned = $booking->fresh(['reassignments', 'statusHistories', 'mistri:id,name', 'service:id,name']);

            if ($reassigned && $reassigned->mistri_id) {
                DB::afterCommit(function () use ($reassigned): void {
                    app(PartnerBookingNotificationService::class)->notifyNewBooking($reassigned, 'assigned');
                });
            }

            return $reassigned;
        });
    }

    public function expirePendingBookings(): int
    {
        $expiredIds = Booking::query()
            ->where('status', BookingStatus::Pending->value)
            ->where('request_expires_at', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($expiredIds as $id) {
            DB::transaction(function () use ($id, &$count): void {
                $booking = Booking::query()->lockForUpdate()->find($id);
                if ($booking === null || $booking->status !== BookingStatus::Pending || $booking->request_expires_at->isFuture()) {
                    return;
                }

                $this->markExpiredInsideTransaction($booking, null, '60-minute response window elapsed');
                $count++;
            });
        }

        return $count;
    }

    public function paginateForAdmin(
        User $actor,
        string $search = '',
        string $status = '',
        ?int $serviceId = null,
        ?int $customerId = null,
        ?int $mistriId = null,
        string $dateFrom = '',
        string $dateTo = '',
        int $perPage = 10,
    ): LengthAwarePaginator {
        if (! $this->isActiveAdminWithPermission($actor, 'bookings.view')) {
            throw new AuthorizationException('Unauthorized to view bookings.');
        }

        return Booking::query()
            ->with([
                'customer:id,name,phone',
                'mistri:id,name,phone',
                'mistri.mistriProfile:id,user_id,provider_code',
                'service:id,name',
            ])
            ->when(trim($search) !== '', function ($q) use ($search): void {
                $t = trim($search);
                $q->where('booking_number', 'like', '%'.$t.'%')
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.$t.'%')->orWhere('phone', 'like', '%'.$t.'%'))
                    ->orWhereHas('mistri', fn ($m) => $m->where('name', 'like', '%'.$t.'%')->orWhere('phone', 'like', '%'.$t.'%'));
            })
            ->when(BookingStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->when($serviceId !== null && $serviceId > 0, fn ($q) => $q->where('service_id', $serviceId))
            ->when($customerId !== null && $customerId > 0, fn ($q) => $q->where('customer_id', $customerId))
            ->when($mistriId !== null && $mistriId > 0, fn ($q) => $q->where('mistri_id', $mistriId))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('scheduled_date', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('scheduled_date', '<=', $dateTo))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function streamAttachment(User $actor, int $attachmentId, bool $download = false): StreamedResponse
    {
        $attachment = BookingAttachment::query()->with('booking')->findOrFail($attachmentId);
        $booking = $attachment->booking;

        $allowed = ($booking->customer_id === $actor->id)
            || ($booking->mistri_id === $actor->id)
            || $this->isActiveAdminWithPermission($actor, 'bookings.view');

        if (! $allowed) {
            throw new AuthorizationException('Unauthorized to access this booking attachment.');
        }

        $path = $attachment->file_path;
        if (
            $attachment->disk !== 'local'
            || str_contains($path, '..')
            || ! str_starts_with($path, 'bookings/')
            || ! Storage::disk('local')->exists($path)
        ) {
            abort(404, 'Attachment not found.');
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $attachment->original_name) ?: 'attachment';
        $disposition = $download ? 'attachment' : 'inline';

        return Storage::disk('local')->response($path, $safeName, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function assertMistriEligibleForService(
        User $mistri,
        Service $service,
        ?int $areaId,
        ?string $scheduledDate,
        ?string $scheduledTime,
    ): void {
        $profile = $mistri->mistriProfile;

        if ($mistri->status !== UserStatus::Active || ! $mistri->hasRole('mistri') || $profile === null || ! $profile->isVerified()) {
            throw ValidationException::withMessages(['mistri_id' => 'Selected Mistri is not active and verified.']);
        }

        if ($profile->is_available === false) {
            throw ValidationException::withMessages(['mistri_id' => 'Selected Mistri is currently unavailable for bookings.']);
        }

        if (app(PartnerWalletService::class)->hasOutstandingBalance($mistri->id)) {
            throw ValidationException::withMessages([
                'mistri_id' => 'Selected Mistri is temporarily unavailable due to pending platform commission settlement.',
            ]);
        }

        $hasCategory = $profile->categories()
            ->where('service_categories.id', $service->category_id)
            ->where('mistri_categories.is_active', true)
            ->exists();

        if (! $hasCategory) {
            throw ValidationException::withMessages(['mistri_id' => 'Selected Mistri is not assigned to this service category.']);
        }

        $blockedService = $profile->servicePrices()
            ->where('service_id', $service->id)
            ->where(fn ($q) => $q->where('is_active', false)
                ->orWhereIn('status', [\App\Models\MistriServicePrice::STATUS_DISABLED, \App\Models\MistriServicePrice::STATUS_REMOVED]))
            ->exists();

        if ($blockedService) {
            throw ValidationException::withMessages(['mistri_id' => 'Selected Mistri is not currently active for this service.']);
        }

        $requiredSkills = app(AvailableMistriService::class)->resolveRequiredSkillIds($service);
        if ($requiredSkills->isNotEmpty()) {
            $hasSkill = $profile->skills()
                ->whereIn('skills.id', $requiredSkills)
                ->where('skills.is_active', true)
                ->exists();

            if (! $hasSkill) {
                throw ValidationException::withMessages(['mistri_id' => 'Selected Mistri does not have the required skill for this service.']);
            }
        }

        if ($areaId === null) {
            throw ValidationException::withMessages(['service_area_id' => 'A verified service area is required for booking.']);
        }

        $hasArea = $profile->serviceAreas()
            ->where('service_areas.id', $areaId)
            ->where('service_areas.is_active', true)
            ->exists();
        if (! $hasArea) {
            throw ValidationException::withMessages(['service_area_id' => 'Selected Mistri does not serve this area.']);
        }

        if ($scheduledDate !== null) {
            $nowIst = CarbonImmutable::now(self::TIMEZONE);
            $dateObj = CarbonImmutable::parse($scheduledDate, self::TIMEZONE);
            if ($scheduledTime !== null) {
                if (CarbonImmutable::parse("{$dateObj->toDateString()} {$scheduledTime}", self::TIMEZONE)->lte($nowIst)) {
                    throw ValidationException::withMessages(['scheduled_time' => 'Selected time slot is in the past and cannot be booked.']);
                }
            } elseif ($dateObj->endOfDay()->lt($nowIst)) {
                throw ValidationException::withMessages(['scheduled_date' => 'Selected booking date cannot be in the past.']);
            }

            $onLeave = $profile->unavailableDates()
                ->whereDate('start_date', '<=', $scheduledDate)
                ->whereDate('end_date', '>=', $scheduledDate)
                ->exists();

            if ($onLeave) {
                throw ValidationException::withMessages(['scheduled_date' => 'Selected Mistri is unavailable on this date.']);
            }

            if ($scheduledTime !== null && $profile->availabilities()->exists()) {
                $slotCheck = app(AvailableMistriService::class)->availableSlotsForDate($profile, $scheduledDate, $service);
                $hhmm = substr($scheduledTime, 0, 5);
                if (! $slotCheck['available'] || ! in_array($hhmm, $slotCheck['slots'], true)) {
                    throw ValidationException::withMessages([
                        'scheduled_time' => $slotCheck['reason'] ?? 'Selected Mistri is not available at this scheduled time.',
                    ]);
                }
            }
        }
    }

    /**
     * @param  list<int>  $addonIds
     * @return Collection<int, ServiceAddon>
     */
    private function resolveValidatedServiceAddons(Service $service, array $addonIds): Collection
    {
        if ($addonIds === []) {
            return collect();
        }

        $valid = $service->addons()
            ->whereIn('service_addons.id', $addonIds)
            ->where('service_addons.is_active', true)
            ->where('service_addon_assignments.is_active', true)
            ->get();

        if ($valid->count() !== count($addonIds)) {
            throw ValidationException::withMessages(['addon_ids' => 'One or more selected add-ons are invalid or inactive for this service.']);
        }

        return $valid;
    }

    private function storeAttachment(Booking $booking, User $actor, UploadedFile $file): void
    {
        $mime = $file->getMimeType() ?? '';
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($mime, self::ALLOWED_ATTACHMENT_MIME, true) || ! in_array($ext, self::ALLOWED_ATTACHMENT_EXT, true)) {
            throw ValidationException::withMessages(['attachments' => 'Only JPG, PNG, and WEBP attachments are allowed.']);
        }

        $filename = Str::uuid()->toString().'.'.$ext;
        $path = Storage::disk('local')->putFileAs("bookings/{$booking->id}", $file, $filename);

        if ($path === false) {
            throw ValidationException::withMessages(['attachments' => 'Failed to store booking attachment.']);
        }

        BookingAttachment::create([
            'booking_id' => $booking->id,
            'uploaded_by' => $actor->id,
            'disk' => 'local',
            'file_path' => $path,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
            'mime_type' => $mime,
            'file_size' => (int) $file->getSize(),
        ]);
    }

    private function markExpiredInsideTransaction(Booking $booking, ?User $actor, string $remarks): void
    {
        $booking->forceFill([
            'status' => BookingStatus::Expired,
            'expired_at' => now(),
        ])->save();

        BookingStatusHistory::create([
            'booking_id' => $booking->id,
            'from_status' => BookingStatus::Pending->value,
            'to_status' => BookingStatus::Expired->value,
            'changed_by' => $actor?->id,
            'remarks' => $remarks,
            'created_at' => now(),
        ]);

        $this->activityLogger->log(
            action: 'booking.expired',
            summary: "Expired booking [{$booking->booking_number}]",
            actor: $actor,
            subject: $booking,
            oldValues: ['status' => BookingStatus::Pending->value],
            newValues: ['status' => BookingStatus::Expired->value],
        );
    }

    private function generateUniqueBookingNumber(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $candidate = 'BK-'.CarbonImmutable::now(self::TIMEZONE)->format('ymd').'-'.strtoupper(Str::random(5));
            if (! Booking::query()->where('booking_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'BK-'.strtoupper(Str::ulid()->toBase32());
    }

    public function isActiveAdminWithPermission(User $actor, string $permission): bool
    {
        return $actor->status === UserStatus::Active
            && $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            && $actor->can($permission);
    }
}
