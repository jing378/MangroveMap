@php
$currentUser = auth()->user();
$layoutToUse = 'layouts.enduser';
if ($currentUser && $currentUser->isAdmin()) {
    $layoutToUse = 'layouts.admin';
}
@endphp

@extends($layoutToUse)

@section('title', 'Notifications - MangroveMap')

@section('styles')
<style>
    .notifications-page {
        max-width: 800px;
        margin: 0 auto;
    }

    .main-content {
        flex: 1;
    }

    .content {
        padding: 28px 32px;
    }

    @media (max-width: 768px) {
        .content {
            padding: 20px 16px;
        }
    }

    .notifications-header {
        margin-bottom: 24px;
    }

    /* Title and "Mark all as read" on one line, centred on each other. */
    .notifications-title-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px 16px;
        flex-wrap: wrap;
    }

    .notifications-title-row h1 {
        margin: 0;
    }

    .mark-all-read-form {
        margin: 0;
    }

    .notifications-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .mark-all-read-btn.delete-all-btn {
        color: var(--fg-d04030, #d04030);
        border-color: var(--bd-e8b8b0, #e8b8b0);
    }

    .mark-all-read-btn.delete-all-btn:hover {
        background: var(--bg-fef2f2, #fef2f2);
        border-color: #d04030;
    }

    .notifications-header h1 {
        font-size: 24px;
        font-weight: 800;
        color: var(--fg-1a2e1a, #1a2e1a);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .notifications-description {
        margin: 4px 0 0;
        font-size: 14px;
        color: var(--fg-6b8a78, #6b8a78);
    }

    .notifications-header h1 i {
        color: var(--fg-1e9e62, #1e9e62);
    }

    .mark-all-read-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        border: 1px solid var(--bd-c8e6d4, #c8e6d4);
        border-radius: 8px;
        background: var(--bg-ffffff, #fff);
        color: var(--fg-1e9e62, #1e9e62);
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        font-family: inherit;
        transition: all 0.15s;
    }

    .mark-all-read-btn:hover {
        background: var(--bg-edf7f2, #edf7f2);
        border-color: #1e9e62;
    }

    .back-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 8px;
        background: var(--bg-ffffff, #fff);
        color: var(--fg-4b5f56, #4b5f56);
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        font-family: inherit;
        text-decoration: none;
        transition: all 0.15s;
    }

    .back-btn:hover {
        background: var(--bg-f8fcfa, #f8fcfa);
        border-color: #1e9e62;
        color: var(--fg-1e9e62, #1e9e62);
    }

    .unread-banner {
        background: var(--bg-edf7f2, #edf7f2);
        border: 1px solid var(--bd-c8e6d4, #c8e6d4);
        color: var(--fg-1a5c3a, #1a5c3a);
        padding: 12px 16px;
        border-radius: 10px;
        margin-bottom: 20px;
        font-size: 13px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* The whole card opens the notification (stretched link on the title); delete is a small icon button. */
    .notification-card {
        position: relative;
        background: var(--bg-ffffff, #fff);
        border: 1px solid var(--bd-e0e8e0, #e0e8e0);
        border-radius: 12px;
        padding: 16px;
        margin-bottom: 12px;
        display: flex;
        gap: 14px;
        align-items: flex-start;
        transition: border-color 0.15s, background 0.15s, box-shadow 0.15s;
    }

    .notification-card.unread {
        border-color: var(--bd-cfe9da, #cfe9da);
        background: var(--bg-f8fcfa, #f8fcfa);
    }

    .notification-card.is-link:hover {
        border-color: #1e9e62;
        box-shadow: 0 2px 10px var(--bd-e0e8e0, #e0e8e0);
    }

    .notification-card.is-link:has(.notification-card-link:focus-visible) {
        outline: 2px solid #1e9e62;
        outline-offset: 2px;
    }

    /* Unread: a dot before the title (no coloured edge). */
    .notification-card.unread .notification-card-title::before {
        content: '';
        display: inline-block;
        width: 8px;
        height: 8px;
        margin: 0 8px 2px 0;
        border-radius: 50%;
        background: #1e9e62;
        vertical-align: middle;
    }

    .notification-card-icon {
        width: 40px;
        height: 40px;
        border-radius: 8px;
        background: var(--bg-edf7f2, #edf7f2);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 18px;
    }

    .notification-card-body {
        flex: 1;
        min-width: 0;
    }

    .notification-card-title {
        font-size: 15px;
        font-weight: 700;
        color: var(--fg-1a2e1a, #1a2e1a);
        margin-bottom: 4px;
    }

    .notification-card.unread .notification-card-title {
        color: var(--fg-0d4a2d, #0d4a2d);
    }

    .notification-card-link {
        color: inherit;
        text-decoration: none;
        outline: none;
    }

    .notification-card-link::after {
        content: '';
        position: absolute;
        inset: 0;
        border-radius: 12px;
    }

    .notification-card-message {
        font-size: 13px;
        color: var(--fg-4b5f56, #4b5f56);
        line-height: 1.5;
        margin-bottom: 8px;
    }

    .notification-card-detail {
        font-size: 12px;
        color: var(--fg-4b5f56, #4b5f56);
        margin: 2px 0 6px;
    }

    .notification-contact {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px 12px;
    }

    /* Above the card's stretched link, so they still open the mail/phone app. */
    .notification-contact a {
        position: relative;
        z-index: 1;
        color: var(--fg-1e7a4c, #1e7a4c);
        text-decoration: none;
        overflow-wrap: anywhere;
    }

    .notification-contact a:hover {
        text-decoration: underline;
    }

    .notification-contact .bi {
        margin-right: 3px;
    }

    .notification-card-meta {
        font-size: 12px;
        color: var(--fg-5b6b62, #5b6b62);
    }

    .notification-card-actions {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-shrink: 0;
    }

    .notification-card-actions form {
        margin: 0;
    }

    /* "View" / "Review": a label only; the card's link takes the click. */
    .notification-card-cta {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 8px;
        border: 1px solid var(--bd-c8e6d4, #c8e6d4);
        background: var(--bg-ffffff, #fff);
        color: var(--fg-1e9e62, #1e9e62);
        font-size: 13px;
        font-weight: 700;
        white-space: nowrap;
        transition: background 0.15s, border-color 0.15s;
    }

    .notification-card.is-link:hover .notification-card-cta {
        background: var(--bg-edf7f2, #edf7f2);
        border-color: #1e9e62;
    }

    .card-icon-btn {
        position: relative;
        z-index: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: 8px;
        border: 1px solid transparent;
        background: transparent;
        color: var(--fg-5b6b62, #5b6b62);
        font-size: 15px;
        cursor: pointer;
        font-family: inherit;
        transition: background 0.15s, border-color 0.15s, color 0.15s;
    }

    .card-icon-btn.is-read:hover {
        background: var(--bg-edf7f2, #edf7f2);
        border-color: var(--bd-c8e6d4, #c8e6d4);
        color: var(--fg-1e9e62, #1e9e62);
    }

    .card-icon-btn.is-delete:hover {
        background: var(--bg-fef2f2, #fef2f2);
        border-color: var(--bd-e8b8b0, #e8b8b0);
        color: var(--fg-d04030, #d04030);
    }

    .empty-state {
        text-align: center;
        padding: 48px 24px;
        color: var(--fg-5b6b62, #5b6b62);
    }

    .empty-state i {
        font-size: 48px;
        margin-bottom: 12px;
        display: block;
        color: #d4e0d4;
    }

    .pagination-wrap {
        margin-top: 24px;
    }

    @media (max-width: 640px) {
        .notifications-description {
            margin-top: 12px;
        }

        /* Title and both buttons on one line: the buttons become icons (their names stay as tooltip and
           for screen readers; each still asks for confirmation). */
        .notifications-title-row {
            flex-wrap: nowrap;
        }

        .notifications-header h1 {
            font-size: 22px;
            min-width: 0;
        }

        .notifications-actions {
            flex-wrap: nowrap;
            flex-shrink: 0;
        }

        .notifications-actions .mark-all-read-btn {
            justify-content: center;
            width: 40px;
            height: 40px;
            padding: 0;
            font-size: 18px;
        }

        .notifications-actions .action-label {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip: rect(0 0 0 0);
            white-space: nowrap;
        }

        .notification-card {
            gap: 12px;
            padding: 14px;
        }

        .notification-card-icon {
            width: 36px;
            height: 36px;
            font-size: 16px;
        }

        /* The whole card is the link, so phones keep only the icon buttons. */
        .notification-card-cta {
            display: none;
        }

        .notification-card-actions {
            margin: -6px -6px 0 0;
        }
    }
</style>
@endsection

@section('content')
<div class="notifications-page">
    <div class="notifications-header">
        <div class="notifications-title-row">
            <h1><i class="bi bi-bell"></i> Notifications</h1>
            <div class="notifications-actions">
                @if($unreadCount > 0)
                <form action="{{ route('notifications.mark-all-as-read') }}" method="POST" class="mark-all-read-form" data-ajax-mark-all>
                    @csrf
                    <button type="submit" class="mark-all-read-btn" title="Mark all as read" aria-label="Mark all as read">
                        <i class="bi bi-check-all"></i> <span class="action-label">Mark all as read</span>
                    </button>
                </form>
                @endif
                @if($notifications->total() > 0)
                <form action="{{ route('notifications.destroy-all') }}" method="POST" class="mark-all-read-form" data-ajax-delete-all data-total="{{ $notifications->total() }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="mark-all-read-btn delete-all-btn" title="Delete all" aria-label="Delete all">
                        <i class="bi bi-trash"></i> <span class="action-label">Delete all</span>
                    </button>
                </form>
                @endif
            </div>
        </div>
        <p class="notifications-description">{{ $currentUser?->actsAsSuperAdmin()
            ? 'Requests from administrators that need your approval. New ones are highlighted until you read them.'
            : ($currentUser?->isAdmin()
            ? 'Updates that need your attention in MangroveMap. New ones are highlighted until you read them.'
            : 'Updates about your delineations, expert reviews and drone uploads. New ones are highlighted until you read them.') }}</p>
    </div>

    @include('partials.device-push')

    @if($unreadCount > 0)
    <div class="unread-banner" id="unreadBanner">
        <i class="bi bi-info-circle"></i>
        <span>You have <strong id="unreadCountText">{{ $unreadCount }}</strong> unread notification{{ $unreadCount > 1 ? 's' : '' }}</span>
    </div>
    @endif

    @if($notifications->count() > 0)
    <div class="notifications-list" id="notificationsList">
        @foreach($notifications as $notification)
        @php
        $icon = $notification->data['icon'] ?? 'bi-info-circle';
        $type = $notification->data['type'] ?? 'notification';
        $colorMap = [
        'new_user' => '#3b82f6',
        'new_analysis' => '#10b981',
        'analysis_failed' => '#ef4444',
        'system_error' => '#dc2626',
        'system_alert' => '#f59e0b',
        'data_update' => '#06b6d4',
        'user_action' => '#8b5cf6',
        'analysis_completed' => '#10b981',
        'delineation_approved' => '#10b981',
        'delineation_rejected' => '#ef4444',
        'delineation_submitted' => '#c07818',
        'expert_application' => '#c07818',
        'expert_application_approved' => '#10b981',
        'expert_application_rejected' => '#ef4444',
        'approval_request' => '#c07818',
        'feedback' => '#3b82f6',
        ];
        $delineationId = $notification->data['delineation_id'] ?? null;
        $viewUrl = $notification->data['url'] ?? $notification->data['actionUrl'] ?? null;
        // Links are stored with the site address of the moment (e.g. an old tunnel URL); open them on this site.
        if (is_string($viewUrl) && preg_match('#^https?://[^/]+(/.*)?$#i', $viewUrl, $urlMatch)) {
        $viewUrl = $urlMatch[1] ?? '/';
        }
        if ($delineationId) {
        $viewUrl = \App\Models\Delineation::delineateUrlForId($delineationId, Auth::user());
        }
        $iconColor = $colorMap[$type] ?? '#1e9e62';
        // A decision on an admin's request: red when it was rejected (older ones have no decision stored).
        if ($type === 'approval_decided' && ($notification->data['decision'] ?? null) === 'rejected') {
        $iconColor = '#ef4444';
        }
        @endphp
        <div class="notification-card {{ !$notification->read_at ? 'unread' : '' }} {{ $viewUrl ? 'is-link' : '' }}" data-notification-id="{{ $notification->id }}">
            <div class="notification-card-icon">
                <i class="bi {{ $icon }}" style="color: {{ $iconColor }}"></i>
            </div>
            <div class="notification-card-body">
                <h3 class="notification-card-title">
                    @if($viewUrl)
                    <a href="{{ $viewUrl }}" class="notification-card-link" @if(!$notification->read_at) data-mark-read-url="{{ route('notifications.mark-as-read', $notification->id) }}" @endif>{{ $notification->data['title'] ?? 'Notification' }}</a>
                    @else
                    {{ $notification->data['title'] ?? 'Notification' }}
                    @endif
                </h3>
                <p class="notification-card-message">{{ $notification->data['message'] ?? '' }}</p>
                @if(!empty($notification->data['delineation_name']))
                <p class="notification-card-detail"><strong>Delineation:</strong> {{ $notification->data['delineation_name'] }}</p>
                @endif
                @php $contact = $submitterContacts[$notification->id] ?? null; @endphp
                @if($contact || !empty($notification->data['submitted_by']))
                <p class="notification-card-detail"><strong>Submitted by:</strong> {{ $contact['name'] ?? $notification->data['submitted_by'] }}@if(!empty($contact['organization'])) · {{ $contact['organization'] }}@endif</p>
                @endif
                @if($contact && (!empty($contact['email']) || !empty($contact['phone'])))
                <p class="notification-card-detail notification-contact">
                    <strong>Contact:</strong>
                    @if(!empty($contact['email']))
                    <!--email_off--><a href="mailto:{{ $contact['email'] }}" data-no-progress><i class="bi bi-envelope"></i> {{ $contact['email'] }}</a><!--/email_off-->
                    @endif
                    @if(!empty($contact['phone']))
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" data-no-progress><i class="bi bi-telephone"></i> {{ $contact['phone'] }}</a>
                    @endif
                </p>
                @endif
                @if(!empty($notification->data['applicant_name']))
                <p class="notification-card-detail"><strong>Applicant:</strong> {{ $notification->data['applicant_name'] }}</p>
                @endif
                @if(!empty($notification->data['decided_by']))
                <p class="notification-card-detail"><strong>Decided by:</strong> {{ $notification->data['decided_by'] }}</p>
                @endif
                @if(!empty($notification->data['organization']))
                <p class="notification-card-detail"><strong>Organization:</strong> {{ $notification->data['organization'] }}</p>
                @endif
                <p class="notification-card-meta">{{ $notification->created_at->diffForHumans() }}</p>
            </div>
            <div class="notification-card-actions">
                @if($viewUrl)
                {{-- One-word labels, like the delineation cards: expert applications are reviewed, everything else is viewed. --}}
                <span class="notification-card-cta" aria-hidden="true">
                    @if($delineationId)
                    <i class="bi bi-pencil-square"></i> View
                    @elseif($type === 'expert_application')
                    <i class="bi bi-person-check"></i> Review
                    @elseif($type === 'approval_request')
                    <i class="bi bi-shield-check"></i> Review
                    @elseif($type === 'expert_application_rejected')
                    <i class="bi bi-arrow-repeat"></i> Reapply
                    @else
                    <i class="bi bi-box-arrow-up-right"></i> View
                    @endif
                </span>
                @elseif(!$notification->read_at)
                {{-- Nothing to open, so it gets its own way to be marked read. --}}
                <form action="{{ route('notifications.mark-as-read', $notification->id) }}" method="POST" data-ajax-mark-read>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="card-icon-btn is-read" title="Mark as read" aria-label="Mark as read">
                        <i class="bi bi-check2"></i>
                    </button>
                </form>
                @endif
                <form action="{{ route('notifications.destroy', $notification->id) }}" method="POST" data-delete-form>
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="card-icon-btn is-delete" title="Delete notification" aria-label="Delete notification">
                        <i class="bi bi-trash"></i>
                    </button>
                </form>
            </div>
        </div>
        @endforeach
    </div>

    <div class="pagination-wrap" id="notificationsPagination">
        {{ $notifications->links() }}
    </div>
    @else
    <div class="empty-state">
        <i class="bi bi-inbox"></i>
        <p>No notifications yet</p>
    </div>
    @endif
</div>
@endsection

@section('scripts')
<script>
    (function() {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        function updateUnreadUi(count) {
            const badge = document.querySelector('.notification-badge');
            const sidebarLink = document.getElementById('sidebarNotificationsLink');
            let sidebarBadge = sidebarLink?.querySelector('.sidebar-notification-badge');
            const headerUnread = document.querySelector('.notification-dropdown .dropdown-header-email');
            const banner = document.getElementById('unreadBanner');
            const countText = document.getElementById('unreadCountText');
            const markAllForm = document.querySelector('[data-ajax-mark-all]');

            if (countText) countText.textContent = count;
            if (headerUnread) headerUnread.textContent = count + ' unread';
            sidebarLink?.classList.toggle('has-unread', count > 0);
            if (sidebarLink && count > 0) {
                if (!sidebarBadge) {
                    sidebarBadge = document.createElement('span');
                    sidebarBadge.className = 'sidebar-notification-badge';
                    sidebarLink.querySelector('.sidebar-notification-icon')?.appendChild(sidebarBadge);
                }
                if (sidebarBadge) {
                    sidebarBadge.textContent = count;
                    sidebarBadge.setAttribute('aria-label', count + ' unread notifications');
                }
            } else {
                sidebarBadge?.remove();
            }
            if (badge) {
                if (count > 0) badge.textContent = count;
                else badge.remove();
            }
            if (count === 0) {
                banner?.remove();
                markAllForm?.remove();
                document.querySelectorAll('[data-ajax-mark-read]').forEach(f => f.remove());
            }
        }


        // Sends the form with fetch; resolves with the JSON body, or throws with the server's message.
        async function ajaxRequest(form) {
            const method = (form.querySelector('[name="_method"]')?.value || form.method || 'POST').toUpperCase();
            const options = {
                method: method,
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            };

            if (method !== 'GET' && method !== 'HEAD') {
                options.body = new FormData(form);
            }

            let res;
            try {
                res = await fetch(form.action, options);
            } catch (err) {
                console.error('AJAX error:', err);
                throw new Error('Network error. Please try again.');
            }
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                let errMsg = data.message || 'Error performing action';
                if (data.errors) {
                    const firstKey = Object.keys(data.errors)[0];
                    if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey].length > 0) {
                        errMsg = data.errors[firstKey][0];
                    }
                }
                throw new Error(errMsg);
            }
            return data;
        }

        // Confirmation → Processing → Success or Error (partials.action-feedback).
        // Success uses the same toast as the profile page.
        async function ajaxAction(form, { confirm = null, busyLabel, lock = [], successMessage }, onSuccess) {
            const outcome = await window.AppActions.run({
                confirm,
                button: form.querySelector('button[type="submit"]'),
                busyLabel,
                lock,
                task: () => ajaxRequest(form),
                successMessage: data => data?.message || successMessage,
            });
            if (outcome.status === 'done') onSuccess(outcome.result);
        }

        // Every action button of the notification card, so a second action cannot start while one runs.
        const cardButtons = form => [...(form.closest('[data-notification-id]')?.querySelectorAll('button') || [])];

        document.querySelectorAll('[data-ajax-mark-read]').forEach(form => {
            form.addEventListener('submit', async function(e) {
                e.preventDefault();
                await ajaxAction(form, { busyLabel: 'Marking as read...', successMessage: 'Notification marked as read' }, (data) => {
                    const card = form.closest('[data-notification-id]');
                    card?.classList.remove('unread');
                    form.remove();
                    updateUnreadUi(data.unreadCount ?? 0);
                });
            });
        });

        document.querySelectorAll('.notification-card-link[data-mark-read-url]').forEach(link => {
            link.addEventListener('click', async function(e) {
                if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
                    return;
                }

                e.preventDefault();
                const markReadUrl = link.dataset.markReadUrl;
                const targetUrl = link.href;

                try {
                    const res = await fetch(markReadUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: new URLSearchParams({
                            _method: 'PUT'
                        })
                    });

                    if (res.ok) {
                        const data = await res.json().catch(() => ({}));
                        const card = link.closest('[data-notification-id]');
                        card?.classList.remove('unread');
                        const unreadForm = card?.querySelector('[data-ajax-mark-read]');
                        unreadForm?.remove();
                        updateUnreadUi(data.unreadCount ?? 0);
                    }
                } catch (error) {
                    console.warn('Could not mark notification as read before navigation.', error);
                } finally {
                    window.location.href = targetUrl;
                }
            });
        });

        const markAllForm = document.querySelector('[data-ajax-mark-all]');
        if (markAllForm) {
            markAllForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                await ajaxAction(markAllForm, {
                    confirm: { title: 'Mark all as read?', message: 'Every unread notification is marked as read.', confirmLabel: 'Mark all' },
                    busyLabel: 'Marking all as read...',
                    successMessage: 'All notifications marked as read',
                }, () => {
                    document.querySelectorAll('.notification-card.unread').forEach(card => {
                        card.classList.remove('unread');
                        card.querySelector('[data-ajax-mark-read]')?.remove();
                    });
                    updateUnreadUi(0);
                });
            });
        }

        // "Delete all": every notification, on every page of the list.
        const deleteAllForm = document.querySelector('[data-ajax-delete-all]');
        if (deleteAllForm) {
            deleteAllForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const total = Number(deleteAllForm.dataset.total) || 0;
                await ajaxAction(deleteAllForm, {
                    confirm: {
                        title: 'Delete all notifications?',
                        message: `All ${total} notification${total === 1 ? '' : 's'} are removed, read and unread. This cannot be undone.`,
                        confirmLabel: 'Delete all',
                        tone: 'danger',
                        icon: 'bi-trash',
                    },
                    busyLabel: 'Deleting...',
                    successMessage: 'All notifications deleted',
                }, () => {
                    document.getElementById('notificationsList')?.remove();
                    document.getElementById('notificationsPagination')?.remove();
                    deleteAllForm.remove();
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.innerHTML = '<i class="bi bi-inbox"></i><p>No notifications yet</p>';
                    document.querySelector('.notifications-page')?.append(empty);
                    updateUnreadUi(0);
                });
            });
        }

        // AJAX handler for delete button
        document.querySelectorAll('[data-delete-form]').forEach(form => {
            form.addEventListener('submit', async function(e) {
                e.preventDefault();
                await ajaxAction(form, {
                    confirm: { title: 'Delete this notification?', message: 'It is removed from your notifications.', confirmLabel: 'Delete', tone: 'danger' },
                    busyLabel: 'Deleting...',
                    lock: cardButtons(form),
                    successMessage: 'Notification deleted',
                }, (data) => {
                    const card = form.closest('[data-notification-id]');
                    card?.remove();
                    updateUnreadUi(data.unreadCount ?? 0);
                });
            });
        });

        // Results of full-page submits use the same success toast as the profile page.
        @if (session('success'))
        window.AppActions?.notify(@json(session('success')));
        @endif
    })();
</script>
@endsection