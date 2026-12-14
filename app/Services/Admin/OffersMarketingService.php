<?php

namespace App\Services\Admin;

use App\Models\Booking;
use App\Models\MarketingCampaign;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\PromotionalBanner;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OffersMarketingService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected NotificationManagementService $notificationService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateOffers(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Offer::query()->with('creator:id,name')->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if (($type = trim((string) ($filters['offer_type'] ?? ''))) !== '') {
            $query->where('offer_type', $type);
        }

        if (($status = (string) ($filters['status'] ?? '')) !== '') {
            $query->where('is_active', $status === 'active');
        }

        if (($validity = (string) ($filters['validity'] ?? '')) !== '') {
            $now = now();
            if ($validity === 'valid') {
                $query->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now));
            } elseif ($validity === 'expired') {
                $query->whereNotNull('expires_at')->where('expires_at', '<', $now);
            }
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveOffer(array $data, User $actor, ?Offer $offer = null): Offer
    {
        $code = strtoupper(trim((string) $data['code']));
        $type = (string) $data['offer_type'];
        $discountValue = round((float) $data['discount_value'], 2);
        $minAmount = round(max(0, (float) ($data['min_booking_amount'] ?? 0)), 2);
        $maxDiscount = isset($data['max_discount_amount']) && $data['max_discount_amount'] !== ''
            ? round((float) $data['max_discount_amount'], 2)
            : null;

        if (! in_array($type, ['percentage', 'fixed'], true)) {
            throw ValidationException::withMessages(['offer_type' => 'Offer type must be percentage or fixed.']);
        }

        if ($type === 'percentage' && ($discountValue <= 0 || $discountValue > 100)) {
            throw ValidationException::withMessages(['discount_value' => 'Percentage discount must be between 0.01 and 100.']);
        }

        if ($type === 'fixed' && $discountValue <= 0) {
            throw ValidationException::withMessages(['discount_value' => 'Fixed discount must be greater than zero.']);
        }

        $startsAt = ! empty($data['starts_at']) ? CarbonImmutable::parse((string) $data['starts_at'], self::TIMEZONE)->utc() : null;
        $expiresAt = ! empty($data['expires_at']) ? CarbonImmutable::parse((string) $data['expires_at'], self::TIMEZONE)->utc() : null;

        if ($startsAt && $expiresAt && $expiresAt->lte($startsAt)) {
            throw ValidationException::withMessages(['expires_at' => 'Expiry date must be after start date.']);
        }

        $duplicate = Offer::query()
            ->where('code', $code)
            ->when($offer !== null, fn ($q) => $q->whereKeyNot($offer->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['code' => "Offer code '{$code}' already exists."]);
        }

        $payload = [
            'title' => trim((string) $data['title']),
            'code' => $code,
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'offer_type' => $type,
            'discount_value' => $discountValue,
            'min_booking_amount' => $minAmount,
            'max_discount_amount' => $type === 'percentage' ? $maxDiscount : null,
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'usage_limit' => ! empty($data['usage_limit']) ? (int) $data['usage_limit'] : null,
            'per_customer_limit' => ! empty($data['per_customer_limit']) ? (int) $data['per_customer_limit'] : null,
            'applicable_category_ids' => ! empty($data['applicable_category_ids']) ? array_values(array_map('intval', (array) $data['applicable_category_ids'])) : null,
            'applicable_service_ids' => ! empty($data['applicable_service_ids']) ? array_values(array_map('intval', (array) $data['applicable_service_ids'])) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'is_premium_only' => (bool) ($data['is_premium_only'] ?? false),
        ];

        if ($offer === null) {
            $payload['created_by'] = $actor->id;
            $created = Offer::query()->create($payload);

            $this->activityLogger->log(
                action: 'offer.created',
                summary: "Created offer '{$created->code}'",
                actor: $actor,
                subject: $created,
                newValues: ['name' => $created->code, 'is_active' => $created->is_active]
            );

            return $created;
        }

        $offer->update($payload);

        $this->activityLogger->log(
            action: 'offer.updated',
            summary: "Updated offer '{$offer->code}'",
            actor: $actor,
            subject: $offer,
            newValues: ['name' => $offer->code, 'is_active' => $offer->is_active]
        );

        return $offer->fresh();
    }

    public function toggleOfferStatus(Offer $offer, User $actor): Offer
    {
        $old = $offer->is_active;
        $offer->update(['is_active' => ! $old]);

        $this->activityLogger->log(
            action: 'offer.status_changed',
            summary: ($offer->is_active ? 'Activated' : 'Deactivated')." offer '{$offer->code}'",
            actor: $actor,
            subject: $offer,
            oldValues: ['is_active' => $old],
            newValues: ['is_active' => $offer->is_active]
        );

        return $offer->fresh();
    }

    public function deleteOffer(Offer $offer, User $actor): void
    {
        if ($offer->redemptions()->exists()) {
            throw ValidationException::withMessages([
                'offer' => 'Cannot delete an offer with redemption history. Deactivate it instead.',
            ]);
        }

        $code = $offer->code;
        $offer->delete();

        $this->activityLogger->log(
            action: 'offer.deleted',
            summary: "Deleted offer '{$code}'",
            actor: $actor,
            oldValues: ['name' => $code]
        );
    }

    /**
     * Validate a coupon server-side without mutating redemption count.
     *
     * @return array{offer: Offer, original_amount: float, discount_amount: float, final_amount: float}
     */
    public function validateCouponForCustomer(string $code, User $customer, Service $service, float $amount, bool $lockOffer = false): array
    {
        $normalized = strtoupper(trim($code));
        $query = Offer::query()->where('code', $normalized);
        if ($lockOffer) {
            $query->lockForUpdate();
        }
        $offer = $query->first();

        if (! $offer) {
            throw ValidationException::withMessages(['coupon_code' => 'Invalid coupon code.']);
        }

        if (! $offer->is_active) {
            throw ValidationException::withMessages(['coupon_code' => 'This offer is currently inactive.']);
        }

        $now = now();
        if ($offer->starts_at && $offer->starts_at->gt($now)) {
            throw ValidationException::withMessages(['coupon_code' => 'This offer has not started yet.']);
        }
        if ($offer->expires_at && $offer->expires_at->lt($now)) {
            throw ValidationException::withMessages(['coupon_code' => 'This offer has expired.']);
        }

        if ($offer->usage_limit !== null && $offer->redemption_count >= $offer->usage_limit) {
            throw ValidationException::withMessages(['coupon_code' => 'This offer has reached its maximum usage limit.']);
        }

        if ($offer->per_customer_limit !== null) {
            $customerUses = OfferRedemption::query()
                ->where('offer_id', $offer->id)
                ->where('customer_id', $customer->id)
                ->where('status', 'applied')
                ->count();

            if ($customerUses >= $offer->per_customer_limit) {
                throw ValidationException::withMessages(['coupon_code' => 'You have reached the per-customer usage limit for this offer.']);
            }
        }

        if ($offer->is_premium_only && ! app(SubscriptionService::class)->hasBenefit($customer, 'exclusive_offers')) {
            throw ValidationException::withMessages(['coupon_code' => 'This exclusive offer is available for Premium subscribers only.']);
        }

        if ($amount < (float) $offer->min_booking_amount) {
            throw ValidationException::withMessages([
                'coupon_code' => "Minimum booking amount of ₹{$offer->min_booking_amount} is required for this coupon.",
            ]);
        }

        if (! empty($offer->applicable_service_ids) && ! in_array((int) $service->id, $offer->applicable_service_ids, true)) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is not valid for the selected service.']);
        }

        if (! empty($offer->applicable_category_ids) && ! in_array((int) $service->category_id, $offer->applicable_category_ids, true)) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is not valid for the selected service category.']);
        }

        $discount = $this->calculateDiscount($offer, $amount);
        $final = round(max(0, $amount - $discount), 2);

        return [
            'offer' => $offer,
            'original_amount' => round($amount, 2),
            'discount_amount' => $discount,
            'final_amount' => $final,
        ];
    }

    /**
     * Atomically validate & redeem a coupon inside a transaction for a booking.
     */
    public function redeemForBooking(string $code, User $customer, Booking $booking, Service $service, float $originalAmount): OfferRedemption
    {
        return DB::transaction(function () use ($code, $customer, $booking, $service, $originalAmount): OfferRedemption {
            if (OfferRedemption::query()->where('booking_id', $booking->id)->where('status', 'applied')->exists()) {
                throw ValidationException::withMessages(['coupon_code' => 'A coupon has already been applied to this booking.']);
            }

            $calc = $this->validateCouponForCustomer($code, $customer, $service, $originalAmount, lockOffer: true);
            /** @var Offer $offer */
            $offer = $calc['offer'];

            $redemption = OfferRedemption::query()->create([
                'offer_id' => $offer->id,
                'customer_id' => $customer->id,
                'booking_id' => $booking->id,
                'coupon_code_snapshot' => $offer->code,
                'offer_type_snapshot' => $offer->offer_type,
                'discount_value_snapshot' => $offer->discount_value,
                'original_amount' => $calc['original_amount'],
                'discount_amount' => $calc['discount_amount'],
                'final_amount' => $calc['final_amount'],
                'status' => 'applied',
                'created_at' => now(),
            ]);

            $offer->increment('redemption_count');

            return $redemption;
        });
    }

    /**
     * Release an applied coupon redemption when its booking is cancelled.
     */
    public function releaseBookingRedemption(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $redemption = OfferRedemption::query()
                ->where('booking_id', $booking->id)
                ->where('status', 'applied')
                ->lockForUpdate()
                ->first();

            if (! $redemption) {
                return;
            }

            $redemption->update([
                'status' => 'released',
                'released_at' => now(),
            ]);

            $offer = Offer::query()->whereKey($redemption->offer_id)->lockForUpdate()->first();
            if ($offer && $offer->redemption_count > 0) {
                $offer->decrement('redemption_count');
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCampaign(array $data, User $actor, ?MarketingCampaign $campaign = null): MarketingCampaign
    {
        $payload = [
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'campaign_type' => (string) ($data['campaign_type'] ?? 'in_app'),
            'offer_id' => ! empty($data['offer_id']) ? (int) $data['offer_id'] : null,
            'target_audience' => (string) ($data['target_audience'] ?? 'all_customers'),
            'target_user_ids' => ! empty($data['target_user_ids']) ? array_values(array_map('intval', (array) $data['target_user_ids'])) : null,
            'status' => (string) ($data['status'] ?? 'draft'),
            'starts_at' => ! empty($data['starts_at']) ? CarbonImmutable::parse((string) $data['starts_at'], self::TIMEZONE)->utc() : null,
            'ends_at' => ! empty($data['ends_at']) ? CarbonImmutable::parse((string) $data['ends_at'], self::TIMEZONE)->utc() : null,
        ];

        if ($campaign === null) {
            $payload['created_by'] = $actor->id;
            $created = MarketingCampaign::query()->create($payload);
            $this->activityLogger->log('campaign.created', "Created campaign '{$created->name}'", $actor, $created, newValues: ['name' => $created->name]);

            return $created;
        }

        $campaign->update($payload);
        $this->activityLogger->log('campaign.updated', "Updated campaign '{$campaign->name}'", $actor, $campaign, newValues: ['name' => $campaign->name, 'status' => $campaign->status]);

        return $campaign->fresh();
    }

    public function dispatchCampaignNotifications(MarketingCampaign $campaign, User $actor): int
    {
        if ($campaign->last_dispatched_at !== null) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has already been dispatched.']);
        }

        $recipientIds = $campaign->target_audience === 'selected_customers' && ! empty($campaign->target_user_ids)
            ? array_values(array_map('intval', $campaign->target_user_ids))
            : User::query()->role('customer')->pluck('id')->all();

        if ($recipientIds === []) {
            throw ValidationException::withMessages(['campaign' => 'No eligible target customers found for this campaign.']);
        }

        $offerSuffix = $campaign->offer ? " Use code {$campaign->offer->code}." : '';
        $logs = $this->notificationService->sendToRecipients(
            recipientIds: $recipientIds,
            payload: [
                'title' => $campaign->name,
                'message' => ($campaign->description ?: 'Special offer from Mistri Da!').$offerSuffix,
                'channel' => 'in_app',
                'notification_type' => 'promotional',
                'idempotency_key' => "campaign:{$campaign->id}:dispatch",
            ],
            sender: $actor
        );

        $campaign->update([
            'status' => 'active',
            'notifications_sent_count' => count($logs),
            'last_dispatched_at' => now(),
        ]);

        $this->activityLogger->log('campaign.dispatched', "Dispatched campaign '{$campaign->name}' to ".count($logs).' customer(s)', $actor, $campaign);

        return count($logs);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveBanner(
        array $data,
        User $actor,
        ?PromotionalBanner $banner = null,
        ?UploadedFile $image = null,
        ?UploadedFile $mobileImage = null
    ): PromotionalBanner {
        $imagePath = $banner?->image_path ?? trim((string) ($data['image_path'] ?? ''));
        if ($image !== null) {
            $imagePath = $this->storeBannerImage($image);
        }
        if ($imagePath === '') {
            throw ValidationException::withMessages(['image' => 'Banner image is required.']);
        }

        $mobilePath = $banner?->mobile_image_path ?? (isset($data['mobile_image_path']) ? trim((string) $data['mobile_image_path']) : null);
        if ($mobileImage !== null) {
            $mobilePath = $this->storeBannerImage($mobileImage);
        }

        $payload = [
            'title' => trim((string) $data['title']),
            'image_path' => $imagePath,
            'mobile_image_path' => $mobilePath ?: null,
            'target_url' => isset($data['target_url']) && trim((string) $data['target_url']) !== '' ? trim((string) $data['target_url']) : null,
            'display_position' => (string) ($data['display_position'] ?? 'home_top'),
            'starts_at' => ! empty($data['starts_at']) ? CarbonImmutable::parse((string) $data['starts_at'], self::TIMEZONE)->utc() : null,
            'ends_at' => ! empty($data['ends_at']) ? CarbonImmutable::parse((string) $data['ends_at'], self::TIMEZONE)->utc() : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'is_premium_only' => (bool) ($data['is_premium_only'] ?? false),
        ];

        if ($banner === null) {
            $payload['created_by'] = $actor->id;
            $created = PromotionalBanner::query()->create($payload);
            $this->activityLogger->log('banner.created', "Created promotional banner '{$created->title}'", $actor, $created);

            return $created;
        }

        $banner->update($payload);
        $this->activityLogger->log('banner.updated', "Updated promotional banner '{$banner->title}'", $actor, $banner);

        return $banner->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function getAnalytics(): array
    {
        return [
            'total_offers' => Offer::query()->count(),
            'active_offers' => Offer::query()->where('is_active', true)->count(),
            'total_redemptions' => OfferRedemption::query()->where('status', 'applied')->count(),
            'released_redemptions' => OfferRedemption::query()->where('status', 'released')->count(),
            'total_discount_given' => round((float) OfferRedemption::query()->where('status', 'applied')->sum('discount_amount'), 2),
            'total_campaigns' => MarketingCampaign::query()->count(),
            'active_banners' => PromotionalBanner::query()->where('is_active', true)->count(),
        ];
    }

    protected function calculateDiscount(Offer $offer, float $amount): float
    {
        if ($offer->offer_type === 'fixed') {
            return round(min($amount, (float) $offer->discount_value), 2);
        }

        $discount = round($amount * ((float) $offer->discount_value / 100), 2);
        if ($offer->max_discount_amount !== null) {
            $discount = min($discount, (float) $offer->max_discount_amount);
        }

        return round(min($amount, max(0, $discount)), 2);
    }

    protected function storeBannerImage(UploadedFile $file): string
    {
        return app(\App\Services\Media\MediaStorageService::class)
            ->storeOptimizedImage($file, 'banner')['path'];
    }
}
