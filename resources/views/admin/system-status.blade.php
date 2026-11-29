@extends('layouts.admin')

@section('title', 'System Status - MangroveMap')

@section('content')
@php
    $stateIcons = [
        'ok' => 'bi-check-circle-fill',
        'warn' => 'bi-exclamation-triangle-fill',
        'fail' => 'bi-x-circle-fill',
        'info' => 'bi-info-circle-fill',
    ];
    $stateLabels = ['ok' => 'OK', 'warn' => 'Check', 'fail' => 'Problem', 'info' => 'Info'];
    $problems = collect($groups)->flatten(1)->whereIn('state', ['fail', 'warn']);
@endphp
<div id="system-section">
    <div class="page-header-row">
        <div>
            <div class="page-title">System Status</div>
            <p class="page-intro">What MangroveMap needs outside the app itself, checked
                <span title="{{ $checkedAt->timezone(\App\Models\User::ACTIVITY_TIMEZONE)->format('M j, Y g:i:s A') }}">just now</span>.
                Secrets are never shown here, only whether they are set.</p>
        </div>
        <a href="{{ route('super-admin.system') }}" class="btn-secondary"><i class="bi bi-arrow-clockwise"></i> Check again</a>
    </div>

    <div class="grid cols-4">
        <div class="stat-card">
            <div class="stat-label">Overall</div>
            <div class="stat-value {{ $problems->isEmpty() ? 'green' : '' }}">{{ $problems->isEmpty() ? 'All good' : $problems->count().' to check' }}</div>
            <div class="stat-change">{{ $problems->where('state', 'fail')->count() }} problems, {{ $problems->where('state', 'warn')->count() }} warnings</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Super Administrators</div>
            <div class="stat-value">{{ $accounts['super_admins'] }}</div>
            <div class="stat-change">Approve admins' decisions</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Administrators</div>
            <div class="stat-value">{{ $accounts['admins'] }}</div>
            <div class="stat-change">Their deletions need approval</div>
        </div>
        <a class="stat-card stat-link" href="{{ route('admin.approvals.index') }}">
            <div class="stat-label">Waiting for Approval</div>
            <div class="stat-value">{{ $accounts['pending_requests'] }}</div>
            <div class="stat-change">Open Approvals →</div>
        </a>
    </div>

    @foreach($groups as $title => $checks)
    <div class="section">
        <div class="section-title">{{ $title }}</div>
        <ul class="check-list">
            @foreach($checks as $check)
            <li class="check-row is-{{ $check['state'] }}">
                <i class="bi {{ $stateIcons[$check['state']] }} check-icon" aria-hidden="true"></i>
                <div class="check-main">
                    <div class="check-label">{{ $check['label'] }}</div>
                    @if($check['note'] !== '')
                    <div class="check-note">{{ $check['note'] }}</div>
                    @endif
                </div>
                <div class="check-value">
                    <span class="visually-hidden">{{ $stateLabels[$check['state']] }}:</span>
                    {{ $check['value'] }}
                </div>
            </li>
            @endforeach
        </ul>
    </div>
    @endforeach

    @if($failedJobs->isNotEmpty())
    <div class="section">
        <div class="section-title"><i class="bi bi-bug"></i> Latest failed jobs</div>
        <ul class="check-list">
            @foreach($failedJobs as $job)
            <li class="check-row is-warn">
                <i class="bi bi-x-octagon check-icon" aria-hidden="true"></i>
                <div class="check-main">
                    <div class="check-label">{{ $job['job'] }} <span class="muted">on {{ $job['queue'] }}</span></div>
                    <div class="check-note mono">{{ $job['error'] }}</div>
                </div>
                <div class="check-value">{{ $job['failed_at']->diffForHumans() }}</div>
            </li>
            @endforeach
        </ul>
    </div>
    @endif
</div>
@endsection

@section('styles')
@include('admin.partials.activity-log-styles')
<style>
    .page-header-row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
    }

    .page-intro {
        margin: -6px 0 18px;
        max-width: 720px;
        color: var(--fg-5a7a5a, #5a7a5a);
        font-size: 13px;
        line-height: 1.55;
    }

    .stat-link {
        text-decoration: none;
        color: inherit;
    }

    .stat-link:hover {
        border-color: #1e9e62;
    }

    .check-list {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .check-row {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 12px 4px;
        border-bottom: 1px solid var(--bd-eef2ee, #eef2ee);
    }

    .check-row:last-child {
        border-bottom: 0;
    }

    .check-icon {
        margin-top: 2px;
        font-size: 16px;
    }

    .check-row.is-ok .check-icon {
        color: var(--fg-16a34a, #16a34a);
    }

    .check-row.is-warn .check-icon {
        color: var(--fg-c07a00, #c07a00);
    }

    .check-row.is-fail .check-icon {
        color: var(--fg-d04030, #d04030);
    }

    .check-row.is-info .check-icon {
        color: var(--fg-6a8a6a, #6a8a6a);
    }

    .check-main {
        flex: 1;
        min-width: 0;
    }

    .check-label {
        color: var(--fg-1a2e1a, #1a2e1a);
        font-size: 13px;
        font-weight: 700;
    }

    .check-note {
        margin-top: 2px;
        color: var(--fg-6a8a6a, #6a8a6a);
        font-size: 12px;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .check-note.mono {
        font-family: Consolas, 'Courier New', monospace;
    }

    .check-value {
        flex: 0 1 auto;
        max-width: 45%;
        text-align: right;
        color: var(--fg-3a5a3a, #3a5a3a);
        font-size: 13px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .check-row.is-fail .check-value {
        color: var(--fg-d04030, #d04030);
    }

    .visually-hidden {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }

    @media (max-width: 720px) {
        .check-row {
            flex-wrap: wrap;
        }

        .check-value {
            max-width: none;
            width: 100%;
            padding-left: 28px;
            text-align: left;
        }
    }
</style>
@endsection
