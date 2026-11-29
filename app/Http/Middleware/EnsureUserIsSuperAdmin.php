<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Super admin pages (System status). Regular admins go back to the admin dashboard. */
class EnsureUserIsSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user?->isSuperAdmin()) {
            return $next($request);
        }

        if ($user?->isAdmin()) {
            return redirect()->route('admin.dashboard')->with('error', 'Only super administrators can open that page.');
        }

        return redirect()->to($user?->homeRoute() ?? route('login'));
    }
}
