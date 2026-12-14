<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ReportsAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminReportController extends Controller
{
    public function overview(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Overview analytics retrieved.',
            'data' => $service->getOverviewReport($this->extractFilters($request)),
        ]);
    }

    public function bookings(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Booking report retrieved.',
            'data' => $service->getBookingReport($this->extractFilters($request)),
        ]);
    }

    public function revenue(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Revenue report retrieved.',
            'data' => $service->getRevenueReport($this->extractFilters($request)),
        ]);
    }

    public function customers(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Customer report retrieved.',
            'data' => $service->getCustomerReport($this->extractFilters($request)),
        ]);
    }

    public function mistris(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Mistri performance report retrieved.',
            'data' => $service->getMistriPerformanceReport($this->extractFilters($request)),
        ]);
    }

    public function services(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Service and category report retrieved.',
            'data' => $service->getServiceCategoryReport($this->extractFilters($request)),
        ]);
    }

    public function payments(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Payment report retrieved.',
            'data' => $service->getPaymentReport($this->extractFilters($request)),
        ]);
    }

    public function subscriptions(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subscription report retrieved.',
            'data' => $service->getSubscriptionReport($this->extractFilters($request)),
        ]);
    }

    public function offers(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Offers and coupon report retrieved.',
            'data' => $service->getOffersCouponReport($this->extractFilters($request)),
        ]);
    }

    public function supportReviews(Request $request, ReportsAnalyticsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Support and review report retrieved.',
            'data' => $service->getSupportReviewReport($this->extractFilters($request)),
        ]);
    }

    public function exportCsv(Request $request, ReportsAnalyticsService $service): StreamedResponse
    {
        $type = (string) $request->query('type', 'bookings');

        return $service->streamCsvExport($type, $this->extractFilters($request), $request->user());
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractFilters(Request $request): array
    {
        return $request->only([
            'preset',
            'date_from',
            'date_to',
            'status',
            'service_id',
            'category_id',
            'mistri_id',
            'granularity',
            'verification_status',
            'gateway_key',
        ]);
    }
}
