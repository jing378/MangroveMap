<?php

namespace App\Http\Controllers;

use App\Models\AdminActionRequest;
use App\Models\User;
use App\Services\AdminActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin "Approvals": regular admins' decisions waiting for a super admin (App\Services\AdminActions).
 * Super admins see everyone's requests and approve or reject them; regular admins see their own and may
 * withdraw one while it is pending.
 */
class AdminActionRequestController extends Controller
{
    public function index(Request $request)
    {
        // Approvals are hidden while the super admin layer is off (config/admin.php).
        abort_unless(User::superAdminEnabled(), 404);
        $viewer = $request->user();
        abort_unless($viewer->isAdmin(), 403);
        $viewer->markAlertsRead('approval_request', 'approval_decided');

        $status = array_key_exists((string) $request->query('status'), AdminActionRequest::STATUSES)
            ? (string) $request->query('status')
            : null;

        $scope = fn (Builder $query) => $query->when(
            ! $viewer->isSuperAdmin(),
            fn (Builder $mine) => $mine->where('requested_by', $viewer->id),
        );

        $pending = AdminActionRequest::query()->tap($scope)->pending()
            ->with('requester:id,name,role')
            ->oldest()
            ->get();

        $history = AdminActionRequest::query()->tap($scope)
            ->where('status', '!=', AdminActionRequest::PENDING)
            ->when($status && $status !== AdminActionRequest::PENDING, fn (Builder $query) => $query->where('status', $status))
            ->with(['requester:id,name', 'decider:id,name'])
            ->latest('decided_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.approvals', [
            'pending' => $pending,
            'history' => $history,
            'status' => $status,
            'isSuperAdmin' => $viewer->isSuperAdmin(),
            'hasSuperAdmin' => User::superAdmins()->exists(),
        ]);
    }

    public function approve(Request $request, AdminActionRequest $actionRequest, AdminActions $actions): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $result = $actions->approve($actionRequest, $request->user(), $this->note($request));

        return $this->back($result, $request);
    }

    public function reject(Request $request, AdminActionRequest $actionRequest, AdminActions $actions): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $result = $actions->reject($actionRequest, $request->user(), $this->note($request));

        return $this->back($result, $request);
    }

    /** The requester withdraws their own request. */
    public function cancel(Request $request, AdminActionRequest $actionRequest, AdminActions $actions): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() && (int) $actionRequest->requested_by === (int) $request->user()->id, 403);

        return $this->back($actions->cancel($actionRequest, $request->user()));
    }

    private function note(Request $request): ?string
    {
        return $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
    }

    /** Back to Approvals, or to the super admin console when the decision was made there (return_to=console). */
    private function back(array $result, ?Request $request = null): RedirectResponse
    {
        $route = $request?->input('return_to') === 'console' ? 'super-admin.console' : 'admin.approvals.index';

        return redirect()->route($route)
            ->with($result['status'] === 'error' ? 'error' : 'success', $result['message']);
    }
}
