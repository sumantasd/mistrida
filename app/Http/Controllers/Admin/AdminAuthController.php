<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuthAuditStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        $user = Auth::guard('web')->user();

        if (
            $user !== null
            && $user->status === UserStatus::Active
            && $user->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
        ) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(AdminLoginRequest $request, AuthAuditService $audit): RedirectResponse
    {
        $email = $request->string('email')->toString();
        $password = $request->string('password')->toString();

        $user = User::query()->where('email', $email)->first();

        $validCredentials = $user !== null
            && $user->password !== null
            && Hash::check($password, $user->password);

        if (! $validCredentials || $user->status !== UserStatus::Active || ! $user->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)) {
            $audit->record(
                event: 'admin_login_failed',
                authMethod: 'email_password',
                status: $user !== null && $user->status !== UserStatus::Active
                    ? AuthAuditStatus::Blocked
                    : AuthAuditStatus::Failed,
                identifier: $email,
                userId: $user?->id,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => 'Invalid credentials or unauthorized account.',
                ]);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $audit->record(
            event: 'admin_login',
            authMethod: 'email_password',
            status: AuthAuditStatus::Success,
            identifier: $email,
            userId: $user->id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request, AuthAuditService $audit): RedirectResponse
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();

        if ($user !== null) {
            $audit->record(
                event: 'admin_logout',
                authMethod: 'web_session',
                status: AuthAuditStatus::Success,
                identifier: $user->email ?? $user->phone,
                userId: $user->id,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
