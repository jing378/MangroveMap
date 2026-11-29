@extends('layouts.admin')

@section('title', 'Approvals - MangroveMap')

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
@endphp
<div id="approvals-section">
    <div class="page-title">Approvals</div>
    <p class="page-intro">
        @if($isSuperAdmin)
            Regular administrators' deletions, role changes and AI model changes wait here until you approve them. Approving runs the change at once; rejecting leaves everything as it is. The requester is notified either way.
        @else
            Deleting users, changing roles, deleting map records and AI model changes are sent to a super administrator. Nothing changes until one approves; you are notified of the decision.
        @endif
    </p>

    @unless($hasSuperAdmin)
    <div class="approvals-alert" role="alert">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <div>
            <strong>There is no super administrator yet.</strong>
            Requests wait until one is set up. On the server, run
            <code>php artisan users:make-super-admin &lt;email&gt;</code>.
        </div>
    </div>
    @endunless

    <div class="section">
        <div class="section-title">
            <i class="bi bi-hourglass-split"></i>
            {{ $isSuperAdmin ? 'Waiting for your decision' : 'Your requests waiting for approval' }}
            <span class="count-chip">{{ $pending->count() }}</span>
        </div>

        <div class="request-list">
            @forelse($pending as $item)
            <article class="request-item">
                <div class="request-icon"><i class="bi {{ $actionIcons[$item->action] ?? 'bi-shield' }}" aria-hidden="true"></i></div>
                <div class="request-body">
                    <div class="request-summary">{{ $item->summary() }}</div>
                    <div class="muted">
                        @if($isSuperAdmin)
                        Asked by {{ $item->requester?->name ?? 'a deleted admin' }} ·
                        @endif
                        <span title="{{ $item->created_at?->timezone(\App\Models\User::ACTIVITY_TIMEZONE)->format('M j, Y g:i A') }}">{{ $item->created_at?->diffForHumans() }}</span>
                    </div>
                </div>
                <div class="request-actions">
                    @if($isSuperAdmin)
                    <form method="POST" action="{{ route('admin.approvals.reject', $item) }}" class="reject-form"
                        data-confirm="Reject this request?" data-confirm-message="{{ $item->summary() }}. Nothing is changed, and {{ $item->requester?->name ?? 'the requester' }} is notified with your note."
                        data-confirm-label="Reject" data-busy-label="Rejecting...">
                        @csrf
                        <input type="text" name="note" maxlength="1000" class="note-input" placeholder="Note to the requester (optional)" aria-label="Note to the requester (optional)">
                        <button type="submit" class="btn-secondary"><i class="bi bi-x-lg"></i> Reject</button>
                    </form>
                    <form method="POST" action="{{ route('admin.approvals.approve', $item) }}"
                        data-confirm="Approve and run it now?" data-confirm-message="{{ $item->summary() }}.{{ str_ends_with($item->action, '.delete') ? ' This cannot be undone.' : '' }}"
                        data-confirm-label="Approve" @if(str_ends_with($item->action, '.delete')) data-confirm-tone="danger" @endif data-busy-label="Approving...">
                        @csrf
                        <button type="submit" class="btn-primary"><i class="bi bi-check-lg"></i> Approve</button>
                    </form>
                    @elseif((int) $item->requested_by === (int) auth()->id())
                    <form method="POST" action="{{ route('admin.approvals.cancel', $item) }}"
                        data-confirm="Withdraw this request?" data-confirm-message="{{ $item->summary() }}. Nothing will be changed."
                        data-confirm-label="Withdraw" data-busy-label="Withdrawing...">
                        @csrf
                        <button type="submit" class="btn-secondary"><i class="bi bi-arrow-counterclockwise"></i> Withdraw</button>
                    </form>
                    @endif
                </div>
            </article>
            @empty
            <div class="empty-row"><i class="bi bi-check2-circle"></i> Nothing is waiting for approval.</div>
            @endforelse
        </div>
    </div>

    <div class="section">
        <div class="section-title"><i class="bi bi-clock-history"></i> {{ $isSuperAdmin ? 'Decided requests' : 'Your earlier requests' }}</div>

        <form method="GET" action="{{ route('admin.approvals.index') }}" class="filter-bar">
            <select name="status" class="filter-select" aria-label="Status" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                <option value="">All decisions</option>
                @foreach(\App\Models\AdminActionRequest::STATUSES as $value => $label)
                @continue($value === \App\Models\AdminActionRequest::PENDING)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-secondary">Filter</button></noscript>
        </form>

        <div class="table-wrap">
            <table class="table history-table">
                <thead>
                    <tr>
                        <th>Request</th>
                        @if($isSuperAdmin)<th>Asked by</th>@endif
                        <th>Decision</th>
                        <th>Decided by</th>
                        <th>When</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($history as $item)
                    <tr>
                        <td data-label="Request">
                            <div class="request-summary small">{{ $item->summary() }}</div>
                            @if($item->decision_note)
                            <div class="muted">“{{ $item->decision_note }}”</div>
                            @endif
                        </td>
                        @if($isSuperAdmin)<td data-label="Asked by">{{ $item->requester?->name ?? 'Deleted admin' }}</td>@endif
                        <td data-label="Decision"><span class="badge {{ $statusBadges[$item->status] ?? 'secondary' }}">{{ $item->statusLabel() }}</span></td>
                        <td data-label="Decided by">{{ $item->decider?->name ?? '—' }}</td>
                        <td data-label="When" title="{{ $item->decided_at?->timezone(\App\Models\User::ACTIVITY_TIMEZONE)->format('M j, Y g:i A') }}">{{ $item->decided_at?->diffForHumans() ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $isSuperAdmin ? 5 : 4 }}" class="empty-row">No decided requests yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($history->hasPages())
        <div class="pagination">
            @if($history->onFirstPage())
            <span class="pagination-btn disabled">← Previous</span>
            @else
            <a class="pagination-btn" href="{{ $history->previousPageUrl() }}">← Previous</a>
            @endif
            <div class="pagination-info">Page {{ $history->currentPage() }} of {{ $history->lastPage() }}</div>
            @if($history->hasMorePages())
            <a class="pagination-btn" href="{{ $history->nextPageUrl() }}">Next →</a>
            @else
            <span class="pagination-btn disabled">Next →</span>
            @endif
        </div>
        @endif
    </div>
</div>
@endsection

@section('styles')
@include('admin.partials.activity-log-styles')
<style>
    .page-intro {
        margin: -6px 0 18px;
        max-width: 760px;
        color: var(--fg-5a7a5a, #5a7a5a);
        font-size: 13px;
        line-height: 1.55;
    }

    .approvals-alert {
        display: flex;
        gap: 10px;
        align-items: flex-start;
        margin-bottom: 18px;
        padding: 12px 14px;
        border-radius: 10px;
        background: var(--bg-fff7e6, #fff7e6);
        border: 1px solid var(--bd-f1d39a, #f1d39a);
        color: var(--fg-7a4a00, #7a4a00);
        font-size: 13px;
        line-height: 1.5;
    }

    .approvals-alert code {
        padding: 1px 6px;
        border-radius: 4px;
        background: var(--bg-ffffff, #ffffff);
        font-size: 12px;
    }

    .count-chip {
        margin-left: 6px;
        padding: 1px 8px;
        border-radius: 999px;
        background: var(--bg-edf7f2, #edf7f2);
        color: var(--fg-1e9e62, #1e9e62);
        font-size: 12px;
        font-weight: 700;
    }

    .request-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .request-item {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 14px 16px;
        border: 1px solid var(--bd-f0dbb4, #f0dbb4);
        border-radius: 10px;
        background: var(--bg-fffcf5, #fffcf5);
        flex-wrap: wrap;
    }

    .request-icon {
        width: 38px;
        height: 38px;
        flex: 0 0 38px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        background: var(--bg-fff7e6, #fff7e6);
        color: var(--fg-9a5b00, #9a5b00);
        font-size: 17px;
    }

    .request-body {
        flex: 1 1 260px;
        min-width: 0;
    }

    .request-summary {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-size: 14px;
        font-weight: 700;
        overflow-wrap: anywhere;
    }

    .request-summary.small {
        font-size: 13px;
    }

    .request-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-left: auto;
    }

    .request-actions form {
        margin: 0;
    }

    .reject-form {
        display: flex;
        gap: 8px;
        align-items: center;
    }

    .note-input,
    .filter-select {
        padding: 9px 12px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 8px;
        font-family: 'Manrope', sans-serif;
        font-size: 12px;
        background: var(--bg-ffffff, #ffffff);
        color: var(--fg-3a5a3a, #3a5a3a);
    }

    .note-input {
        width: 230px;
    }

    .note-input:focus,
    .filter-select:focus {
        outline: none;
        border-color: #1e9e62;
        box-shadow: 0 0 0 3px rgba(30, 158, 98, 0.1);
    }

    .filter-bar {
        display: flex;
        gap: 10px;
        margin-bottom: 14px;
    }

    .table-wrap {
        overflow-x: auto;
    }

    .history-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .history-table th {
        text-align: left;
        padding: 10px 12px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--fg-6a8a6a, #6a8a6a);
        border-bottom: 1px solid var(--bd-e0e8e0, #e0e8e0);
    }

    .history-table td {
        padding: 12px;
        border-bottom: 1px solid var(--bd-eef2ee, #eef2ee);
        color: var(--fg-3a5a3a, #3a5a3a);
        vertical-align: top;
    }

    .badge.secondary {
        background: var(--bg-f5f7f6, #f5f7f6);
        color: var(--fg-6a8a6a, #6a8a6a);
        border-color: var(--bd-e0e8e0, #e0e8e0);
    }

    .empty-row {
        text-align: center;
        padding: 28px 16px;
        color: #7a9a7a;
        font-size: 13px;
    }

    .pagination {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 16px;
        margin-top: 18px;
    }

    .pagination-btn {
        padding: 8px 16px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        background: var(--bg-ffffff, #ffffff);
        border-radius: 8px;
        font-size: 12px;
        font-weight: 600;
        color: var(--fg-3a5a3a, #3a5a3a);
        text-decoration: none;
    }

    .pagination-btn.disabled {
        opacity: 0.5;
    }

    .pagination-info {
        font-size: 12px;
        color: var(--fg-6a8a6a, #6a8a6a);
    }

    @media (max-width: 720px) {
        .request-actions,
        .reject-form {
            width: 100%;
            margin-left: 0;
        }

        .reject-form {
            flex-wrap: wrap;
        }

        .note-input {
            flex: 1 1 100%;
            width: auto;
        }

        .history-table thead {
            display: none;
        }

        .history-table tr {
            display: block;
            padding: 10px 0;
            border-bottom: 1px solid var(--bd-eef2ee, #eef2ee);
        }

        .history-table td {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 4px 0;
            border: 0;
        }

        .history-table td::before {
            content: attr(data-label);
            font-weight: 700;
            color: var(--fg-6a8a6a, #6a8a6a);
            flex: 0 0 90px;
        }

        .history-table td.empty-row::before {
            content: none;
        }
    }
</style>
@endsection

@section('scripts')
@include('partials.flash-toast')
@endsection
