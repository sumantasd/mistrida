<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicServiceCatalogController extends Controller
{
    public function categories(ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Active service categories retrieved.',
            'data' => $service->publicActiveCategories(),
        ]);
    }

    public function services(Request $request, ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Active services retrieved.',
            'data' => $service->publicActiveServices(
                categoryId: $request->query('category_id') ? (int) $request->query('category_id') : null,
                search: (string) $request->query('search', ''),
                perPage: min(50, max(1, (int) $request->query('per_page', 15))),
            ),
        ]);
    }

    public function showService(string $slug, ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Service retrieved.',
            'data' => $service->publicServiceBySlug($slug),
        ]);
    }
}
