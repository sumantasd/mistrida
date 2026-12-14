<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\ServiceArea;
use App\Services\Admin\LocationManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminLocationController extends Controller
{
    public function cities(Request $request, LocationManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Cities retrieved.',
            'data' => $service->paginateCities($request->only(['search', 'state', 'district', 'status'])),
        ]);
    }

    public function storeCity(Request $request, LocationManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'state' => ['required', 'string', 'min:2', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'City created.',
            'data' => $service->saveCity($validated, $request->user()),
        ], 201);
    }

    public function updateCity(Request $request, int $cityId, LocationManagementService $service): JsonResponse
    {
        $city = City::query()->findOrFail($cityId);
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'state' => ['required', 'string', 'min:2', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'City updated.',
            'data' => $service->saveCity($validated, $request->user(), $city),
        ]);
    }

    public function toggleCityStatus(Request $request, int $cityId, LocationManagementService $service): JsonResponse
    {
        $city = City::query()->findOrFail($cityId);

        return response()->json([
            'success' => true,
            'message' => 'City status updated.',
            'data' => $service->toggleCityStatus($city, $request->user()),
        ]);
    }

    public function destroyCity(Request $request, int $cityId, LocationManagementService $service): JsonResponse
    {
        $city = City::query()->findOrFail($cityId);
        $service->deleteCity($city, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'City deleted.',
        ]);
    }

    public function serviceAreas(Request $request, LocationManagementService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Service areas retrieved.',
            'data' => $service->paginateServiceAreas($request->only(['search', 'city_id', 'status'])),
        ]);
    }

    public function storeServiceArea(Request $request, LocationManagementService $service): JsonResponse
    {
        $validated = $request->validate([
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'pincode' => ['nullable', 'string', 'max:12'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Service area created.',
            'data' => $service->saveServiceArea($validated, $request->user()),
        ], 201);
    }

    public function updateServiceArea(Request $request, int $areaId, LocationManagementService $service): JsonResponse
    {
        $area = ServiceArea::query()->findOrFail($areaId);
        $validated = $request->validate([
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'pincode' => ['nullable', 'string', 'max:12'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Service area updated.',
            'data' => $service->saveServiceArea($validated, $request->user(), $area),
        ]);
    }

    public function toggleServiceAreaStatus(Request $request, int $areaId, LocationManagementService $service): JsonResponse
    {
        $area = ServiceArea::query()->findOrFail($areaId);

        return response()->json([
            'success' => true,
            'message' => 'Service area status updated.',
            'data' => $service->toggleServiceAreaStatus($area, $request->user()),
        ]);
    }

    public function destroyServiceArea(Request $request, int $areaId, LocationManagementService $service): JsonResponse
    {
        $area = ServiceArea::query()->findOrFail($areaId);
        $service->deleteServiceArea($area, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Service area deleted.',
        ]);
    }
}
