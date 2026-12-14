<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SystemSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    public function index(SystemSettingsService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'System settings retrieved.',
            'data' => [
                'general' => $service->getGeneralSettings(),
                'booking' => $service->getBookingSettings(),
                'auth_otp' => $service->getAuthOtpSettings(),
                'integrations' => $service->getIntegrationsOverview(),
            ],
        ]);
    }

    public function updateGeneral(Request $request, SystemSettingsService $service): JsonResponse
    {
        $validated = $request->validate([
            'platform_name' => ['required', 'string', 'max:120'],
            'support_email' => ['required', 'email', 'max:150'],
            'support_phone' => ['required', 'string', 'max:30'],
            'business_address' => ['required', 'string', 'max:500'],
            'default_currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'timezone:all'],
            'date_format' => ['required', 'string', 'max:30'],
            'time_format' => ['required', 'string', 'max:30'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'General settings updated.',
            'data' => $service->updateGeneralSettings($validated, $request->user()),
        ]);
    }

    public function updateBooking(Request $request, SystemSettingsService $service): JsonResponse
    {
        $validated = $request->validate([
            'response_timeout_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'cancellation_window_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'allow_customer_cancellation' => ['required', 'boolean'],
            'max_advance_booking_days' => ['required', 'integer', 'min:1', 'max:365'],
            'auto_expire_pending' => ['required', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Booking settings updated.',
            'data' => $service->updateBookingSettings($validated, $request->user()),
        ]);
    }

    public function updateAuthOtp(Request $request, SystemSettingsService $service): JsonResponse
    {
        $validated = $request->validate([
            'active_provider' => ['required', 'in:development,whatsapp,sms'],
            'development_mode' => ['required', 'boolean'],
            'otp_length' => ['required', 'integer', 'min:4', 'max:8'],
            'expiry_seconds' => ['required', 'integer', 'min:60', 'max:1800'],
            'resend_cooldown_seconds' => ['required', 'integer', 'min:15', 'max:600'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'rate_limit_per_hour' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Authentication & OTP settings updated.',
            'data' => $service->updateAuthOtpSettings($validated, $request->user()),
        ]);
    }

    public function updateIntegration(Request $request, string $providerKey, SystemSettingsService $service): JsonResponse
    {
        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'environment' => ['required', 'in:sandbox,production'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'sender_id' => ['nullable', 'string', 'max:120'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'template_id' => ['nullable', 'string', 'max:120'],
            'host' => ['nullable', 'string', 'max:150'],
            'port' => ['nullable', 'string', 'max:10'],
            'username' => ['nullable', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['nullable', 'email', 'max:150'],
            'project_id' => ['nullable', 'string', 'max:150'],
            'server_key' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:20'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Integration settings updated.',
            'data' => $service->updateIntegration($providerKey, $validated, $request->user()),
        ]);
    }
}
