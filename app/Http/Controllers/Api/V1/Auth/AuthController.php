<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpChannel;
use App\Exceptions\Otp\OtpVerificationException;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Requests\Api\V1\Auth\CustomerRegisterRequest;
use App\Http\Requests\Api\V1\Auth\MistriRegisterRequest;
use App\Http\Requests\Api\V1\Auth\PhoneOtpLoginRequest;
use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AuthController extends BaseApiController
{
    public function config(AuthService $authService): JsonResponse
    {
        return $this->success(
            data: $authService->publicConfig(),
            message: 'Authentication configuration retrieved.',
        );
    }

    public function registerCustomer(CustomerRegisterRequest $request, AuthService $authService): JsonResponse
    {
        try {
            $result = $authService->registerCustomer(
                phone: $request->string('phone')->toString(),
                otp: $request->string('otp')->toString(),
                channel: OtpChannel::from($request->string('channel')->toString()),
                attributes: $request->safe()->only(['name', 'alternate_phone', 'gender', 'dob']),
                deviceName: $request->string('device_name')->toString(),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (ConflictHttpException $e) {
            return $this->error($e->getMessage(), 409);
        } catch (OtpVerificationException) {
            return $this->error('Invalid or expired OTP.', 422);
        }

        return $this->success(
            data: [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'user' => $this->formatUser($result['user']),
                'customer_profile' => $result['profile'],
            ],
            message: 'Customer registered successfully.',
            status: 201,
        );
    }

    public function registerMistri(MistriRegisterRequest $request, AuthService $authService): JsonResponse
    {
        try {
            $result = $authService->registerMistri(
                phone: $request->string('phone')->toString(),
                otp: $request->string('otp')->toString(),
                channel: OtpChannel::from($request->string('channel')->toString()),
                attributes: $request->safe()->only(['name', 'bio', 'experience_years', 'service_area_summary']),
                deviceName: $request->string('device_name')->toString(),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (ConflictHttpException $e) {
            return $this->error($e->getMessage(), 409);
        } catch (OtpVerificationException) {
            return $this->error('Invalid or expired OTP.', 422);
        }

        return $this->success(
            data: [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'user' => $this->formatUser($result['user']),
                'mistri_profile' => $result['profile'],
            ],
            message: 'Mistri registered successfully. Verification is pending.',
            status: 201,
        );
    }

    public function loginCustomer(PhoneOtpLoginRequest $request, AuthService $authService): JsonResponse
    {
        return $this->handlePhoneOtpLogin($request, $authService, 'customer');
    }

    public function loginMistri(PhoneOtpLoginRequest $request, AuthService $authService): JsonResponse
    {
        return $this->handlePhoneOtpLogin($request, $authService, 'mistri');
    }

    public function logout(Request $request, AuthService $authService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $authService->logoutCurrentToken($user, $request->ip(), $request->userAgent());

        return $this->success(
            data: null,
            message: 'Logged out successfully.',
        );
    }

    private function handlePhoneOtpLogin(
        PhoneOtpLoginRequest $request,
        AuthService $authService,
        string $expectedRole
    ): JsonResponse {
        try {
            $result = $authService->loginWithPhoneOtp(
                phone: $request->string('phone')->toString(),
                otp: $request->string('otp')->toString(),
                channel: OtpChannel::from($request->string('channel')->toString()),
                expectedRole: $expectedRole,
                deviceName: $request->string('device_name')->toString(),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (OtpVerificationException) {
            return $this->error('Invalid or expired OTP.', 422);
        } catch (AuthenticationException $e) {
            return $this->error($e->getMessage(), 401);
        } catch (AuthorizationException $e) {
            return $this->error($e->getMessage(), 403);
        }

        $data = [
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'user' => $this->formatUser($result['user']),
        ];

        if ($expectedRole === 'customer') {
            $data['customer_profile'] = $result['user']->customerProfile;
        } else {
            $data['mistri_profile'] = $result['user']->mistriProfile;
        }

        return $this->success(
            data: $data,
            message: 'Logged in successfully.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'status' => $user->status?->value ?? $user->status,
            'phone_verified_at' => $user->phone_verified_at,
            'roles' => $user->getRoleNames()->values()->all(),
        ];
    }
}
