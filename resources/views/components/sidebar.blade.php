<aside class="sidebar">
    {{-- Links scroll here; the footer below (install, version, profile, logout) always stays in view. --}}
    <div class="sidebar-nav">
    @if(auth()->user()->actsAsSuperAdmin())
    {{-- Only while the super admin layer is on (config/admin.php, SUPER_ADMIN_ENABLED). --}}
    {{-- Super admins run the system: approvals, health and the admin team first, then the pages they manage. --}}
    <div class="sidebar-section">
        <div class="sidebar-title">System</div>

        <a href="{{ route('super-admin.console') }}" class="sidebar-item {{ request()->routeIs('super-admin.console') ? 'active' : '' }}">
            <i class="bi bi-shield-lock"></i>
            <span>Console</span>
        </a>

        {{-- Every regular admin's decision waiting for a super admin. --}}
        @php($pendingApprovalCount = \App\Models\AdminActionRequest::pending()->count())
        <a href="{{ route('admin.approvals.index') }}" class="sidebar-item {{ request()->routeIs('admin.approvals.*') ? 'active' : '' }} {{ $pendingApprovalCount > 0 ? 'has-unread' : '' }}">
            <span class="sidebar-notification-icon">
                <i class="bi bi-shield-check"></i>
                @if($pendingApprovalCount > 0)
                    <span class="sidebar-notification-badge" aria-label="{{ $pendingApprovalCount }} waiting for approval">{{ $pendingApprovalCount }}</span>
                @endif
            </span>
            <span>Approvals</span>
        </a>

        <a href="{{ route('super-admin.system') }}" class="sidebar-item {{ request()->routeIs('super-admin.system') ? 'active' : '' }}">
            <i class="bi bi-hdd-stack"></i>
            <span>System Status</span>
        </a>
        <a href="{{ route('admin.activity-logs.index') }}" class="sidebar-item {{ request()->routeIs('admin.activity-logs.*') ? 'active' : '' }}">
            <i class="bi bi-journal-text"></i>
            <span>Activity Logs</span>
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-title">Manage</div>

        <a href="{{ route('admin.users') }}" class="sidebar-item {{ request()->routeIs('admin.users', 'admin.users.*') ? 'active' : '' }}">
            <i class="bi bi-people"></i>
            <span>Users</span>
        </a>

        <a href="{{ route('admin.models') }}" class="sidebar-item {{ request()->routeIs('admin.models', 'admin.models.*') ? 'active' : '' }}">
            <i class="bi bi-robot"></i>
            <span>AI Models</span>
        </a>

        <a href="{{ route('admin.map-layers.index') }}" class="sidebar-item {{ request()->routeIs('admin.map-layers.*') ? 'active' : '' }}">
            <i class="bi bi-layers"></i>
            <span>Map Layers</span>
        </a>

        @php($newFeedbackCount = \App\Models\Feedback::where('status', 'new')->count())
        <a href="{{ route('admin.feedback.index') }}" class="sidebar-item {{ request()->routeIs('admin.feedback.*') ? 'active' : '' }} {{ $newFeedbackCount > 0 ? 'has-unread' : '' }}">
            <span class="sidebar-notification-icon">
                <i class="bi bi-chat-left-text"></i>
                @if($newFeedbackCount > 0)
                    <span class="sidebar-notification-badge" aria-label="{{ $newFeedbackCount }} new feedback">{{ $newFeedbackCount }}</span>
                @endif
            </span>
            <span>Feedback</span>
        </a>
    </div>
    @else
    <div class="sidebar-section">
        <div class="sidebar-title">Menu</div>

        <a href="{{ route('admin.dashboard') }}" class="sidebar-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
            <i class="bi bi-speedometer2"></i>
            <span>Dashboard</span>
        </a>

        <a href="{{ route('admin.models') }}" class="sidebar-item {{ request()->routeIs('admin.models', 'admin.models.*') ? 'active' : '' }}">
            <i class="bi bi-robot"></i>
            <span>AI Models</span>
        </a>

        <a href="{{ route('admin.users') }}" class="sidebar-item {{ request()->routeIs('admin.users', 'admin.users.*') ? 'active' : '' }}">
            <i class="bi bi-people"></i>
            <span>Users</span>
        </a>

        <a href="{{ route('admin.map-layers.index') }}" class="sidebar-item {{ request()->routeIs('admin.map-layers.*') ? 'active' : '' }}">
            <i class="bi bi-layers"></i>
            <span>Map Layers</span>
        </a>

        <a href="{{ route('admin.activity-logs.index') }}" class="sidebar-item {{ request()->routeIs('admin.activity-logs.*') ? 'active' : '' }}">
            <i class="bi bi-journal-text"></i>
            <span>Activity Logs</span>
        </a>

        @php($newFeedbackCount = \App\Models\Feedback::where('status', 'new')->count())
        <a href="{{ route('admin.feedback.index') }}" class="sidebar-item {{ request()->routeIs('admin.feedback.*') ? 'active' : '' }} {{ $newFeedbackCount > 0 ? 'has-unread' : '' }}">
            <span class="sidebar-notification-icon">
                <i class="bi bi-chat-left-text"></i>
                @if($newFeedbackCount > 0)
                    <span class="sidebar-notification-badge" aria-label="{{ $newFeedbackCount }} new feedback">{{ $newFeedbackCount }}</span>
                @endif
            </span>
            <span>Feedback</span>
        </a>

        {{-- This admin's own decisions waiting for a super admin (hidden while the super admin layer is off). --}}
        @if(config('admin.super_admin_enabled'))
        @php($pendingApprovalCount = \App\Models\AdminActionRequest::pending()->where('requested_by', auth()->id())->count())
        <a href="{{ route('admin.approvals.index') }}" class="sidebar-item {{ request()->routeIs('admin.approvals.*') ? 'active' : '' }} {{ $pendingApprovalCount > 0 ? 'has-unread' : '' }}">
            <span class="sidebar-notification-icon">
                <i class="bi bi-shield-check"></i>
                @if($pendingApprovalCount > 0)
                    <span class="sidebar-notification-badge" aria-label="{{ $pendingApprovalCount }} waiting for approval">{{ $pendingApprovalCount }}</span>
                @endif
            </span>
            <span>Approvals</span>
        </a>
        @endif
    </div>
    @endif

    <div class="sidebar-section">
        <div class="sidebar-title">Account</div>

        <a href="{{ route('profile.show') }}" class="sidebar-item {{ request()->routeIs('profile.*') ? 'active' : '' }}">
            <i class="bi bi-person"></i>
            <span>My Profile</span>
        </a>

        @php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
        <a href="{{ route('notifications.index') }}"
            id="sidebarNotificationsLink"
            class="sidebar-item {{ request()->routeIs('notifications.*') ? 'active' : '' }} {{ $unreadNotificationCount > 0 ? 'has-unread' : '' }}">
            <span class="sidebar-notification-icon">
                <i class="bi bi-bell"></i>
                @if($unreadNotificationCount > 0)
                    <span class="sidebar-notification-badge" aria-label="{{ $unreadNotificationCount }} unread notifications">{{ $unreadNotificationCount }}</span>
                @endif
            </span>
            <span>Notifications</span>
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-title">Support</div>

        <a href="{{ route('guide') }}" class="sidebar-item {{ request()->routeIs('guide') ? 'active' : '' }}">
            <i class="bi bi-question-circle"></i>
            <span>Help &amp; Guide</span>
        </a>

        {{-- Admins read the feedback (Admin > Feedback), so they don't get the "Send Feedback" item. --}}
        @unless(auth()->user()?->isAdmin())
        <button type="button" class="sidebar-item" data-feedback-open>
            <i class="bi bi-chat-left-text"></i>
            <span>Send Feedback</span>
        </button>
        @endunless
    </div>

    </div>

    <div class="sidebar-footer">
    @php($currentUser = auth()->user())
    @include('partials.install-app')
    <div class="sidebar-version">Version {{ config('app.version') }}</div>
    <div class="sidebar-profile-footer">
        <a href="{{ route('profile.show') }}" class="sidebar-profile-link" aria-label="View profile for {{ $currentUser->name }}">
            <span class="sidebar-profile-avatar">
                @if($currentUser->profile_image)
                    <img src="{{ asset('storage/' . $currentUser->profile_image) }}" alt="{{ $currentUser->name }}'s profile photo">
                @else
                    {{ strtoupper(substr($currentUser->name, 0, 1)) }}
                @endif
            </span>
            <span class="sidebar-profile-details">
                <span class="sidebar-profile-name">{{ $currentUser->name }}</span>
                <span class="sidebar-profile-type">{{ $currentUser->roleLabel() }}</span>
                <span class="sidebar-profile-email"><!--email_off-->{{ $currentUser->email }}<!--/email_off--></span>
            </span>
        </a>
        <form method="POST" action="{{ route('logout') }}" data-confirm="Log out?" data-confirm-message="You will need to log in again to continue." data-confirm-label="Log out" data-confirm-tone="danger" data-confirm-icon="bi-box-arrow-right" data-busy-label="Logging out..." data-busy-overlay="Signing you out safely.">
            @csrf
            <button type="submit" class="sidebar-profile-logout" title="Logout" aria-label="Logout">
                <i class="bi bi-box-arrow-right"></i>
            </button>
        </form>
    </div>
    </div>
</aside>
