<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAdminUser
{
    public const ADMIN_ROLES = [
        'super_admin',
        'admin',
        'staff',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user === null) {
            return redirect()->guest(route('admin.login'));
        }

        if ($user->status !== UserStatus::Active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'Account is not active.');
        }

        if (! $user->hasAnyRole(self::ADMIN_ROLES)) {
            abort(403, 'Unauthorized.');
        }

        return $next($request);
    }
}
