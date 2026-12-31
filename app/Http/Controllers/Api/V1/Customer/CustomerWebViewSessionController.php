<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\AuthAuditStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\AuthAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class CustomerWebViewSessionController extends BaseApiController
{
    private const EXCHANGE_TTL_SECONDS = 90;

    public function exchange(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (
            $user->status !== UserStatus::Active
            || ! $user->hasRole('customer')
            || $user->hasAnyRole(['super_admin', 'admin', 'staff'])
        ) {
            return $this->error('Account is not authorized for Customer WebView access.', 403);
        }

        $validated = $request->validate([
            'redirect_to' => ['nullable', 'string', 'max:500'],
        ]);

        $redirectTo = $this->sanitizeRedirectPath($validated['redirect_to'] ?? null);
        $currentToken = $user->currentAccessToken();

        if (! $currentToken instanceof PersonalAccessToken) {
            return $this->error('A valid Sanctum access token is required.', 401);
        }

        $plainToken = Str::random(64);
        $cacheKey = $this->cacheKey($plainToken);

        Cache::put($cacheKey, [
            'user_id' => $user->id,
            'token_id' => $currentToken->id,
            'redirect_to' => $redirectTo,
        ], now()->addSeconds(self::EXCHANGE_TTL_SECONDS));

        return $this->success(
            data: [
                'exchange_token' => $plainToken,
                'expires_in_seconds' => self::EXCHANGE_TTL_SECONDS,
                'redirect_to' => $redirectTo,
                'redeem_url' => route('customer.webview.restore', ['token' => $plainToken]),
            ],
            message: 'Single-use WebView session exchange token generated.',
        );
    }

    public function restore(Request $request, AuthAuditService $audit): RedirectResponse
    {
        $token = trim((string) $request->query('token', ''));
        if ($token === '' || strlen($token) !== 64) {
            abort(401, 'Invalid or expired session exchange token.');
        }

        // Single-use atomic read-and-delete prevents replay attacks.
        $payload = Cache::pull($this->cacheKey($token));
        if (! is_array($payload) || empty($payload['user_id']) || empty($payload['token_id'])) {
            abort(401, 'Invalid or expired session exchange token.');
        }

        $tokenStillValid = PersonalAccessToken::query()
            ->whereKey((int) $payload['token_id'])
            ->where('tokenable_id', (int) $payload['user_id'])
            ->where('tokenable_type', User::class)
            ->exists();

        if (! $tokenStillValid) {
            abort(401, 'Session token has been revoked.');
        }

        $user = User::query()->find((int) $payload['user_id']);
        if (
            ! $user
            || $user->status !== UserStatus::Active
            || ! $user->hasRole('customer')
            || $user->hasAnyRole(['super_admin', 'admin', 'staff'])
        ) {
            abort(403, 'Unauthorized customer account.');
        }

        Auth::guard('web')->login($user, true);

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('webview_sanctum_token_id', (int) $payload['token_id']);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $audit->record(
            event: 'customer_webview_session_restored',
            authMethod: 'sanctum_bridge',
            status: AuthAuditStatus::Success,
            identifier: $user->phone ?? $user->email,
            userId: $user->id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $redirectTo = $this->sanitizeRedirectPath($payload['redirect_to'] ?? null);

        return redirect()->to($redirectTo);
    }

    public function logout(Request $request, AuthAuditService $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'device_id' => ['nullable', 'string', 'max:191'],
            'revoke_all' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['revoke_all'])) {
            $user->tokens()->delete();
        } else {
            $user->currentAccessToken()?->delete();
        }

        if (! empty($validated['device_id'])) {
            UserDevice::query()
                ->where('user_id', $user->id)
                ->where('device_id', trim((string) $validated['device_id']))
                ->update(['is_active' => false]);
        }

        $audit->record(
            event: 'customer_webview_logout',
            authMethod: 'sanctum_bridge',
            status: AuthAuditStatus::Success,
            identifier: $user->phone ?? $user->email,
            userId: $user->id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->success(
            data: [
                'clear_webview_cookies' => true,
                'web_logout_url' => route('logout'),
            ],
            message: 'Customer WebView session and access token revoked.',
        );
    }

    private function cacheKey(string $plainToken): string
    {
        return 'customer_webview_exchange:'.hash('sha256', $plainToken);
    }

    private function sanitizeRedirectPath(?string $raw): string
    {
        $default = '/customer/dashboard';
        if (! is_string($raw) || trim($raw) === '') {
            return $default;
        }

        $trimmed = trim($raw);
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $parsed = parse_url($trimmed);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (
            is_array($parsed)
            && isset($parsed['scheme'], $parsed['host'])
            && in_array(strtolower($parsed['scheme']), ['https', 'http'], true)
            && $appHost
            && strcasecmp($parsed['host'], $appHost) === 0
        ) {
            $path = $parsed['path'] ?? '/';
            $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

            return (str_starts_with($path, '/') ? $path : '/'.$path).$query;
        }

        return $default;
    }
}
