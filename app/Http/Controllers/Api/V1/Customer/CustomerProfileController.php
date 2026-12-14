<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = CustomerProfile::query()->firstOrCreate(['user_id' => $user->id]);

        return response()->json([
            'success' => true,
            'message' => 'Customer profile retrieved.',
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

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'alternate_phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', 'in:male,female,other,prefer_not_to_say'],
            'dob' => ['nullable', 'date', 'before:today'],
        ]);

        DB::transaction(function () use ($user, $validated): void {
            $user->update([
                'name' => trim((string) $validated['name']),
                'email' => array_key_exists('email', $validated)
                    ? ($validated['email'] !== null ? trim((string) $validated['email']) : null)
                    : $user->email,
            ]);

            CustomerProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'alternate_phone' => $validated['alternate_phone'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                    'dob' => $validated['dob'] ?? null,
                ]
            );
        });

        $user->refresh()->load('customerProfile');

        return response()->json([
            'success' => true,
            'message' => 'Customer profile updated.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'profile' => $user->customerProfile,
            ],
        ]);
    }

    public function addresses(Request $request): JsonResponse
    {
        $addresses = CustomerAddress::query()
            ->where('user_id', $request->user()->id)
            ->with('serviceArea:id,name,pincode')
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Saved addresses retrieved.',
            'data' => $addresses,
        ]);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address_line' => ['required', 'string', 'min:5', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'service_area_id' => ['nullable', 'integer', 'exists:service_areas,id'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();

        $address = DB::transaction(function () use ($user, $validated): CustomerAddress {
            $hasExisting = CustomerAddress::query()->where('user_id', $user->id)->exists();
            $makeDefault = (bool) ($validated['is_default'] ?? false) || ! $hasExisting;

            if ($makeDefault) {
                CustomerAddress::query()->where('user_id', $user->id)->update(['is_default' => false]);
            }

            return CustomerAddress::query()->create([
                'user_id' => $user->id,
                'label' => trim((string) $validated['label']),
                'recipient_name' => $validated['recipient_name'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'address_line' => trim((string) $validated['address_line']),
                'landmark' => $validated['landmark'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'pincode' => $validated['pincode'] ?? null,
                'service_area_id' => $validated['service_area_id'] ?? null,
                'is_default' => $makeDefault,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Address saved.',
            'data' => $address,
        ], 201);
    }

    public function updateAddress(Request $request, int $addressId): JsonResponse
    {
        $address = CustomerAddress::query()->findOrFail($addressId);
        if ((int) $address->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized to access this address.');
        }

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address_line' => ['required', 'string', 'min:5', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'service_area_id' => ['nullable', 'integer', 'exists:service_areas,id'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($address, $validated): void {
            $makeDefault = (bool) ($validated['is_default'] ?? $address->is_default);
            if ($makeDefault) {
                CustomerAddress::query()
                    ->where('user_id', $address->user_id)
                    ->whereKeyNot($address->id)
                    ->update(['is_default' => false]);
            }

            $address->update([
                'label' => trim((string) $validated['label']),
                'recipient_name' => $validated['recipient_name'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'address_line' => trim((string) $validated['address_line']),
                'landmark' => $validated['landmark'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'pincode' => $validated['pincode'] ?? null,
                'service_area_id' => $validated['service_area_id'] ?? null,
                'is_default' => $makeDefault,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Address updated.',
            'data' => $address->fresh(),
        ]);
    }

    public function destroyAddress(Request $request, int $addressId): JsonResponse
    {
        $address = CustomerAddress::query()->findOrFail($addressId);
        if ((int) $address->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized to access this address.');
        }

        DB::transaction(function () use ($address): void {
            $wasDefault = (bool) $address->is_default;
            $userId = $address->user_id;
            $address->delete();

            if ($wasDefault) {
                $next = CustomerAddress::query()->where('user_id', $userId)->latest('id')->first();
                if ($next) {
                    $next->update(['is_default' => true]);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Address deleted.',
        ]);
    }

    public function setDefaultAddress(Request $request, int $addressId): JsonResponse
    {
        $address = CustomerAddress::query()->findOrFail($addressId);
        if ((int) $address->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized to access this address.');
        }

        DB::transaction(function () use ($address): void {
            CustomerAddress::query()->where('user_id', $address->user_id)->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Default address updated.',
            'data' => $address->fresh(),
        ]);
    }
}
