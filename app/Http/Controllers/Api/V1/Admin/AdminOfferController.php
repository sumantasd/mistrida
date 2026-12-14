<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketingCampaign;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\PromotionalBanner;
use App\Services\Admin\OffersMarketingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOfferController extends Controller
{
    public function offers(Request $request, OffersMarketingService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Offers retrieved.',
            'data' => $service->paginateOffers($request->only(['search', 'offer_type', 'status', 'validity'])),
        ]);
    }

    public function storeOffer(Request $request, OffersMarketingService $service): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'offer_type' => ['required', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_booking_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'applicable_category_ids' => ['nullable', 'array'],
            'applicable_service_ids' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Offer created.',
            'data' => $service->saveOffer($validated, $request->user()),
        ], 201);
    }

    public function updateOffer(Request $request, int $offerId, OffersMarketingService $service): JsonResponse
    {
        $offer = Offer::query()->findOrFail($offerId);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'offer_type' => ['required', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_booking_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'applicable_category_ids' => ['nullable', 'array'],
            'applicable_service_ids' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Offer updated.',
            'data' => $service->saveOffer($validated, $request->user(), $offer),
        ]);
    }

    public function toggleOffer(Request $request, int $offerId, OffersMarketingService $service): JsonResponse
    {
        $offer = Offer::query()->findOrFail($offerId);

        return response()->json([
            'success' => true,
            'message' => 'Offer status updated.',
            'data' => $service->toggleOfferStatus($offer, $request->user()),
        ]);
    }

    public function redemptions(Request $request): JsonResponse
    {
        $query = OfferRedemption::query()
            ->with(['offer:id,title,code', 'customer:id,name', 'booking:id,booking_number,status'])
            ->latest('id');

        if ($request->filled('offer_id')) {
            $query->where('offer_id', (int) $request->query('offer_id'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Offer redemptions retrieved.',
            'data' => $query->paginate(20),
        ]);
    }

    public function campaigns(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Marketing campaigns retrieved.',
            'data' => MarketingCampaign::query()->with(['offer:id,title,code', 'creator:id,name'])->latest('id')->paginate(20),
        ]);
    }

    public function storeCampaign(Request $request, OffersMarketingService $service): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'campaign_type' => ['required', 'string', 'max:40'],
            'offer_id' => ['nullable', 'integer', 'exists:offers,id'],
            'target_audience' => ['required', 'in:all_customers,selected_customers'],
            'target_user_ids' => ['nullable', 'array'],
            'status' => ['required', 'in:draft,scheduled,active,completed,cancelled'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Campaign created.',
            'data' => $service->saveCampaign($validated, $request->user()),
        ], 201);
    }

    public function dispatchCampaign(Request $request, int $campaignId, OffersMarketingService $service): JsonResponse
    {
        $campaign = MarketingCampaign::query()->findOrFail($campaignId);
        $count = $service->dispatchCampaignNotifications($campaign, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Campaign notifications dispatched to {$count} customer(s).",
            'data' => ['sent_count' => $count],
        ]);
    }

    public function banners(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Promotional banners retrieved.',
            'data' => PromotionalBanner::query()->orderBy('sort_order')->latest('id')->paginate(20),
        ]);
    }

    public function storeBanner(Request $request, OffersMarketingService $service): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'mobile_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'target_url' => ['nullable', 'string', 'max:500'],
            'display_position' => ['required', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $banner = $service->saveBanner(
            $validated,
            $request->user(),
            null,
            $request->file('image'),
            $request->file('mobile_image')
        );

        return response()->json([
            'success' => true,
            'message' => 'Banner created.',
            'data' => $banner,
        ], 201);
    }

    public function analytics(OffersMarketingService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Offers & marketing analytics retrieved.',
            'data' => $service->getAnalytics(),
        ]);
    }
}
