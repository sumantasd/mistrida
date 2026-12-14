<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\KycManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminKycController extends Controller
{
    public function index(Request $request, KycManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $paginator = $service->paginateApplications(
            actor: $actor,
            search: (string) $request->query('search', ''),
            statusFilter: (string) $request->query('status', ''),
            perPage: min(50, max(1, (int) $request->query('per_page', 15))),
        );

        return response()->json([
            'success' => true,
            'message' => 'KYC applications retrieved.',
            'data' => $paginator,
        ]);
    }

    public function show(Request $request, int $mistriProfile, KycManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $profile = $service->findProfileForVerification($actor, $mistriProfile);

        return response()->json([
            'success' => true,
            'message' => 'KYC application retrieved.',
            'data' => $profile,
        ]);
    }

    public function uploadDocument(Request $request, int $mistriProfile, KycManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::in(KycManagementService::ALLOWED_DOCUMENT_TYPES)],
            'document_number' => ['nullable', 'string', 'max:60'],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $document = $service->uploadDocument(
            actor: $actor,
            profileId: $mistriProfile,
            file: $request->file('document'),
            documentType: $validated['document_type'],
            rawNumber: $validated['document_number'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'KYC document uploaded.',
            'data' => $document,
        ], 201);
    }

    public function approve(Request $request, int $mistriProfile, KycManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $profile = $service->approveKyc($actor, $mistriProfile, $validated['notes'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'KYC application approved.',
            'data' => $profile,
        ]);
    }

    public function reject(Request $request, int $mistriProfile, KycManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $profile = $service->rejectKyc($actor, $mistriProfile, $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'KYC application rejected.',
            'data' => $profile,
        ]);
    }

    public function streamDocument(Request $request, int $document, KycManagementService $service): StreamedResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return $service->streamDocument($actor, $document, $request->boolean('download'));
    }
}
