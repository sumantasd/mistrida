<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\PromotionalBanner;
use App\Models\Service;
use App\Services\Admin\OffersMarketingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOfferController extends Controller
{
    public function index(): JsonResponse
    {
        $now = now();
        $offers = Offer::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now))
            ->select(['id', 'title', 'code', 'description', 'offer_type', 'discount_value', 'min_booking_amount', 'max_discount_amount', 'starts_at', 'expires_at', 'applicable_category_ids', 'applicable_service_ids'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Active offers retrieved.',
            'data' => $offers,
        ]);
    }

    public function validateCoupon(Request $request, OffersMarketingService $service): JsonResponse
    {
        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:50'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'booking_amount' => ['required', 'numeric', 'min:0'],
        ]);

        $srv = Service::query()->findOrFail((int) $validated['service_id']);
        $calc = $service->validateCouponForCustomer(
            $validated['coupon_code'],
            $request->user(),
            $srv,
            (float) $validated['booking_amount']
        );

        return response()->json([
            'success' => true,
            'message' => 'Coupon is valid.',
            'data' => [
                'code' => $calc['offer']->code,
                'title' => $calc['offer']->title,
                'original_amount' => $calc['original_amount'],
                'discount_amount' => $calc['discount_amount'],
                'final_amount' => $calc['final_amount'],
            ],
        ]);
    }

    public function redemptions(Request $request): JsonResponse
    {
        $redemptions = OfferRedemption::query()
            ->where('customer_id', $request->user()->id)
            ->with(['booking:id,booking_number,status'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Customer coupon redemptions retrieved.',
            'data' => $redemptions,
        ]);
    }

    public function banners(): JsonResponse
    {
        $now = now();
        $banners = PromotionalBanner::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->get(['id', 'title', 'image_path', 'mobile_image_path', 'target_url', 'display_position', 'sort_order']);

        return response()->json([
            'success' => true,
            'message' => 'Active promotional banners retrieved.',
            'data' => $banners,
        ]);
    }
}
