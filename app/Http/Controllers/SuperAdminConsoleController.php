<?php

namespace App\Http\Controllers;

use App\Models\AdminActionRequest;
use App\Models\Delineation;
use App\Models\DroneImageryLayer;
use App\Models\Feedback;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\ApprovedCoverageStats;
use App\Services\SystemHealth;

/**
 * The super admin's home (super-admin.console; admin.dashboard sends them here): running the system rather than the map
 * work. Approvals waiting for them, problems from System Status, the admin team and what it decided,
 * admins' recent actions, and a few platform figures; the full map and pipeline figures are on the
 * regular admin dashboard.
 */
class SuperAdminConsoleController extends Controller
{
    /** Pending approvals listed on the console; the rest are on Approvals. */
    private const PENDING_LIMIT = 6;

    private const HISTORY_LIMIT = 6;

    private const ACTIVITY_LIMIT = 8;

    /** "This month" figures for the team cover this many days. */
    public const TEAM_DAYS = 30;

    public function index(SystemHealth $health, ApprovedCoverageStats $coverage)
    {
        // The console lists the waiting requests, so their bell items count as seen.
        auth()->user()->markAlertsRead('approval_request');
        $since = now()->subDays(self::TEAM_DAYS);

        $pendingQuery = AdminActionRequest::pending();
        $pendingCount = (clone $pendingQuery)->count();
        $pending = (clone $pendingQuery)->with('requester:id,name,role')->oldest()->take(self::PENDING_LIMIT)->get();
        $oldestPending = $pending->first()?->created_at;

        $decided = AdminActionRequest::query()
            ->whereIn('status', [AdminActionRequest::APPROVED, AdminActionRequest::REJECTED])
            ->where('decided_at', '>=', $since)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $history = AdminActionRequest::query()
            ->where('status', '!=', AdminActionRequest::PENDING)
            ->with(['requester:id,name', 'decider:id,name'])
            ->latest('decided_at')
            ->latest('id')
            ->take(self::HISTORY_LIMIT)
            ->get();

        $problems = $health->problems();
        $failedJobs = $health->failedJobs()['count'];

        $coverageSummary = $coverage->summary();

        return view('admin.super-console', [
            'pending' => $pending,
            'pendingCount' => $pendingCount,
            'oldestPending' => $oldestPending,
            'decided' => [
                'approved' => (int) ($decided[AdminActionRequest::APPROVED] ?? 0),
                'rejected' => (int) ($decided[AdminActionRequest::REJECTED] ?? 0),
            ],
            'history' => $history,
            'problems' => $problems,
            'failedJobs' => $failedJobs,
            'team' => $this->team($since),
            'adminActivity' => UserActivity::query()
                ->whereHas('user', fn ($query) => $query->admins())
                ->with('user:id,name,role')
                ->latest()
                ->take(self::ACTIVITY_LIMIT)
                ->get(),
            'platform' => [
                'users' => User::count(),
                'approvedHectares' => $coverageSummary['area_ha'],
                'pendingDelineations' => Delineation::pending()->count(),
                // Like the Drone Surveys "Failed" filter: the layer or one of its AI steps failed.
                'droneFailed' => DroneImageryLayer::where(fn ($query) => $query
                    ->where('status', 'failed')
                    ->orWhere('segmentation_status', 'failed')
                    ->orWhere('classification_status', 'failed'))->count(),
                'newFeedback' => Feedback::where('status', 'new')->count(),
                'expertApplications' => User::pendingExpertApplications()->count(),
            ],
            'teamDays' => self::TEAM_DAYS,
        ]);
    }

    /** Every admin and super admin, super admins first, with their requests and decisions. */
    private function team($since)
    {
        $loggedInNow = array_flip(User::loggedInNowIds());

        $pendingBy = AdminActionRequest::pending()
            ->selectRaw('requested_by, count(*) as total')
            ->groupBy('requested_by')
            ->pluck('total', 'requested_by');
        $requestedBy = AdminActionRequest::where('created_at', '>=', $since)
            ->selectRaw('requested_by, count(*) as total')
            ->groupBy('requested_by')
            ->pluck('total', 'requested_by');
        $decidedBy = AdminActionRequest::where('decided_at', '>=', $since)
            ->whereIn('status', [AdminActionRequest::APPROVED, AdminActionRequest::REJECTED])
            ->selectRaw('decided_by, count(*) as total')
            ->groupBy('decided_by')
            ->pluck('total', 'decided_by');

        return User::admins()
            ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END', [User::ROLE_SUPER_ADMIN])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'last_seen_at', 'last_login_at'])
            ->map(fn (User $admin) => [
                'user' => $admin,
                'status' => $admin->loginStatusLabel(isset($loggedInNow[$admin->id])),
                'online' => isset($loggedInNow[$admin->id]),
                'pending' => (int) ($pendingBy[$admin->id] ?? 0),
                'requested' => (int) ($requestedBy[$admin->id] ?? 0),
                'decided' => (int) ($decidedBy[$admin->id] ?? 0),
            ]);
    }
}
