<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpChannel;
use App\Exceptions\Otp\OtpVerificationException;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Requests\Api\V1\Auth\CustomerRegisterRequest;
use App\Http\Requests\Api\V1\Auth\FirebaseVerifyRequest;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\MistriRegisterRequest;
use App\Http\Requests\Api\V1\Auth\PasswordLoginRequest;
use App\Http\Requests\Api\V1\Auth\PasswordRegisterRequest;
use App\Http\Requests\Api\V1\Auth\PhoneOtpLoginRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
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

    public function registerCustomer(CustomerRegisterRequest $request, AuthService $authService, SystemSettingsService $settingsService): JsonResponse
    {
        $channel = OtpChannel::from($request->string('channel')->toString());
        if (! $this->isOtpChannelAvailable($channel, $settingsService)) {
            return $this->error('OTP registration is currently disabled or unconfigured for this provider.', 403);
        }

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

    public function registerCustomerWithPassword(PasswordRegisterRequest $request, AuthService $authService): JsonResponse
    {
        try {
            $result = $authService->registerCustomerWithPassword(
                attributes: $request->safe()->only(['name', 'phone', 'email', 'password', 'device_name', 'alternate_phone', 'gender', 'dob']),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (AuthorizationException $e) {
            return $this->error($e->getMessage(), 403);
        } catch (ConflictHttpException $e) {
            return $this->error($e->getMessage(), 409);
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

    public function registerMistri(MistriRegisterRequest $request, AuthService $authService, SystemSettingsService $settingsService): JsonResponse
    {
        $channel = OtpChannel::from($request->string('channel')->toString());
        if (! $this->isOtpChannelAvailable($channel, $settingsService)) {
            return $this->error('OTP registration is currently disabled or unconfigured for this provider.', 403);
        }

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

    public function registerMistriWithPassword(PasswordRegisterRequest $request, AuthService $authService): JsonResponse
    {
        try {
            $result = $authService->registerMistriWithPassword(
                attributes: $request->safe()->only(['name', 'phone', 'email', 'password', 'device_name', 'bio', 'experience_years', 'service_area_summary']),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (AuthorizationException $e) {
            return $this->error($e->getMessage(), 403);
        } catch (ConflictHttpException $e) {
            return $this->error($e->getMessage(), 409);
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

    public function firebaseVerify(FirebaseVerifyRequest $request, AuthService $authService): JsonResponse
    {
        $expectedRole = $request->string('role')->toString();

        try {
            $result = $authService->loginWithFirebaseToken(
                idToken: $request->string('id_token')->toString(),
                expectedRole: $expectedRole,
                deviceName: $request->string('device_name')->toString(),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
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
            message: 'Logged in successfully via Firebase.',
        );
    }

    public function loginCustomer(PhoneOtpLoginRequest $request, AuthService $authService): JsonResponse
    {
        return $this->handlePhoneOtpLogin($request, $authService, 'customer');
    }

    public function loginCustomerWithPassword(PasswordLoginRequest $request, AuthService $authService): JsonResponse
    {
        return $this->handlePasswordLogin($request, $authService, 'customer');
    }

    public function loginMistri(PhoneOtpLoginRequest $request, AuthService $authService): JsonResponse
    {
        return $this->handlePhoneOtpLogin($request, $authService, 'mistri');
    }

    public function loginMistriWithPassword(PasswordLoginRequest $request, AuthService $authService): JsonResponse
    {
        return $this->handlePasswordLogin($request, $authService, 'mistri');
    }

    public function forgotPassword(ForgotPasswordRequest $request, AuthService $authService): JsonResponse
    {
        $authService->requestPasswordReset(
            phone: $request->string('phone')->toString(),
            expectedRole: $request->filled('role') ? $request->string('role')->toString() : null,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->success(
            data: null,
            message: 'If an account exists for this mobile number, password reset instructions have been sent.',
        );
    }

    public function resetPassword(ResetPasswordRequest $request, AuthService $authService): JsonResponse
    {
        try {
            $authService->resetPasswordWithToken(
                phone: $request->string('phone')->toString(),
                token: $request->string('token')->toString(),
                newPassword: $request->string('password')->toString(),
                expectedRole: $request->filled('role') ? $request->string('role')->toString() : null,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (AuthorizationException $e) {
            return $this->error($e->getMessage(), 403);
        }

        return $this->success(
            data: null,
            message: 'Password has been reset successfully. Please log in with your new password.',
        );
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

    private function handlePasswordLogin(
        PasswordLoginRequest $request,
        AuthService $authService,
        string $expectedRole
    ): JsonResponse {
        try {
            $result = $authService->loginWithPassword(
                phone: $request->string('phone')->toString(),
                password: $request->string('password')->toString(),
                expectedRole: $expectedRole,
                deviceName: $request->string('device_name')->toString(),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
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

    private function isOtpChannelAvailable(OtpChannel $channel, SystemSettingsService $settingsService): bool
    {
        $authSettings = $settingsService->getAuthOtpSettings();
        if (! ($authSettings['otp_enabled'] ?? false)) {
            return false;
        }

        $providerKey = match ($channel) {
            OtpChannel::WhatsApp => 'whatsapp_otp',
            OtpChannel::Sms => 'msg91_otp',
            OtpChannel::Email => null,
        };

        if ($providerKey === null) {
            return false;
        }

        $toggleEnabled = match ($channel) {
            OtpChannel::WhatsApp => (bool) ($authSettings['whatsapp_otp_enabled'] ?? false),
            OtpChannel::Sms => (bool) ($authSettings['msg91_otp_enabled'] ?? false),
            default => false,
        };

        if (! $toggleEnabled) {
            return false;
        }

        if (! ($authSettings['development_mode'] ?? true)) {
            $overview = $settingsService->getAuthProvidersOverview();
            if (! ($overview[$providerKey]['is_configured'] ?? false)) {
                return false;
            }
        }

        return true;
    }

    private function handlePhoneOtpLogin(
        PhoneOtpLoginRequest $request,
        AuthService $authService,
        string $expectedRole
    ): JsonResponse {
        $authSettings = app(SystemSettingsService::class)->getAuthOtpSettings();
        $channel = OtpChannel::from($request->string('channel')->toString());
        $channelEnabled = match ($channel) {
            OtpChannel::WhatsApp => (bool) ($authSettings['whatsapp_otp_enabled'] ?? false),
            OtpChannel::Sms => (bool) ($authSettings['msg91_otp_enabled'] ?? false),
            OtpChannel::Email => false,
        };

        if (! ($authSettings['otp_enabled'] ?? false) || ! $channelEnabled) {
            return $this->error('OTP authentication is currently disabled.', 403);
        }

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
