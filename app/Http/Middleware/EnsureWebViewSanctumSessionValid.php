<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureWebViewSanctumSessionValid
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check() && $request->hasSession()) {
            $tokenId = $request->session()->get('webview_sanctum_token_id');

            if ($tokenId !== null) {
                $userId = (int) Auth::guard('web')->id();
                $stillValid = PersonalAccessToken::query()
                    ->whereKey((int) $tokenId)
                    ->where('tokenable_id', $userId)
                    ->where('tokenable_type', User::class)
                    ->exists();

                if (! $stillValid) {
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    if ($request->routeIs('customer.webview.restore')) {
                        return $next($request);
                    }

                    if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                        return response()->json([
                            'message' => 'Your session has expired. Please sign in again.',
                        ], 401);
                    }

                    return redirect()->route('login');
                }
            }
        }

        return $next($request);
    }
}
