<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\CustomerManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCustomerController extends Controller
{
    public function index(Request $request, CustomerManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $paginator = $service->paginateCustomers(
            actor: $actor,
            search: (string) $request->query('search', ''),
            statusFilter: (string) $request->query('status', ''),
            dateFrom: (string) $request->query('date_from', ''),
            dateTo: (string) $request->query('date_to', ''),
            perPage: min(50, max(1, (int) $request->query('per_page', 15))),
        );

        return response()->json([
            'success' => true,
            'message' => 'Customers retrieved.',
            'data' => $paginator,
        ]);
    }

    public function store(Request $request, CustomerManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'alternate_phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'dob' => ['nullable', 'date', 'before:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', 'string', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
        ]);

        $customer = $service->createCustomer($actor, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Customer created successfully.',
            'data' => $customer,
        ], 201);
    }

    public function show(Request $request, int $user, CustomerManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $customer = $service->findCustomerForActor($actor, $user);

        return response()->json([
            'success' => true,
            'message' => 'Customer retrieved.',
            'data' => [
                'customer' => $customer,
                'booking_history' => $service->getBookingHistory($customer),
            ],
        ]);
    }

    public function update(Request $request, int $user, CustomerManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'alternate_phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
            'dob' => ['nullable', 'date', 'before:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $customer = $service->updateCustomer($actor, $user, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Customer updated successfully.',
            'data' => $customer,
        ]);
    }

    public function updateStatus(Request $request, int $user, CustomerManagementService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_map(fn (UserStatus $s) => $s->value, UserStatus::cases()))],
        ]);

        $customer = $service->changeStatus($actor, $user, UserStatus::from($validated['status']));

        return response()->json([
            'success' => true,
            'message' => 'Customer status updated.',
            'data' => $customer,
        ]);
    }
}
