@extends('layouts.admin')

@section('title', 'Console - MangroveMap')

@section('content')
@php
    $actionIcons = [
        \App\Services\AdminActions::DELETE_USER => 'bi-person-x',
        \App\Services\AdminActions::CHANGE_ROLE => 'bi-person-gear',
        \App\Services\AdminActions::DELETE_DELINEATION => 'bi-bounding-box',
        \App\Services\AdminActions::DELETE_DRONE_LAYER => 'bi-camera',
        \App\Services\AdminActions::ACTIVATE_MODEL => 'bi-power',
        \App\Services\AdminActions::DEACTIVATE_MODEL => 'bi-pause-circle',
        \App\Services\AdminActions::DELETE_MODEL => 'bi-robot',
    ];
    $statusBadges = [
        \App\Models\AdminActionRequest::APPROVED => 'success',
        \App\Models\AdminActionRequest::REJECTED => 'rejected',
        \App\Models\AdminActionRequest::CANCELLED => 'secondary',
    ];
    $tz = \App\Models\User::ACTIVITY_TIMEZONE;
    $failCount = $problems->where('state', 'fail')->count();
    $warnCount = $problems->where('state', 'warn')->count();
    $superCount = $team->where('user.role', \App\Models\User::ROLE_SUPER_ADMIN)->count();
    $adminCount = $team->count() - $superCount;
@endphp
<div id="console-section">
    <div class="console-hero">
        <div class="hero-content">
            <div class="hero-badge">
                <i class="bi bi-shield-lock-fill"></i>
                <span>Super Administrator</span>
            </div>
            <h1>System console</h1>
            <p>Decide what the administrators asked for, keep the system healthy and watch over the admin team.</p>
        </div>
    </div>

    <div class="grid cols-4">
        <a class="stat-card stat-link" href="{{ route('admin.approvals.index') }}">
            <div class="stat-label"><i class="bi bi-hourglass-split"></i> Waiting for you</div>
            <div class="stat-value {{ $pendingCount > 0 ? 'amber' : 'green' }}">{{ number_format($pendingCount) }}</div>
            <div class="stat-change">
                @if($oldestPending)
                    Oldest asked {{ $oldestPending->diffForHumans() }}
                @else
                    Nothing to decide
                @endif
            </div>
        </a>
        <a class="stat-card stat-link" href="{{ route('super-admin.system') }}">
            <div class="stat-label"><i class="bi bi-heart-pulse"></i> System health</div>
            <div class="stat-value {{ $failCount ? 'red' : ($warnCount ? 'amber' : 'green') }}">
                {{ $problems->isEmpty() ? 'All good' : $problems->count().' to check' }}
            </div>
            <div class="stat-change">{{ $failCount }} {{ Str::plural('problem', $failCount) }} · {{ $warnCount }} {{ Str::plural('warning', $warnCount) }}</div>
        </a>
        <div class="stat-card">
            <div class="stat-label"><i class="bi bi-person-badge"></i> Admin team</div>
            <div class="stat-value">{{ $team->count() }}</div>
            <div class="stat-change">{{ $superCount }} super {{ Str::plural('admin', $superCount) }} · {{ $adminCount }} {{ Str::plural('admin', $adminCount) }}</div>
        </div>
        <a class="stat-card stat-link" href="{{ route('admin.approvals.index') }}">
            <div class="stat-label"><i class="bi bi-check2-square"></i> Decided, last {{ $teamDays }} days</div>
            <div class="stat-value">{{ number_format($decided['approved'] + $decided['rejected']) }}</div>
            <div class="stat-change">{{ number_format($decided['approved']) }} approved · {{ number_format($decided['rejected']) }} rejected</div>
        </a>
    </div>

    @if($superCount === 1)
    <div class="console-note" role="note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span>You are the only super administrator. If you are away, admins' requests wait for you. Give a trusted admin the super admin role on <a href="{{ route('admin.users') }}">Users</a> to share the approvals.</span>
    </div>
    @endif

    <div class="console-grid">
        <div class="section">
            <div class="section-title"><i class="bi bi-shield-check"></i> Waiting for your decision
                @if($pendingCount > 0)<span class="badge pending">{{ $pendingCount }}</span>@endif
                <a href="{{ route('admin.approvals.index') }}" class="section-link">All approvals <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="request-list">
                @forelse($pending as $item)
                <article class="request-item">
                    <div class="request-icon"><i class="bi {{ $actionIcons[$item->action] ?? 'bi-shield' }}" aria-hidden="true"></i></div>
                    <div class="request-body">
                        <div class="request-summary">{{ $item->summary() }}</div>
                        <div class="muted">
                            Asked by {{ $item->requester?->name ?? 'a deleted admin' }} ·
                            <span title="{{ $item->created_at?->timezone($tz)->format('M j, Y g:i A') }}">{{ $item->created_at?->diffForHumans() }}</span>
                        </div>
                    </div>
                    <div class="request-actions">
                        <form method="POST" action="{{ route('admin.approvals.reject', $item) }}"
                            data-confirm="Reject this request?" data-confirm-message="{{ $item->summary() }}. Nothing is changed and {{ $item->requester?->name ?? 'the requester' }} is notified. To add a note, reject it from Approvals."
                            data-confirm-label="Reject" data-busy-label="Rejecting...">
                            @csrf
                            <input type="hidden" name="return_to" value="console">
                            <button type="submit" class="btn-secondary"><i class="bi bi-x-lg"></i> Reject</button>
                        </form>
                        <form method="POST" action="{{ route('admin.approvals.approve', $item) }}"
                            data-confirm="Approve and run it now?" data-confirm-message="{{ $item->summary() }}.{{ str_ends_with($item->action, '.delete') ? ' This cannot be undone.' : '' }}"
                            data-confirm-label="Approve" @if(str_ends_with($item->action, '.delete')) data-confirm-tone="danger" @endif data-busy-label="Approving...">
                            @csrf
                            <input type="hidden" name="return_to" value="console">
                            <button type="submit" class="btn-primary"><i class="bi bi-check-lg"></i> Approve</button>
                        </form>
                    </div>
                </article>
                @empty
                <div class="empty-state"><i class="bi bi-check2-circle" aria-hidden="true"></i> Nothing is waiting for approval.</div>
                @endforelse
                @if($pendingCount > $pending->count())
                <a href="{{ route('admin.approvals.index') }}" class="more-link">{{ $pendingCount - $pending->count() }} more on Approvals <i class="bi bi-arrow-right"></i></a>
                @endif
            </div>
        </div>

        <div class="section">
            <div class="section-title"><i class="bi bi-heart-pulse"></i> System health
                <a href="{{ route('super-admin.system') }}" class="section-link">System Status <i class="bi bi-arrow-right"></i></a>
            </div>
            @if($problems->isEmpty())
                <div class="empty-state"><i class="bi bi-check-circle" aria-hidden="true"></i> Every check passed: queues, GDAL, the AI models, notifications and disk.</div>
            @else
            <ul class="health-list">
                @foreach($problems as $check)
                <li class="health-row is-{{ $check['state'] }}">
                    <i class="bi {{ $check['state'] === 'fail' ? 'bi-x-circle-fill' : 'bi-exclamation-triangle-fill' }} health-icon" aria-hidden="true"></i>
                    <div class="health-main">
                        <div class="health-label">{{ $check['label'] }} <span class="muted">· {{ $check['group'] }}</span></div>
                        <div class="health-value"><span class="visually-hidden">{{ $check['state'] === 'fail' ? 'Problem' : 'Check' }}:</span> {{ $check['value'] }}</div>
                    </div>
                </li>
                @endforeach
            </ul>
            @endif
        </div>
    </div>

    <div class="section">
        <div class="section-title"><i class="bi bi-person-badge"></i> Admin team
            <span class="section-note">last {{ $teamDays }} days</span>
            <a href="{{ route('admin.users') }}" class="section-link">Manage accounts <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="table-container">
            <table class="table team-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Waiting</th>
                        <th>Requests</th>
                        <th>Decisions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($team as $member)
                    <tr>
                        <td data-label="Name">
                            <a href="{{ route('admin.users.show', $member['user']) }}" class="user-link">{{ $member['user']->name }}</a>
                            @if((int) $member['user']->id === (int) auth()->id())<span class="muted">(you)</span>@endif
                            <div class="muted"><!--email_off-->{{ $member['user']->email }}<!--/email_off--></div>
                        </td>
                        <td data-label="Role">
                            <span class="badge {{ $member['user']->isSuperAdmin() ? 'super' : 'secondary' }}">{{ $member['user']->roleLabel() }}</span>
                        </td>
                        <td data-label="Status">
                            <span class="presence {{ $member['online'] ? 'is-online' : '' }}">{{ $member['status'] }}</span>
                        </td>
                        <td data-label="Waiting">{{ $member['user']->isSuperAdmin() ? '—' : $member['pending'] }}</td>
                        <td data-label="Requests">{{ $member['user']->isSuperAdmin() ? '—' : $member['requested'] }}</td>
                        <td data-label="Decisions">{{ $member['user']->isSuperAdmin() ? $member['decided'] : '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="console-grid">
        <div class="section">
            <div class="section-title"><i class="bi bi-clock-history"></i> Recent decisions
                <a href="{{ route('admin.approvals.index') }}" class="section-link">History <i class="bi bi-arrow-right"></i></a>
            </div>
            @forelse($history as $item)
            <div class="feed-row">
                <span class="badge {{ $statusBadges[$item->status] ?? 'secondary' }}">{{ $item->statusLabel() }}</span>
                <div class="feed-main">
                    <div class="feed-text">{{ $item->summary() }}</div>
                    <div class="muted">
                        {{ $item->requester?->name ?? 'Deleted admin' }}
                        @if($item->decider) → {{ $item->decider->name }}@endif
                        · <span title="{{ $item->decided_at?->timezone($tz)->format('M j, Y g:i A') }}">{{ $item->decided_at?->diffForHumans() ?? '—' }}</span>
                    </div>
                </div>
            </div>
            @empty
            <div class="empty-state"><i class="bi bi-inbox" aria-hidden="true"></i> No decisions yet.</div>
            @endforelse
        </div>

        <div class="section">
            <div class="section-title"><i class="bi bi-journal-text"></i> What admins did
                <a href="{{ route('admin.activity-logs.index') }}" class="section-link">Activity Logs <i class="bi bi-arrow-right"></i></a>
            </div>
            @forelse($adminActivity as $activity)
            <a class="feed-row feed-link" href="{{ route('admin.activity-logs.show', $activity) }}">
                <i class="bi bi-dot feed-dot" aria-hidden="true"></i>
                <div class="feed-main">
                    <div class="feed-text">{{ $activity->activity }}</div>
                    <div class="muted">{{ $activity->user?->name ?? 'Deleted account' }} · <span title="{{ $activity->created_at?->timezone($tz)->format('M j, Y g:i A') }}">{{ $activity->created_at?->diffForHumans() }}</span></div>
                </div>
            </a>
            @empty
            <div class="empty-state"><i class="bi bi-inbox" aria-hidden="true"></i> No admin activity logged yet.</div>
            @endforelse
        </div>
    </div>

    <div class="section">
        <div class="section-title"><i class="bi bi-speedometer2"></i> Platform at a glance
        </div>
        <div class="glance-grid">
            <a class="glance" href="{{ route('admin.users') }}">
                <span class="glance-value">{{ number_format($platform['users']) }}</span>
                <span class="glance-label">Users</span>
            </a>
            <a class="glance" href="{{ route('admin.map-layers.index', ['status' => 'published']) }}">
                <span class="glance-value">{{ number_format($platform['approvedHectares'], $platform['approvedHectares'] < 100 ? 2 : 1) }} <small>ha</small></span>
                <span class="glance-label">Mangroves mapped</span>
            </a>
            <a class="glance" href="{{ route('admin.map-layers.index', ['status' => 'pending']) }}">
                <span class="glance-value">{{ number_format($platform['pendingDelineations']) }}</span>
                <span class="glance-label">Waiting for experts</span>
            </a>
            <a class="glance {{ $platform['droneFailed'] ? 'is-alert' : '' }}" href="{{ route('admin.map-layers.index', ['tab' => 'imagery', 'status' => 'failed']) }}">
                <span class="glance-value">{{ number_format($platform['droneFailed']) }}</span>
                <span class="glance-label">Failed drone surveys</span>
            </a>
            <a class="glance" href="{{ route('admin.users') }}">
                <span class="glance-value">{{ number_format($platform['expertApplications']) }}</span>
                <span class="glance-label">Expert applications</span>
            </a>
            <a class="glance" href="{{ route('admin.feedback.index') }}">
                <span class="glance-value">{{ number_format($platform['newFeedback']) }}</span>
                <span class="glance-label">New feedback</span>
            </a>
        </div>
    </div>
</div>
@endsection

@section('styles')
@include('admin.partials.activity-log-styles')
<style>
    .console-hero {
        background: linear-gradient(135deg, #152a33 0%, #1b382b 60%, #165337 100%);
        border-radius: 16px;
        padding: 28px 34px;
        margin-bottom: 24px;
        color: #fff;
        position: relative;
        overflow: hidden;
        box-shadow: 0 8px 24px rgba(22, 83, 55, 0.15);
    }

    .console-hero .hero-content h1 {
        font-size: 26px;
        font-weight: 800;
        margin: 0 0 6px;
        letter-spacing: -0.5px;
        color: #fff;
    }

    .console-hero .hero-content p {
        font-size: 14px;
        color: #b8d9c6;
        max-width: 640px;
        line-height: 1.5;
        margin: 0;
    }

    .console-hero .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: rgba(255, 255, 255, 0.15);
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        margin-bottom: 12px;
        color: #a3e6be;
    }

    .hero-link {
        color: #a3e6be;
        font-weight: 700;
    }

    .stat-link {
        text-decoration: none;
        color: inherit;
    }

    .stat-link:hover {
        border-color: #1e9e62;
    }

    .stat-value.amber {
        color: var(--fg-c07a00, #c07a00);
    }

    .console-note {
        display: flex;
        gap: 10px;
        align-items: flex-start;
        margin: -8px 0 24px;
        padding: 12px 16px;
        border-radius: 12px;
        background: var(--bg-edf7f2, #edf7f2);
        color: var(--fg-3a5a3a, #3a5a3a);
        font-size: 13px;
        line-height: 1.5;
    }

    .console-note i {
        color: var(--fg-1e9e62, #1e9e62);
        margin-top: 1px;
    }

    .console-note a {
        color: var(--fg-1e9e62, #1e9e62);
        font-weight: 700;
    }

    .console-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
        margin-bottom: 24px;
    }

    .console-grid > .section {
        margin-bottom: 0;
    }

    .section-title {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .section-link {
        margin-left: auto;
        color: var(--fg-1e9e62, #1e9e62);
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
    }

    .section-note {
        color: var(--fg-6a8a6a, #6a8a6a);
        font-size: 12px;
        font-weight: 600;
    }

    .request-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .request-item {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
        padding: 12px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 12px;
    }

    .request-icon {
        flex: 0 0 34px;
        height: 34px;
        border-radius: 10px;
        display: grid;
        place-items: center;
        background: var(--bg-fff4dc, #fff4dc);
        color: var(--fg-c07a00, #c07a00);
    }

    .request-body {
        flex: 1 1 200px;
        min-width: 0;
    }

    .request-summary {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-size: 13px;
        font-weight: 700;
        overflow-wrap: anywhere;
    }

    .request-actions {
        display: flex;
        gap: 8px;
        flex-shrink: 0;
        margin-left: auto;
    }

    .request-actions form {
        margin: 0;
    }

    .more-link {
        color: var(--fg-1e9e62, #1e9e62);
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
    }

    .empty-state {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 14px 4px;
        color: var(--fg-5a7a5a, #5a7a5a);
        font-size: 13px;
    }

    .empty-state i {
        color: var(--fg-16a34a, #16a34a);
    }

    .health-list {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .health-row {
        display: flex;
        gap: 10px;
        padding: 10px 2px;
        border-bottom: 1px solid var(--bd-eef2ee, #eef2ee);
    }

    .health-row:last-child {
        border-bottom: 0;
    }

    .health-icon {
        margin-top: 2px;
    }

    .health-row.is-warn .health-icon {
        color: var(--fg-c07a00, #c07a00);
    }

    .health-row.is-fail .health-icon {
        color: var(--fg-d04030, #d04030);
    }

    .health-main {
        min-width: 0;
    }

    .health-label {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-size: 13px;
        font-weight: 700;
    }

    .health-value {
        color: var(--fg-3a5a3a, #3a5a3a);
        font-size: 12px;
        overflow-wrap: anywhere;
    }

    .health-row.is-fail .health-value {
        color: var(--fg-d04030, #d04030);
    }

    .user-link {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-weight: 700;
        text-decoration: none;
    }

    .user-link:hover {
        color: var(--fg-1e9e62, #1e9e62);
    }

    .badge.super {
        background: var(--bg-e3f1ff, #e3f1ff);
        color: var(--fg-1d5fa8, #1d5fa8);
    }

    .badge.secondary {
        background: var(--bg-f5f7f6, #f5f7f6);
        color: var(--fg-5a7a5a, #5a7a5a);
    }

    .presence {
        color: var(--fg-5a7a5a, #5a7a5a);
        font-size: 12px;
    }

    .presence.is-online {
        color: var(--fg-16a34a, #16a34a);
        font-weight: 700;
    }

    .feed-row {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 10px 2px;
        border-bottom: 1px solid var(--bd-eef2ee, #eef2ee);
        color: inherit;
        text-decoration: none;
    }

    .feed-row:last-child {
        border-bottom: 0;
    }

    .feed-link:hover .feed-text {
        color: var(--fg-1e9e62, #1e9e62);
    }

    .feed-dot {
        color: var(--fg-1e9e62, #1e9e62);
        font-size: 18px;
        line-height: 1;
    }

    .feed-main {
        flex: 1;
        min-width: 0;
    }

    .feed-text {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-size: 13px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .glance-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 12px;
    }

    .glance {
        display: flex;
        flex-direction: column;
        gap: 2px;
        padding: 12px 14px;
        border-radius: 12px;
        background: var(--bg-f5f7f6, #f5f7f6);
        text-decoration: none;
        color: inherit;
    }

    .glance:hover {
        background: var(--bg-edf7f2, #edf7f2);
    }

    .glance-value {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-size: 20px;
        font-weight: 800;
    }

    .glance-value small {
        font-size: 12px;
        font-weight: 700;
        color: var(--fg-5a7a5a, #5a7a5a);
    }

    .glance.is-alert .glance-value {
        color: var(--fg-d04030, #d04030);
    }

    .glance-label {
        color: var(--fg-5a7a5a, #5a7a5a);
        font-size: 12px;
        font-weight: 600;
    }

    .visually-hidden {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }

    /* Small desktop screens (about 1280 px and below, minus the sidebar): one column of cards and
       three figures per row, so nothing is squeezed. */
    @media (max-width: 1280px) {
        .glance-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1200px) {
        .console-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 1024px) {
        .team-table th,
        .team-table td {
            padding: 10px 12px;
        }
    }

    @media (max-width: 720px) {
        .console-hero {
            padding: 22px 20px;
        }

        .console-hero .hero-content h1 {
            font-size: 21px;
        }

        .request-item {
            flex-wrap: wrap;
        }

        .request-actions {
            width: 100%;
            justify-content: flex-end;
        }

        .glance-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .team-table thead {
            display: none;
        }

        .team-table tr {
            display: block;
            padding: 10px 0;
            border-bottom: 1px solid var(--bd-eef2ee, #eef2ee);
        }

        .team-table td {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            border: 0;
            padding: 4px 0;
        }

        .team-table td::before {
            content: attr(data-label);
            color: var(--fg-6a8a6a, #6a8a6a);
            font-size: 12px;
            font-weight: 700;
        }

        .team-table td[data-label="Name"] {
            display: block;
        }

        .team-table td[data-label="Name"]::before {
            content: none;
        }
    }
</style>
@endsection

@section('scripts')
@include('partials.flash-toast')
@endsection
