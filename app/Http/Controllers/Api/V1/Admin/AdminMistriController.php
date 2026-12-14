<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\MistriManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminMistriController extends Controller
{
    public function index(Request $request, MistriManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $paginator = $service->paginateMistris(
            actor: $actor,
            search: (string) $request->query('search', ''),
            verificationFilter: (string) $request->query('verification_status', ''),
            statusFilter: (string) $request->query('status', ''),
            perPage: min(50, max(1, (int) $request->query('per_page', 15))),
        );

        return response()->json([
            'success' => true,
            'message' => 'Mistris retrieved.',
            'data' => $paginator,
        ]);
    }

    public function show(Request $request, int $user, MistriManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $mistri = $service->findMistriForActor($actor, $user);

        return response()->json([
            'success' => true,
            'message' => 'Mistri retrieved.',
            'data' => [
                'mistri' => $mistri,
                'can_accept_jobs' => $mistri->mistriProfile?->canAcceptJobs() ?? false,
                'booking_summary' => $service->getBookingSummary($mistri),
            ],
        ]);
    }

    public function update(Request $request, int $user, MistriManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'bio' => ['nullable', 'string', 'max:2000'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:70'],
            'service_area_summary' => ['nullable', 'string', 'max:255'],
            'is_available' => ['boolean'],
        ]);

        $mistri = $service->updateMistri($actor, $user, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Mistri updated successfully.',
            'data' => $mistri,
        ]);
    }

    public function updateStatus(Request $request, int $user, MistriManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
        ]);

        $mistri = $service->changeAccountStatus($actor, $user, UserStatus::from($validated['status']));

        return response()->json([
            'success' => true,
            'message' => 'Mistri status updated.',
            'data' => $mistri,
        ]);
    }
}
