<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Accounts created or reset by an admin must replace their temporary password
 * before using any other page (spec §4.3). Logout stays reachable.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            return redirect()->route('password.edit')
                ->with('warning', 'Ganti kata sandi sementara Anda sebelum melanjutkan.');
        }

        return $next($request);
    }
}
