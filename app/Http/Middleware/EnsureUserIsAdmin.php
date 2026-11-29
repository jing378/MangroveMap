<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class EnsureUserIsAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     * @return Response|RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check() && Auth::user()->isAdmin()) {
            return $next($request);
        }

        if (Auth::check() && Auth::user()->isEndUser()) {
            return redirect()->route('dashboard');
        }

        if (Auth::check() && Auth::user()->isExpert()) {
            return redirect()->route('expert.dashboard');
        }

        return redirect()->route('login')->with('error', 'Admin access required.');
    }
}
