@extends('layouts.admin')

@section('title', 'Users Management - MangroveMap')

@section('content')
<div id="users-section">
    <div class="page-title">Users Management</div>

    <div class="grid cols-4">
        <div class="stat-card">
            <div class="stat-label">Total Users</div>
            <div class="stat-value green">{{ $totalUsers }}</div>
            <div class="stat-change positive">{{ $newSignups }} new this month</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Verified Users</div>
            <div class="stat-value">{{ $verifiedUsers }}</div>
            <div class="stat-change positive">{{ $totalUsers ? round($verifiedUsers / $totalUsers * 100) : 0 }}% have verified their email</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Active Now</div>
            <div class="stat-value"><span class="presence-dot is-online" aria-hidden="true"></span> {{ $loggedInNowCount }}</div>
            <div class="stat-change">Logged in as of {{ now(\App\Models\User::ACTIVITY_TIMEZONE)->format('g:i A') }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Admin Users</div>
            <div class="stat-value">{{ $adminUsers }}</div>
            @if(config('admin.super_admin_enabled'))
            <div class="stat-change">{{ $superAdminUsers }} super {{ $superAdminUsers === 1 ? 'administrator' : 'administrators' }}</div>
            @endif
        </div>
    </div>

    <div class="section" id="expert-applications">
        <div class="section-title">
            <i class="bi bi-person-badge"></i> Pending Expert Applications
            <span class="badge {{ $expertApplications->isEmpty() ? 'secondary' : 'pending' }}">{{ $expertApplications->count() }}</span>
        </div>

        @forelse($expertApplications as $applicant)
        <div class="application-card">
            <div class="application-main">
                <div class="user-cell">
                    <div class="user-avatar">{{ collect(explode(' ', $applicant->name))->map(fn($part) => strtoupper(substr($part, 0, 1)))->join('') }}</div>
                    <div>
                        <div class="user-name">{{ $applicant->name }}</div>
                        <div class="user-info">
                            <!--email_off-->{{ $applicant->email }}<!--/email_off-->@if($applicant->phone) · {{ $applicant->phone }}@endif
                            · Applied {{ $applicant->expert_applied_at?->diffForHumans() ?? 'recently' }}
                            @unless($applicant->email_verified_at)· <span class="unverified-note">Email not verified</span>@endunless
                        </div>
                    </div>
                </div>
                <dl class="application-details">
                    <dt>Organization</dt>
                    <dd>{{ $applicant->organization ?: '—' }}</dd>
                    <dt>Qualifications &amp; experience</dt>
                    <dd class="application-qualifications">{{ $applicant->expert_qualifications ?: '—' }}</dd>
                    <dt>Certificate</dt>
                    <dd>
                        @if($applicant->expert_certificate_path)
                        <a href="{{ route('admin.expert-applications.certificate', $applicant) }}" target="_blank" rel="noopener" class="application-certificate">
                            <i class="bi bi-file-earmark-text"></i> {{ $applicant->expert_certificate_name ?: 'View certificate' }}
                        </a>
                        @else
                        —
                        @endif
                    </dd>
                </dl>
            </div>
            <div class="application-actions">
                <form action="{{ route('admin.expert-applications.approve', $applicant) }}" method="POST"
                    data-confirm="Approve this expert application?" data-confirm-message="{{ $applicant->name }} becomes an expert and is notified."
                    data-confirm-label="Approve" data-busy-label="Approving...">
                    @csrf
                    <button type="submit" class="btn-primary"><i class="bi bi-check-lg"></i> Approve</button>
                </form>
                <details class="reject-details">
                    <summary class="btn-secondary btn-reject"><i class="bi bi-x-lg"></i> Reject</summary>
                    <form action="{{ route('admin.expert-applications.reject', $applicant) }}" method="POST" class="reject-form"
                        data-confirm="Reject this expert application?" data-confirm-message="{{ $applicant->name }} stays a resident and is notified, with your reason if you gave one."
                        data-confirm-label="Reject" data-confirm-tone="danger" data-busy-label="Rejecting...">
                        @csrf
                        <label for="rejection_notes_{{ $applicant->id }}">Reason (optional, shared with the applicant)</label>
                        <textarea id="rejection_notes_{{ $applicant->id }}" name="rejection_notes" rows="2" maxlength="1000"></textarea>
                        <button type="submit" class="btn-danger">Confirm rejection</button>
                    </form>
                </details>
            </div>
        </div>
        @empty
        <p class="empty-note">No expert applications are waiting for review.</p>
        @endforelse
    </div>

    <div class="section">
        <div class="section-title-with-actions">
            <div><i class="bi bi-people"></i> User Directory</div>
        </div>

        <div class="filter-bar">
            <input type="text" class="search-input" placeholder="Search users by name or email...">
            <select class="filter-select" aria-label="Filter by role">
                <option value="">All Roles</option>
                @foreach(\App\Models\User::ROLE_LABELS as $roleValue => $roleName)
                @continue($roleValue === 'super_admin' && ! config('admin.super_admin_enabled'))
                <option value="{{ $roleValue }}">{{ $roleName }}</option>
                @endforeach
            </select>
            <select class="filter-select" aria-label="Filter by status">
                <option value="">All Status</option>
                <option value="active">Active (logged in now)</option>
                <option value="logged-out">Not logged in</option>
                <option value="verified">Verified</option>
                <option value="not-verified">Not verified</option>
            </select>
        </div>

        <div class="table-container directory-table-container">
            <table class="table directory-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th>Login Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                    @php
                    $initials = collect(explode(' ', $user->name))
                    ->map(fn($part) => strtoupper(substr($part, 0, 1)))
                    ->join('');
                    $roleClass = match (true) {
                    $user->isAdmin() => 'admin',
                    $user->isExpert() => 'scientist',
                    default => 'viewer',
                    };
                    $roleLabel = $user->roleLabel();
                    $statusLabel = $user->email_verified_at ? 'Verified' : 'Not verified';
                    $statusClass = $user->email_verified_at ? 'success' : 'secondary';
                    $loggedInNow = in_array($user->id, $loggedInNowIds ?? [], true);
                    @endphp
                    <tr data-role="{{ $user->role }}" data-login="{{ $loggedInNow ? 'active' : 'logged-out' }}"
                        data-verified="{{ $user->email_verified_at ? 'verified' : 'not-verified' }}">
                        <td class="cell-user">
                            <div class="user-cell">
                                <div class="user-avatar">
                                    {{ $initials }}
                                    @if($loggedInNow)
                                        <span class="presence-dot avatar-presence is-online" title="Active (logged in now)" aria-hidden="true"></span>
                                    @endif
                                </div>
                                <div>
                                    <div class="user-name">{{ $user->name }}</div>
                                    <div class="user-info">{{ $user->organization ?? $roleLabel }}</div>
                                </div>
                            </div>
                        </td>
                        <td data-label="Email" class="cell-email"><!--email_off-->{{ $user->email }}<!--/email_off--></td>
                        <td data-label="Role">
                            <span class="role-badge {{ $roleClass }}">{{ $roleLabel }}</span>
                            @if($user->hasPendingExpertApplication())
                            <a href="#expert-applications" class="role-badge manager" title="Expert application pending review">Expert applicant</a>
                            @endif
                        </td>
                        <td data-label="Status"><span class="badge {{ $statusClass }}">{{ $statusLabel }}</span></td>
                        <td data-label="Joined">{{ $user->created_at?->format('M j, Y') ?? 'Unknown' }}</td>
                        <td data-label="Login status">
                            <span class="presence-status {{ $loggedInNow ? 'is-online' : '' }}">
                                <span class="presence-dot {{ $loggedInNow ? 'is-online' : '' }}" aria-hidden="true"></span>
                                <span>{{ $user->loginStatusLabel($loggedInNow) }}</span>
                            </span>
                        </td>
                        <td class="actions-cell">
                            @php
                            $canManage = \App\Services\AdminActions::canManageUser(auth()->user(), $user);
                            $waitingRequests = $pendingUserRequests->get($user->id, collect());
                            $deleteWaiting = $waitingRequests->contains('action', \App\Services\AdminActions::DELETE_USER);
                            @endphp
                            <a class="action-btn view" href="{{ route('admin.users.show', $user) }}" title="View" data-action="show"><i class="bi bi-eye"></i></a>
                            @if($canManage)
                            <a class="action-btn edit" href="{{ route('admin.users.edit', $user) }}" title="Edit" data-action="edit"><i class="bi bi-pencil"></i></a>
                            @if(! $user->is(auth()->user()) && ! $deleteWaiting)
                            <form action="{{ route('admin.users.destroy', $user) }}" method="POST"
                                @if($isSuperAdmin)
                                data-confirm="Delete this user?" data-confirm-message="{{ $user->name }}'s account is permanently deleted. This cannot be undone."
                                data-confirm-label="Delete"
                                @else
                                data-confirm="Ask to delete this user?" data-confirm-message="A super administrator must approve this first. {{ $user->name }}'s account stays until then, and is permanently deleted once approved."
                                data-confirm-label="Send for approval"
                                @endif
                                data-confirm-tone="danger" data-busy-label="{{ $isSuperAdmin ? 'Deleting...' : 'Sending...' }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="action-btn delete" title="{{ $isSuperAdmin ? 'Delete' : 'Ask to delete (needs approval)' }}"><i class="bi bi-trash"></i></button>
                            </form>
                            @endif
                            @else
                            <span class="action-btn locked" title="Only a super administrator can manage administrator accounts"><i class="bi bi-lock"></i></span>
                            @endif
                            @include('admin.partials.awaiting-approval', ['requests' => $waitingRequests])
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center">No users found.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            <button class="pagination-btn{{ $users->onFirstPage() ? ' disabled' : '' }}">← Previous</button>
            <div class="pagination-info">Page {{ $users->currentPage() }} of {{ $users->lastPage() }} ({{ $users->total() }} users)</div>
            <button class="pagination-btn{{ $users->hasMorePages() ? '' : ' disabled' }}">Next →</button>
        </div>
    </div>

    <div class="section">
        <div class="section-title"><i class="bi bi-clipboard-check"></i> Recent User Activity
            <a href="{{ route('admin.activity-logs.index') }}" class="section-link">View all logs <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Activity</th>
                        <th>Module</th>
                        <th>Status</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentActivities as $activity)
                    <tr>
                        <td>{{ $activity->user?->name ?? 'Unknown' }}</td>
                        <td><a href="{{ route('admin.activity-logs.show', $activity) }}" class="activity-link">{{ $activity->activity }}</a></td>
                        <td>{{ $activity->module }}</td>
                        <td><span class="badge {{ $activity->status }}">{{ ucfirst($activity->status) }}</span></td>
                        <td>{{ $activity->created_at?->format('M j, g:i A') ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">No activity recorded yet. Run <code>php artisan db:seed</code>.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div id="userModalOverlay" class="modal-overlay" aria-hidden="true">
        <div class="modal-window" role="dialog" aria-modal="true" aria-labelledby="userModalTitle">
            <div id="userModalContent" class="modal-content">
                <div class="modal-loading">Loading...</div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('styles')
<style>
    .page-title {
        font-size: 28px;
        font-weight: 800;
        color: var(--fg-1a2e1a, #1a2e1a);
        margin-bottom: 24px;
    }

    .grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 20px;
        margin-bottom: 28px;
    }

    .grid.cols-4 {
        grid-template-columns: repeat(4, 1fr);
    }

    .grid.cols-2 {
        grid-template-columns: repeat(2, 1fr);
    }

    .stat-card {
        background: var(--bg-ffffff, #fff);
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 14px;
        padding: 20px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        transition: all 0.15s;
    }

    .stat-card:hover {
        border-color: #1e9e62;
        box-shadow: 0 4px 16px rgba(30, 158, 98, 0.1);
    }

    .stat-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #9ab0a0;
        margin-bottom: 8px;
    }

    .stat-value {
        font-size: 32px;
        font-weight: 800;
        color: var(--fg-1a2e1a, #1a2e1a);
        margin-bottom: 8px;
    }

    .stat-value.green {
        color: var(--fg-1e9e62, #1e9e62);
    }

    .stat-change {
        font-size: 12px;
        font-weight: 600;
        color: #7a9a7a;
    }

    .stat-change.positive {
        color: var(--fg-1e9e62, #1e9e62);
    }

    .section {
        background: var(--bg-ffffff, #fff);
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 14px;
        padding: 24px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        margin-bottom: 28px;
    }

    .section-title {
        font-size: 16px;
        font-weight: 700;
        color: var(--fg-1a2e1a, #1a2e1a);
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .section-title-with-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        font-size: 16px;
        font-weight: 700;
        color: var(--fg-1a2e1a, #1a2e1a);
    }

    .filter-bar {
        display: flex;
        gap: 12px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }

    .search-input,
    .filter-select {
        padding: 10px 14px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        background: var(--bg-ffffff, #fff);
        color: var(--fg-3a5a3a, #3a5a3a);
        transition: all 0.15s;
    }

    .search-input {
        flex: 1;
        min-width: 200px;
    }

    .search-input:focus,
    .filter-select:focus {
        outline: none;
        border-color: #1e9e62;
        box-shadow: 0 0 0 3px rgba(30, 158, 98, 0.1);
    }

    .filter-select {
        min-width: 140px;
        cursor: pointer;
    }

    .table-container {
        overflow-x: auto;
        margin-bottom: 20px;
    }

    .table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
    }

    .table th {
        background: var(--bg-f5f7f6, #f5f7f6);
        padding: 12px 16px;
        text-align: left;
        font-weight: 700;
        color: #9ab0a0;
        border-bottom: 1px solid var(--bd-e0e8e0, #e0e8e0);
        text-transform: uppercase;
        font-size: 10px;
        letter-spacing: 0.5px;
    }

    .table td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--bd-f0f4f0, #f0f4f0);
        color: var(--fg-3a5a3a, #3a5a3a);
    }

    .table tr:hover {
        background: var(--bg-f5f7f6, #f5f7f6);
    }

    .badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 10px;
        font-weight: 700;
    }

    .badge.success {
        background: var(--bg-edf7f2, #edf7f2);
        color: var(--fg-1e9e62, #1e9e62);
        border: 1px solid var(--bd-b0e0c0, #b0e0c0);
    }

    .badge.pending {
        background: var(--bg-fdf5e8, #fdf5e8);
        color: var(--fg-c07818, #c07818);
        border: 1px solid var(--bd-e8cc98, #e8cc98);
    }

    .badge.rejected {
        background: var(--bg-fdf0ee, #fdf0ee);
        color: var(--fg-d04030, #d04030);
        border: 1px solid var(--bd-e8b8b0, #e8b8b0);
    }

    .badge.secondary {
        background: var(--bg-f0f4f0, #f0f4f0);
        color: var(--fg-6a8a6a, #6a8a6a);
        border: 1px solid var(--bd-d4e0d4, #d4e0d4);
    }

    .section-link {
        margin-left: auto;
        font-size: 12px;
        font-weight: 600;
        color: var(--fg-1e9e62, #1e9e62);
        text-decoration: none;
    }

    .section-link:hover,
    .activity-link:hover {
        text-decoration: underline;
    }

    .activity-link {
        color: inherit;
        text-decoration: none;
    }

    .application-card {
        display: flex;
        justify-content: space-between;
        gap: 20px;
        padding: 16px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 12px;
        background: var(--bg-fbfcfb, #fbfcfb);
    }

    .application-card + .application-card {
        margin-top: 12px;
    }

    .application-main {
        flex: 1;
        min-width: 0;
    }

    .application-details {
        display: grid;
        grid-template-columns: 180px 1fr;
        gap: 6px 16px;
        margin: 14px 0 0;
        font-size: 12px;
        color: var(--fg-3a5a3a, #3a5a3a);
    }

    .application-details dt {
        font-weight: 700;
        color: #9ab0a0;
        text-transform: uppercase;
        font-size: 10px;
        letter-spacing: 0.5px;
        padding-top: 2px;
    }

    .application-details dd {
        margin: 0;
    }

    .application-qualifications {
        white-space: pre-line;
    }

    .application-certificate {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-weight: 600;
        color: var(--fg-1e9e62, #1e9e62);
        text-decoration: none;
        word-break: break-all;
    }

    .application-certificate:hover {
        text-decoration: underline;
    }

    .unverified-note {
        color: var(--fg-c07818, #c07818);
        font-weight: 600;
    }

    .application-actions {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 8px;
        width: 220px;
        flex: none;
    }

    .application-actions .btn-primary {
        width: 100%;
    }

    .reject-details summary {
        list-style: none;
        text-align: center;
    }

    .reject-details summary::-webkit-details-marker {
        display: none;
    }

    /* Same as the notification cards: red outline at rest, so it reads as the reject action. */
    .btn-secondary.btn-reject {
        color: var(--fg-d04030, #d04030);
        border-color: var(--bd-e8b8b0, #e8b8b0);
    }

    .btn-secondary.btn-reject:hover,
    .reject-details[open] .btn-reject {
        border-color: #d04030;
        background: var(--bg-fdf0ee, #fdf0ee);
        color: var(--fg-d04030, #d04030);
    }

    .reject-form {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-top: 8px;
        font-size: 11px;
        color: var(--fg-6a8a6a, #6a8a6a);
    }

    .reject-form textarea {
        padding: 8px 10px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        resize: vertical;
    }

    .btn-danger {
        padding: 9px 16px;
        background: #d04030;
        color: #fff;
        border: none;
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
    }

    .empty-note {
        margin: 0;
        font-size: 13px;
        color: #7a9a7a;
    }

    @media (max-width: 768px) {
        .application-card {
            flex-direction: column;
        }

        .application-actions {
            width: 100%;
        }

        .application-details {
            grid-template-columns: 1fr;
        }
    }

    .user-cell {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .user-avatar {
        width: 36px;
        height: 36px;
        min-width: 36px;
        min-height: 36px;
        aspect-ratio: 1 / 1;
        flex-shrink: 0;
        border-radius: 50%;
        background: linear-gradient(135deg, #1e9e62 0%, #16a34a 100%);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 700;
        position: relative;
    }

    /* Green when the user is logged in right now, grey otherwise. */
    .presence-dot {
        display: inline-block;
        width: 9px;
        height: 9px;
        flex-shrink: 0;
        border-radius: 50%;
        background: var(--bg-b8c4bc, #b8c4bc);
        vertical-align: middle;
    }

    .presence-dot.is-online {
        background: #22c55e;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, .18);
    }

    .avatar-presence {
        position: absolute;
        right: -1px;
        bottom: -1px;
        width: 11px;
        height: 11px;
        border: 2px solid var(--bd-ffffff, #ffffff);
        box-shadow: none !important;
    }

    .presence-status {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        color: var(--fg-6a8a6a, #6a8a6a);
        white-space: nowrap;
    }

    .presence-status.is-online {
        color: var(--fg-15803d, #15803d);
        font-weight: 700;
    }

    .user-name {
        font-weight: 600;
        color: var(--fg-1a2e1a, #1a2e1a);
        margin-bottom: 2px;
    }

    .user-info {
        font-size: 11px;
        color: #9ab0a0;
    }

    .role-badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 10px;
        font-weight: 700;
        border: 1px solid;
    }

    .role-badge.admin {
        background: var(--bg-fdf0ee, #fdf0ee);
        color: var(--fg-d04030, #d04030);
        border-color: var(--bd-e8b8b0, #e8b8b0);
    }

    .role-badge.manager {
        background: var(--bg-fdf5e8, #fdf5e8);
        color: var(--fg-c07818, #c07818);
        border-color: var(--bd-e8cc98, #e8cc98);
    }

    .role-badge.scientist {
        background: var(--bg-edf7f2, #edf7f2);
        color: var(--fg-1e9e62, #1e9e62);
        border-color: var(--bd-b0e0c0, #b0e0c0);
    }

    .role-badge.analyst {
        background: var(--bg-eff6ff, #eff6ff);
        color: var(--fg-1e62d4, #1e62d4);
        border-color: var(--bd-93c5e8, #93c5e8);
    }

    .role-badge.viewer {
        background: var(--bg-f0f4f0, #f0f4f0);
        color: var(--fg-6a8a6a, #6a8a6a);
        border-color: var(--bd-d4e0d4, #d4e0d4);
    }

    .actions-cell {
        display: flex;
        gap: 8px;
        justify-content: center;
        align-items: center;
    }

    .actions-cell form {
        display: inline;
        margin: 0;
        padding: 0;
    }

    .action-btn {
        width: 32px;
        height: 32px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        background: var(--bg-ffffff, #fff);
        border-radius: 6px;
        cursor: pointer;
        font-size: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.15s;
        text-decoration: none;
        color: var(--fg-3a5a3a, #3a5a3a);
    }

    .action-btn:hover {
        border-color: #1e9e62;
        background: var(--bg-edf7f2, #edf7f2);
    }

    .action-btn.delete {
        color: var(--fg-d04030, #d04030);
        border-color: var(--bd-e8b8b0, #e8b8b0);
    }

    .action-btn.delete:hover {
        border-color: #d04030;
        background: var(--bg-fdf0ee, #fdf0ee);
    }

    .action-btn.locked,
    .action-btn.locked:hover {
        cursor: default;
        color: #8a9a8a;
        border-color: var(--bd-e0e8e0, #e0e8e0);
        background: var(--bg-f5f7f6, #f5f7f6);
    }

    .pagination {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 16px;
        margin-top: 20px;
    }

    .pagination-btn {
        padding: 8px 16px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        background: var(--bg-ffffff, #fff);
        border-radius: 8px;
        cursor: pointer;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        font-weight: 600;
        color: var(--fg-3a5a3a, #3a5a3a);
        transition: all 0.15s;
    }

    .pagination-btn:hover:not(.disabled) {
        border-color: #1e9e62;
        background: var(--bg-edf7f2, #edf7f2);
        color: var(--fg-1e9e62, #1e9e62);
    }

    .pagination-btn.disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .pagination-info {
        font-size: 12px;
        color: var(--fg-6a8a6a, #6a8a6a);
        font-weight: 500;
    }

    .role-stats {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .role-stat {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .role-stat-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--fg-3a5a3a, #3a5a3a);
    }

    .role-stat-bar {
        height: 8px;
        background: var(--bg-e0e8e0, #e0e8e0);
        border-radius: 4px;
        overflow: hidden;
    }

    .role-stat-fill {
        height: 100%;
        width: var(--w, 0%);
        transition: width 0.3s ease;
    }

    .role-stat-fill.admin {
        background: #d04030;
    }

    .role-stat-fill.manager {
        background: #c07818;
    }

    .role-stat-fill.scientist {
        background: #1e9e62;
    }

    .role-stat-fill.analyst {
        background: #1e62d4;
    }

    .role-stat-fill.viewer {
        background: #6a8a6a;
    }

    .role-stat-count {
        font-size: 11px;
        color: #9ab0a0;
    }

    .permissions-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .permission-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px;
        background: var(--bg-f5f7f6, #f5f7f6);
        border-radius: 8px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
    }

    .permission-item input[type="checkbox"] {
        width: 16px;
        height: 16px;
        cursor: pointer;
        accent-color: #1e9e62;
    }

    .permission-item label {
        flex: 1;
        font-size: 12px;
        font-weight: 500;
        color: var(--fg-3a5a3a, #3a5a3a);
        cursor: pointer;
    }

    .btn-primary {
        padding: 10px 20px;
        background: linear-gradient(135deg, #1e9e62 0%, #16a34a 100%);
        color: #fff;
        border: none;
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(30, 158, 98, 0.3);
    }

    .btn-secondary {
        padding: 10px 20px;
        background: var(--bg-ffffff, #fff);
        color: var(--fg-3a5a3a, #3a5a3a);
        border: 1.5px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s;
    }

    .btn-secondary:hover {
        border-color: #1e9e62;
        background: var(--bg-edf7f2, #edf7f2);
        color: var(--fg-1e9e62, #1e9e62);
    }

    .modal-overlay {
        position: fixed;
        inset: 0;
        display: none;
        justify-content: center;
        align-items: center;
        background: rgba(26, 46, 26, 0.5);
        padding: 20px;
        z-index: 9999;
        backdrop-filter: blur(2px);
    }

    .modal-overlay.active {
        display: flex;
    }

    .modal-window {
        width: min(100%, 820px);
        max-height: min(100%, 90vh);
        max-height: min(100%, 90dvh);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border-radius: 14px;
        background: var(--bg-ffffff, #fff);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        animation: modalFadeIn 0.2s ease;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
    }

    /* Header and actions stay fixed; only the body scrolls, whatever the screen height. */
    .modal-content {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
    }

    .modal-header,
    .modal-actions {
        flex: none;
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        padding: 24px 24px 20px;
        gap: 16px;
        border-bottom: 1px solid var(--bd-e0e8e0, #e0e8e0);
    }

    .modal-header h3 {
        font-size: 18px;
        margin: 0;
        color: var(--fg-1a2e1a, #1a2e1a);
        font-weight: 700;
    }

    .modal-subtitle {
        margin: 4px 0 0;
        color: #9ab0a0;
        font-size: 12px;
    }

    .modal-close {
        border: none;
        background: transparent;
        font-size: 28px;
        line-height: 1;
        cursor: pointer;
        color: var(--fg-6a8a6a, #6a8a6a);
        padding: 0;
        width: 28px;
        height: 28px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.15s;
    }

    .modal-close:hover {
        color: var(--fg-1a2e1a, #1a2e1a);
        background: var(--bg-f5f7f6, #f5f7f6);
        border-radius: 6px;
    }

    .modal-body {
        padding: 24px;
        overflow-y: auto;
        flex: 1 1 auto;
        min-height: 0;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
    }

    .modal-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        padding: 20px 24px;
        border-top: 1px solid var(--bd-e0e8e0, #e0e8e0);
    }

    .modal-loading {
        padding: 40px 24px;
        text-align: center;
        color: var(--fg-3a5a3a, #3a5a3a);
        font-weight: 600;
        font-size: 14px;
    }

    .modal-errors {
        margin-bottom: 16px;
    }

    .modal-body .table {
        margin: 0;
    }

    .modal-body .table th {
        background: var(--bg-f5f7f6, #f5f7f6);
        padding: 12px 16px;
        text-align: left;
        font-weight: 700;
        color: #9ab0a0;
        border-bottom: 1px solid var(--bd-e0e8e0, #e0e8e0);
        text-transform: uppercase;
        font-size: 10px;
        letter-spacing: 0.5px;
    }

    .modal-body .table td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--bd-f0f4f0, #f0f4f0);
        color: var(--fg-3a5a3a, #3a5a3a);
    }

    .modal-body .form-row {
        display: grid;
        grid-template-columns: 1fr;
        gap: 16px;
        margin-bottom: 0;
    }

    .modal-body .form-section {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .modal-body .form-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .modal-body .form-group label {
        font-size: 12px;
        font-weight: 600;
        color: var(--fg-3a5a3a, #3a5a3a);
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .modal-body .form-group .required {
        color: var(--fg-d04030, #d04030);
        font-weight: 700;
    }

    .modal-body .form-group input,
    .modal-body .form-group select {
        padding: 10px 12px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        color: var(--fg-3a5a3a, #3a5a3a);
        background: var(--bg-ffffff, #fff);
        transition: all 0.15s;
    }

    .modal-body .form-group input::placeholder,
    .modal-body .form-group select::placeholder {
        color: #9ab0a0;
    }

    .modal-body .form-error {
        margin-top: 6px;
        font-size: 11px;
        color: var(--fg-d04030, #d04030);
        line-height: 1.4;
    }

    .modal-body .error-message {
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .modal-body .error-message::before {
        content: "!";
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #d04030;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 700;
    }

    .modal-body .form-group input:focus,
    .modal-body .form-group select:focus {
        outline: none;
        border-color: #1e9e62;
        box-shadow: 0 0 0 3px rgba(30, 158, 98, 0.1);
    }

    .modal-body .password-wrapper {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .modal-body .password-wrapper input {
        flex: 1;
    }

    .modal-body .toggle-pw {
        width: 42px;
        height: 42px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 10px;
        background: var(--bg-ffffff, #fff);
        color: var(--fg-3a5a3a, #3a5a3a);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.15s;
    }

    .modal-body .toggle-pw:hover {
        border-color: #1e9e62;
        color: var(--fg-1e9e62, #1e9e62);
        background: var(--bg-f3fbf6, #f3fbf6);
    }

    .modal-body .form-section.password-section {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-top: 20px;
    }

    .modal-body .form-section.password-section .password-hint {
        grid-column: 1 / -1;
        background: var(--bg-f5f7f6, #f5f7f6);
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 10px;
        padding: 12px 14px;
        color: var(--fg-3a5a3a, #3a5a3a);
        font-size: 13px;
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 0;
    }

    .modal-body .form-section.password-section .form-group {
        min-width: 0;
    }

    /* Edit User modal: grouped like the profile page (Name / Account / Password). */
    .modal-user-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .modal-user-heading .modal-subtitle {
        overflow-wrap: anywhere;
    }

    .user-edit-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .edit-group {
        margin: 0;
        padding: 14px 16px 16px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 12px;
        background: var(--bg-fbfcfb, #fbfcfb);
        min-width: 0;
    }

    .edit-group legend {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0 6px;
        margin-left: -6px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        color: var(--fg-1e9e62, #1e9e62);
    }

    .edit-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px 16px;
    }

    .modal-body .edit-group .form-group input,
    .modal-body .edit-group .form-group select {
        width: 100%;
        min-width: 0;
        min-height: 40px;
        box-sizing: border-box;
    }

    .modal-body .edit-group .password-wrapper {
        gap: 6px;
    }

    .modal-body .edit-group .toggle-pw {
        width: 40px;
        height: 40px;
        flex: none;
        border-radius: 8px;
    }

    .modal-body .label-optional {
        font-weight: 500;
        color: #9ab0a0;
    }

    .modal-body .field-hint {
        font-size: 11px;
        line-height: 1.4;
        color: var(--fg-6a8a6a, #6a8a6a);
    }

    .modal-body .field-hint--notice {
        display: flex;
        gap: 5px;
        align-items: flex-start;
        color: var(--fg-c07818, #c07818);
    }

    .edit-group .password-hint {
        margin: 0 0 12px;
        font-size: 12px;
        color: var(--fg-6a8a6a, #6a8a6a);
    }

    .edit-group .password-rules {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin: 12px 0 0;
        padding: 0;
        list-style: none;
    }

    .edit-group .password-rules li {
        padding: 3px 9px;
        border-radius: 999px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        background: var(--bg-ffffff, #fff);
        font-size: 10.5px;
        color: var(--fg-6a8a6a, #6a8a6a);
    }

    /* User Details modal */
    .modal-body .detail-group + .detail-group {
        margin-top: 20px;
    }

    .modal-body .detail-group h4 {
        display: flex;
        align-items: center;
        gap: 6px;
        margin: 0 0 10px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        color: var(--fg-1e9e62, #1e9e62);
    }

    .detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1px;
        margin: 0;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 12px;
        overflow: hidden;
        background: var(--bg-e0e8e0, #e0e8e0);
    }

    .detail-grid > div {
        padding: 10px 14px;
        background: var(--bg-ffffff, #fff);
        min-width: 0;
    }

    .detail-grid > .detail-full {
        grid-column: 1 / -1;
    }

    .detail-grid dt {
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        color: #9ab0a0;
        margin-bottom: 4px;
    }

    .detail-grid dd {
        margin: 0;
        font-size: 13px;
        color: var(--fg-1a2e1a, #1a2e1a);
    }

    .detail-wrap {
        overflow-wrap: anywhere;
    }

    .activity-list {
        list-style: none;
        margin: 0;
        padding: 0;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 12px;
        overflow: hidden;
    }

    .activity-list li {
        padding: 10px 14px;
        background: var(--bg-ffffff, #fff);
    }

    .activity-list li + li {
        border-top: 1px solid var(--bd-f0f4f0, #f0f4f0);
    }

    .activity-main {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 10px;
    }

    .activity-text {
        font-size: 12.5px;
        color: var(--fg-1a2e1a, #1a2e1a);
        overflow-wrap: anywhere;
        min-width: 0;
    }

    .activity-main .badge {
        flex: none;
    }

    .activity-meta {
        margin-top: 3px;
        font-size: 11px;
        color: #9ab0a0;
    }

    @media (max-width: 560px) {
        .edit-grid,
        .detail-grid {
            grid-template-columns: 1fr;
        }

        .modal-user-heading .user-avatar {
            display: none;
        }
    }

    .modal-body .alert {
        padding: 14px 18px;
        border-radius: 10px;
        margin-bottom: 20px;
        font-size: 13px;
    }


    .modal-body .alert-danger {
        background: var(--bg-fdf0ee, #fdf0ee);
        color: var(--fg-d04030, #d04030);
        border: 1px solid var(--bd-e8b8b0, #e8b8b0);
    }

    .modal-body .alert-danger ul {
        margin: 0;
        padding-left: 20px;
    }

    .modal-body .alert-danger li {
        margin: 4px 0;
    }

    @keyframes modalSheetIn {
        from {
            transform: translateY(40px);
            opacity: 0;
        }

        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    @keyframes modalFadeIn {
        from {
            opacity: 0;
            transform: translateY(12px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @media (max-width: 1024px) {
        .modal-window {
            width: min(100%, 90vw);
        }

        .grid.cols-4 {
            grid-template-columns: repeat(2, 1fr);
        }

        .grid.cols-2 {
            grid-template-columns: 1fr;
        }

        .section-title-with-actions {
            flex-direction: column;
            align-items: flex-start;
            gap: 16px;
        }
    }

    @media (max-width: 768px) {
        .page-title {
            font-size: 22px;
            margin-bottom: 16px;
        }

        /* Phones: the modal is a bottom sheet with the buttons always in reach. */
        .modal-overlay {
            padding: 0;
            align-items: flex-end;
        }

        .modal-window {
            width: 100%;
            max-height: 92vh;
            max-height: 92dvh;
            border-radius: 16px 16px 0 0;
            border-bottom: none;
            animation: modalSheetIn 0.22s ease;
        }

        .modal-header {
            padding: 16px 16px 12px;
            align-items: center;
        }

        .modal-header h3 {
            font-size: 16px;
        }

        .modal-close {
            width: 36px;
            height: 36px;
            flex: none;
        }

        .modal-body {
            padding: 16px;
        }

        .modal-actions {
            padding: 12px 16px calc(12px + env(safe-area-inset-bottom, 0px));
            gap: 8px;
        }

        .modal-actions button {
            flex: 1;
            justify-content: center;
            min-height: 42px;
        }

        .edit-group {
            padding: 12px 12px 14px;
        }

        /* iOS zooms into fields with text under 16px; keep the form steady while typing. */
        .modal-body .edit-group .form-group input,
        .modal-body .edit-group .form-group select {
            font-size: 16px;
        }

        .modal-body .form-row {
            grid-template-columns: 1fr;
        }

        .modal-body .form-section.password-section {
            grid-template-columns: 1fr;
        }

        .grid.cols-4 {
            grid-template-columns: repeat(2, 1fr);
        }

        .grid {
            gap: 12px;
        }

        .section {
            padding: 16px;
            margin-bottom: 16px;
        }

        .filter-bar {
            flex-direction: column;
        }

        .search-input,
        .filter-select {
            width: 100%;
        }

        .table {
            font-size: 11px;
        }

        .table th,
        .table td {
            padding: 10px 12px;
        }

        /* User Directory: each row becomes a card (name on top, labelled details, actions at the bottom). */
        .directory-table-container {
            overflow-x: visible;
        }

        .directory-table thead {
            display: none;
        }

        .directory-table,
        .directory-table tbody,
        .directory-table tr,
        .directory-table td {
            display: block;
            width: 100%;
            box-sizing: border-box;
        }

        .directory-table tbody tr[data-role] {
            border: 1px solid var(--bd-e0e8e0, #e0e8e0);
            border-radius: 12px;
            padding: 12px 14px;
            background: var(--bg-ffffff, #fff);
        }

        .directory-table tbody tr + tr {
            margin-top: 10px;
        }

        .directory-table tr:hover {
            background: var(--bg-ffffff, #fff);
        }

        .directory-table td {
            padding: 0;
            border-bottom: none;
        }

        .directory-table td[data-label] {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 7px 0;
            border-top: 1px solid var(--bd-f0f4f0, #f0f4f0);
            font-size: 12px;
            text-align: right;
        }

        .directory-table td[data-label]::before {
            content: attr(data-label);
            flex: none;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #9ab0a0;
            text-align: left;
        }

        .directory-table td.cell-email {
            overflow-wrap: anywhere;
        }

        .directory-table td.cell-user {
            padding-bottom: 10px;
        }

        .directory-table .user-cell {
            min-width: 0;
        }

        .directory-table .user-cell > div:last-child {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .directory-table td[data-label="Role"] {
            flex-wrap: wrap;
            justify-content: flex-end;
            row-gap: 6px;
        }

        .directory-table td[data-label="Role"]::before {
            margin-right: auto;
        }

        .directory-table .actions-cell {
            display: flex !important;
            justify-content: flex-end;
            gap: 8px;
            padding-top: 10px !important;
            border-top: 1px solid var(--bd-f0f4f0, #f0f4f0) !important;
        }

        .directory-table .action-btn {
            width: 36px;
            height: 36px;
            font-size: 14px;
        }

        .directory-table td[colspan] {
            padding: 16px 0;
            text-align: center;
        }

        .pagination {
            flex-direction: column;
            gap: 12px;
        }

        .pagination-btn {
            width: 100%;
        }
    }
</style>
@endsection

@section('scripts')
@include('partials.flash-toast')
<script>
    function updateSearchFilter() {
        const searchTerm = document.querySelector('.search-input').value.toLowerCase();
        const roleFilter = document.querySelectorAll('.filter-select')[0].value;
        const statusFilter = document.querySelectorAll('.filter-select')[1].value;
        const tableRows = document.querySelectorAll('.table tbody tr[data-role]');

        tableRows.forEach(row => {
            const userName = row.cells[0].textContent.toLowerCase();
            const userEmail = row.cells[1].textContent.toLowerCase();
            const matchesSearch = userName.includes(searchTerm) || userEmail.includes(searchTerm);
            const matchesRole = !roleFilter || row.dataset.role === roleFilter;
            // Active / not logged in (live session), or verified / not verified (email).
            const matchesStatus = !statusFilter
                || row.dataset.login === statusFilter
                || row.dataset.verified === statusFilter;
            row.style.display = matchesSearch && matchesRole && matchesStatus ? '' : 'none';
        });
    }

    document.querySelector('.search-input').addEventListener('keyup', updateSearchFilter);

    document.querySelectorAll('.filter-select')[0].addEventListener('change', updateSearchFilter);
    document.querySelectorAll('.filter-select')[1].addEventListener('change', updateSearchFilter);

    const userModalOverlay = document.getElementById('userModalOverlay');
    const userModalContent = document.getElementById('userModalContent');

    function openModalLoading() {
        userModalContent.innerHTML = '<div class="modal-loading">Loading...</div>';
        userModalOverlay.classList.add('active');
        userModalOverlay.setAttribute('aria-hidden', 'false');
        // Keep the page behind the modal from scrolling (noticeable on phones).
        document.documentElement.style.overflow = 'hidden';
    }

    function closeModal() {
        userModalOverlay.classList.remove('active');
        userModalOverlay.setAttribute('aria-hidden', 'true');
        document.documentElement.style.overflow = '';
        userModalContent.innerHTML = '<div class="modal-loading">Loading...</div>';
    }

    function renderModalErrors(errors) {
        const errorContainer = userModalContent.querySelector('#userModalError');
        if (!errorContainer) return;

        // Clear any previous inline field errors.
        userModalContent.querySelectorAll('.form-error').forEach(el => {
            el.textContent = '';
            el.style.display = 'none';
        });

        const messages = [];
        if (Array.isArray(errors)) {
            messages.push(...errors);
        } else if (errors && typeof errors === 'object') {
            Object.entries(errors).forEach(([field, value]) => {
                if (Array.isArray(value)) {
                    const fieldError = userModalContent.querySelector(`#modal-${field}-error`);
                    if (fieldError) {
                        fieldError.textContent = value.join(' ');
                        fieldError.style.display = 'block';
                    }
                    messages.push(...value);
                }
            });
        }

        if (messages.length === 0) {
            errorContainer.style.display = 'none';
            errorContainer.innerHTML = '';
            return;
        }

        errorContainer.innerHTML = '<ul>' + messages.map(message => '<li>' + message + '</li>').join('') + '</ul>';
        errorContainer.style.display = 'block';
    }

    function bindModalActions() {
        userModalContent.querySelectorAll('[data-modal-close]').forEach(button => {
            button.addEventListener('click', closeModal);
        });

        const editButton = userModalContent.querySelector('.modal-edit-button');
        if (editButton) {
            editButton.addEventListener('click', function() {
                loadModalContent(editButton.dataset.url, 'edit');
            });
        }

        bindPhoneInput(userModalContent);
        bindPasswordToggles(userModalContent);

        const form = userModalContent.querySelector('form#userModalForm');
        if (form) {
            form.addEventListener('submit', async function(event) {
                event.preventDefault();
                const submitButton = event.submitter || userModalContent.querySelector('button[type="submit"], input[type="submit"]');
                renderModalErrors([]);

                // Errors are listed inside the modal, next to the fields, so no extra error message here.
                const outcome = await window.AppActions.run({
                    confirm: { title: 'Save changes?', message: 'The user\'s account details are updated.', confirmLabel: 'Save' },
                    button: submitButton,
                    busyLabel: 'Saving...',
                    lock: [...userModalContent.querySelectorAll('[data-modal-close]')],
                    task: () => modalRequest(form.action, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json' },
                        body: new FormData(form),
                    }),
                    errorMessage: false,
                });

                if (outcome.status === 'done') {
                    // The reloaded page shows the flashed success message as the shared toast.
                    closeModal();
                    window.location.reload();
                } else if (outcome.status === 'failed') {
                    const error = outcome.error;
                    if (error.response && error.response.status === 422) {
                        renderModalErrors(error.response.data.errors);
                    } else {
                        renderModalErrors(['Unable to save changes. Please try again.']);
                    }
                }
            });
        }
    }

    function bindPasswordToggles(root) {
        root.querySelectorAll('.toggle-pw').forEach(button => {
            button.addEventListener('click', () => {
                const targetId = button.dataset.target;
                const targetInput = root.querySelector(`#${targetId}`);
                if (!targetInput) {
                    return;
                }

                const show = targetInput.type === 'password';
                targetInput.type = show ? 'text' : 'password';
                button.innerHTML = show ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>' : '<i class="bi bi-eye" aria-hidden="true"></i>';
                const label = show ? 'Hide password' : 'Show password';
                button.setAttribute('aria-label', label);
                button.title = label;
            });
        });
    }

    function bindPhoneInput(root) {
        const phoneInput = root.querySelector('input[name="phone"]');
        if (!phoneInput) {
            return;
        }

        phoneInput.setAttribute('type', 'tel');
        phoneInput.setAttribute('inputmode', 'numeric');
        phoneInput.setAttribute('pattern', '[0-9]*');
        phoneInput.setAttribute('maxlength', '11');

        const normalizePhone = value => value.replace(/[^0-9]/g, '').slice(0, 11);

        phoneInput.addEventListener('input', function(e) {
            e.target.value = normalizePhone(e.target.value);
        });

        phoneInput.addEventListener('paste', function() {
            setTimeout(() => {
                phoneInput.value = normalizePhone(phoneInput.value);
            }, 10);
        });
    }

    // Links are generated with the server's idea of the site address. Behind a tunnel or proxy
    // (e.g. opening the site on a phone over https) that can be http:// or another host, and the
    // browser then blocks the request. Asking for the same path on the current page's own origin avoids it.
    function sameOriginUrl(url) {
        const target = new URL(url, window.location.href);
        return target.pathname + target.search;
    }

    // Plain fetch instead of axios: axios comes from the Vite bundle, which a phone cannot load
    // while the Vite dev server runs on this computer's localhost. Failures are thrown in the
    // same shape as axios errors ({ response: { status, data } }) so the callers stay simple.
    async function modalRequest(url, options = {}, as = 'json') {
        const response = await fetch(sameOriginUrl(url), {
            credentials: 'same-origin',
            ...options,
            headers: { 'X-Requested-With': 'XMLHttpRequest', ...(options.headers || {}) },
        });
        const isJson = (response.headers.get('content-type') || '').includes('application/json');
        const data = isJson ? await response.json() : await response.text();
        if (!response.ok) {
            throw { response: { status: response.status, data } };
        }
        return as === 'text' && typeof data !== 'string' ? JSON.stringify(data) : data;
    }

    async function loadModalContent(url, action = 'show') {
        openModalLoading();

        let html;
        try {
            html = await modalRequest(url, { headers: { 'Accept': 'text/html' } }, 'text');
        } catch (error) {
            const status = error.response?.status;
            const message = status === 419 || status === 401
                ? 'Your session has expired. Please refresh the page and log in again.'
                : (status ? `Unable to load content (error ${status}). Please refresh.` : 'Unable to load content. Check your connection and try again.');
            userModalContent.innerHTML = `<div class="modal-loading">${message}</div>`;
            console.error(error);
            return;
        }

        userModalContent.innerHTML = html;
        try {
            bindModalActions();
        } catch (error) {
            // The content is already shown; a binding problem should not replace it with an error.
            console.error(error);
        }
    }

    document.querySelectorAll('.action-btn[data-action="show"], .action-btn[data-action="edit"]').forEach(button => {
        button.addEventListener('click', function(event) {
            event.preventDefault();
            loadModalContent(button.href, button.dataset.action);
        });
    });

    userModalOverlay.addEventListener('click', function(event) {
        if (event.target === userModalOverlay) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && userModalOverlay.classList.contains('active')) {
            closeModal();
        }
    });
</script>
@endsection