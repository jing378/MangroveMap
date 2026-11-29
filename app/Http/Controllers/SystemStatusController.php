<?php

namespace App\Http\Controllers;

use App\Models\AdminActionRequest;
use App\Models\User;
use App\Services\SystemHealth;

/**
 * Super admin "System status": every check from App\Services\SystemHealth, read-only. Secrets are never
 * shown, only whether they are set.
 */
class SystemStatusController extends Controller
{
    public function index(SystemHealth $health)
    {
        return view('admin.system-status', [
            'groups' => $health->groups(),
            'failedJobs' => $health->failedJobs()['latest'],
            'accounts' => [
                'super_admins' => User::superAdmins()->count(),
                'admins' => User::where('role', User::ROLE_ADMIN)->count(),
                'pending_requests' => AdminActionRequest::pending()->count(),
            ],
            'checkedAt' => now(),
        ]);
    }
}
