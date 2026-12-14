<?php

namespace App\Http\Controllers\Api\V1\Mistri;

use App\Http\Controllers\Controller;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Admin\KycManagementService;
use App\Services\Admin\MistriOperationsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MistriSelfController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $this->resolveProfile($user);
        $profile->load(['categories:id,name,slug', 'skills:id,name,category_id', 'serviceAreas:id,name,pincode']);

        return response()->json([
            'success' => true,
            'message' => 'Mistri profile retrieved.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'status' => $user->status?->value,
                'profile' => $profile,
            ],
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $this->resolveProfile($user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'bio' => ['nullable', 'string', 'max:1500'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'service_area_summary' => ['nullable', 'string', 'max:255'],
            'is_available' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($user, $profile, $validated): void {
            $user->update([
                'name' => trim((string) $validated['name']),
                'email' => array_key_exists('email', $validated)
                    ? ($validated['email'] !== null ? trim((string) $validated['email']) : null)
                    : $user->email,
            ]);

            $profile->update([
                'bio' => $validated['bio'] ?? $profile->bio,
                'experience_years' => $validated['experience_years'] ?? $profile->experience_years,
                'service_area_summary' => $validated['service_area_summary'] ?? $profile->service_area_summary,
                'is_available' => array_key_exists('is_available', $validated) ? (bool) $validated['is_available'] : $profile->is_available,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Mistri profile updated.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'profile' => $profile->fresh(),
            ],
        ]);
    }

    public function kycStatus(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());
        $documents = MistriDocument::query()
            ->where('mistri_profile_id', $profile->id)
            ->latest('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Mistri KYC status retrieved.',
            'data' => [
                'verification_status' => $profile->verification_status?->value,
                'kyc_submitted_at' => $profile->kyc_submitted_at?->toIso8601String(),
                'verified_at' => $profile->verified_at?->toIso8601String(),
                'kyc_rejection_reason' => $profile->kyc_rejection_reason,
                'documents' => $documents,
            ],
        ]);
    }

    public function uploadKycDocument(Request $request, KycManagementService $kycService): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());

        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::in(KycManagementService::ALLOWED_DOCUMENT_TYPES)],
            'document_file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'document_number' => ['nullable', 'string', 'max:50'],
        ]);

        $document = $kycService->uploadDocument(
            actor: $request->user(),
            profileId: $profile->id,
            file: $request->file('document_file'),
            documentType: (string) $validated['document_type'],
            rawNumber: $validated['document_number'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'KYC document uploaded securely.',
            'data' => $document,
        ], 201);
    }

    public function streamKycDocument(Request $request, int $documentId, KycManagementService $kycService): StreamedResponse
    {
        $profile = $this->resolveProfile($request->user());
        $document = MistriDocument::query()->findOrFail($documentId);

        if ((int) $document->mistri_profile_id !== (int) $profile->id) {
            abort(403, 'Unauthorized to access this KYC document.');
        }

        return $kycService->streamDocument($request->user(), $documentId, $request->boolean('download'));
    }

    public function categoriesAndSkills(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());
        $profile->load(['categories:id,name,slug', 'skills.category:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'Assigned categories and skills retrieved.',
            'data' => [
                'categories' => $profile->categories,
                'skills' => $profile->skills,
            ],
        ]);
    }

    public function updateCategoriesAndSkills(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());

        $validated = $request->validate([
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['integer', Rule::exists('service_categories', 'id')->where('is_active', true)],
            'skill_ids' => ['nullable', 'array'],
            'skill_ids.*' => ['integer', Rule::exists('skills', 'id')->where('is_active', true)],
        ]);

        DB::transaction(function () use ($profile, $validated): void {
            $syncCategories = [];
            foreach (array_unique(array_map('intval', $validated['category_ids'])) as $cid) {
                $syncCategories[$cid] = ['is_active' => true];
            }
            $profile->categories()->sync($syncCategories);

            if (array_key_exists('skill_ids', $validated)) {
                $validSkillIds = Skill::query()
                    ->whereIn('id', array_map('intval', $validated['skill_ids'] ?? []))
                    ->whereIn('service_category_id', array_keys($syncCategories))
                    ->pluck('id')
                    ->all();

                $syncSkills = [];
                foreach ($validSkillIds as $sid) {
                    $syncSkills[$sid] = ['proficiency_level' => 'intermediate'];
                }
                $profile->skills()->sync($syncSkills);
            }
        });

        $profile->load(['categories:id,name,slug', 'skills.category:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'Categories and skills updated.',
            'data' => [
                'categories' => $profile->categories,
                'skills' => $profile->skills,
            ],
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());
        $profile->load(['availabilities', 'unavailableDates']);

        return response()->json([
            'success' => true,
            'message' => 'Mistri availability retrieved.',
            'data' => [
                'can_accept_jobs' => $profile->canAcceptJobs(),
                'availabilities' => $profile->availabilities,
                'unavailable_dates' => $profile->unavailableDates,
            ],
        ]);
    }

    public function storeAvailabilitySlot(Request $request, MistriOperationsService $service): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());

        $validated = $request->validate([
            'day_of_week' => ['required', 'integer', 'min:0', 'max:6'],
            'start_time' => ['required', 'string'],
            'end_time' => ['required', 'string'],
            'is_active' => ['boolean'],
        ]);

        $slot = $service->addAvailabilitySlot(
            profile: $profile,
            dayOfWeek: (int) $validated['day_of_week'],
            startTime: (string) $validated['start_time'],
            endTime: (string) $validated['end_time'],
            isActive: (bool) ($validated['is_active'] ?? true),
        );

        return response()->json([
            'success' => true,
            'message' => 'Availability slot added.',
            'data' => $slot,
        ], 201);
    }

    public function destroyAvailabilitySlot(Request $request, int $slot, MistriOperationsService $service): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());
        $service->deleteAvailabilitySlot($profile, $slot);

        return response()->json([
            'success' => true,
            'message' => 'Availability slot removed.',
        ]);
    }

    public function serviceAreas(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());
        $profile->load(['serviceAreas.city:id,name,district,state']);

        return response()->json([
            'success' => true,
            'message' => 'Assigned service areas retrieved.',
            'data' => $profile->serviceAreas,
        ]);
    }

    public function updateServiceAreas(Request $request): JsonResponse
    {
        $profile = $this->resolveProfile($request->user());

        $validated = $request->validate([
            'service_area_ids' => ['required', 'array', 'min:1'],
            'service_area_ids.*' => ['integer', Rule::exists('service_areas', 'id')->where('is_active', true)],
        ]);

        $areaIds = array_values(array_unique(array_map('intval', $validated['service_area_ids'])));
        $syncData = [];
        foreach ($areaIds as $index => $areaId) {
            $syncData[$areaId] = ['radius_km' => 10, 'is_primary' => $index === 0];
        }
        $profile->serviceAreas()->sync($syncData);
        $profile->load(['serviceAreas.city:id,name,district,state']);

        return response()->json([
            'success' => true,
            'message' => 'Service areas updated.',
            'data' => $profile->serviceAreas,
        ]);
    }

    private function resolveProfile(User $user): MistriProfile
    {
        $profile = $user->mistriProfile;
        if ($profile === null) {
            abort(404, 'Mistri profile not found.');
        }

        return $profile;
    }
}
