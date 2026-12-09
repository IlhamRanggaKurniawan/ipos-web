<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class SetCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $user->loadMissing('company');

        if ($user->status !== 'active' || $user->company?->status !== 'active') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['login' => 'Akun atau perusahaan tidak aktif.']);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($user->company_id);

        if ($user->must_change_password && ! $request->routeIs('profile.*', 'password.update', 'logout')) {
            return redirect()->route('profile.edit')->with('warning', 'Ganti kata sandi Anda terlebih dahulu.');
        }

        return $next($request);
    }
}