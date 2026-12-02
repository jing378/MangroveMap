<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Super admin pages (System status). Regular admins go back to the admin dashboard. */
class EnsureUserIsSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        // The super admin pages are hidden while the super admin layer is off (config/admin.php).
        abort_unless(config('admin.super_admin_enabled'), 404);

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
