<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Admin\ServiceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminServiceCatalogController extends Controller
{
    public function categories(Request $request, ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Categories retrieved.',
            'data' => $service->paginateCategories(
                actor: $request->user(),
                subcategoriesOnly: $request->boolean('subcategories'),
                search: (string) $request->query('search', ''),
                statusFilter: (string) $request->query('status', ''),
            ),
        ]);
    }

    public function storeCategory(Request $request, ServiceCatalogService $service): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => ['nullable', 'string', 'max:180'],
            'parent_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'description' => ['nullable', 'string', 'max:1500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $cat = $service->saveCategory($request->user(), null, $validated);

        return response()->json(['success' => true, 'message' => 'Category created.', 'data' => $cat], 201);
    }

    public function services(Request $request, ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Services retrieved.',
            'data' => $service->paginateServices(
                actor: $request->user(),
                search: (string) $request->query('search', ''),
                statusFilter: (string) $request->query('status', ''),
                categoryId: $request->query('category_id') ? (int) $request->query('category_id') : null,
            ),
        ]);
    }

    public function storeService(Request $request, ServiceCatalogService $service): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:service_categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220'],
            'pricing_type' => ['required', Rule::in(Service::PRICING_TYPES)],
            'base_price' => ['required', 'numeric', 'min:0'],
            'inspection_fee' => ['nullable', 'numeric', 'min:0'],
            'is_featured' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $srv = $service->saveService($request->user(), null, $validated);

        return response()->json(['success' => true, 'message' => 'Service created.', 'data' => $srv], 201);
    }

    public function updatePricing(Request $request, int $serviceId, ServiceCatalogService $service): JsonResponse
    {
        $validated = $request->validate([
            'pricing_type' => ['required', Rule::in(Service::PRICING_TYPES)],
            'base_price' => ['required', 'numeric', 'min:0'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'inspection_fee' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $service->updateServicePricing($request->user(), $serviceId, $validated);

        return response()->json(['success' => true, 'message' => 'Service pricing updated.', 'data' => $updated]);
    }

    public function addons(Request $request, ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Service add-ons retrieved.',
            'data' => $service->paginateAddons($request->user(), (string) $request->query('search', '')),
        ]);
    }

    public function faqs(Request $request, ServiceCatalogService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Service FAQs retrieved.',
            'data' => $service->paginateFaqs($request->user(), (string) $request->query('search', '')),
        ]);
    }
}
