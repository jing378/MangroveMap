<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8" />
    @include('partials.theme')
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard - MangroveMap')</title>
    <link rel="icon" type="image/png" href="/favicon-round.png" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
    @include('partials.pwa-head')
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html,
        body {
            height: 100%;
            font-family: 'Manrope', system-ui, -apple-system, Segoe UI, sans-serif;
            background: var(--bg-f5f7f6, #f5f7f6);
            color: var(--fg-1a2e1a, #1a2e1a);
            overflow: hidden;
        }

        .header {
            height: 60px;
            background: var(--bg-ffffff, #fff);
            border-bottom: 1px solid var(--bd-e0e8e0, #e0e8e0);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 2000;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 18px;
            color: var(--fg-1a2e1a, #1a2e1a);
            text-decoration: none;
            border-radius: 8px;
            transition: opacity 0.15s ease;
        }

        .logo:hover {
            opacity: 0.8;
        }

        .logo:focus-visible {
            outline: 3px solid rgba(30, 158, 98, 0.35);
            outline-offset: 3px;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .logo-mark img {
            width: 100%;
            height: 100%;
            display: block;
            border-radius: inherit;
        }

        .logo-mark {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, #1e9e62 0%, #16a34a 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .mobile-menu-btn {
            display: none;
            align-items: center;
            justify-content: center;
            background: transparent;
            border: none;
            cursor: pointer;
            font-size: 20px;
            color: var(--fg-1a2e1a, #1a2e1a);
            padding: 8px;
            border-radius: 6px;
            transition: all 0.2s;
            width: 40px;
            height: 40px;
        }

        .mobile-menu-btn:hover {
            background: var(--bg-f5f7f6, #f5f7f6);
            color: var(--fg-1e9e62, #1e9e62);
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
            height: 100%;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .admin-profile {
            flex: 1;
            text-align: right;
        }

        .admin-name {
            font-weight: 600;
            font-size: 13px;
            color: var(--fg-1a2e1a, #1a2e1a);
        }

        .admin-role {
            font-size: 11px;
            color: #7a9a7a;
            margin-top: 2px;
        }

        .profile-image {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--bd-e0e8e0, #e0e8e0);
            flex-shrink: 0;
        }

        .profile-dropdown-wrapper {
            position: relative;
            height: 100%;
            display: flex;
            align-items: center;
        }

        .profile-toggle {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            padding: 6px 12px;
            border-radius: 8px;
            transition: all 0.15s;
            background: transparent;
            border: none;
            font-family: 'Manrope', sans-serif;
        }

        .profile-toggle:hover {
            background: var(--bg-f5f7f6, #f5f7f6);
        }

        .profile-dropdown {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            background: var(--bg-ffffff, #fff);
            border: 1px solid var(--bd-e0e8e0, #e0e8e0);
            border-radius: 10px;
            min-width: 220px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
            display: none;
            z-index: 999;
            overflow: hidden;
        }

        .profile-dropdown.active {
            display: block;
        }

        .dropdown-header {
            padding: 12px 16px;
            border-bottom: 1px solid var(--bd-e0e8e0, #e0e8e0);
            background: var(--bg-f5f7f6, #f5f7f6);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .dropdown-header-image {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid var(--bd-d4e0d4, #d4e0d4);
        }

        .dropdown-header-text {
            flex: 1;
        }

        .dropdown-header-name {
            font-weight: 600;
            font-size: 12px;
            color: var(--fg-1a2e1a, #1a2e1a);
        }

        .dropdown-header-email {
            font-size: 10px;
            color: #7a9a7a;
            margin-top: 2px;
        }

        .dropdown-menu {
            padding: 8px 0;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            color: var(--fg-3a5a3a, #3a5a3a);
            text-decoration: none;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.15s;
            border: none;
            background: transparent;
            width: 100%;
            text-align: left;
            cursor: pointer;
            font-family: 'Manrope', sans-serif;
        }

        .dropdown-item:hover {
            background: var(--bg-f5f7f6, #f5f7f6);
            color: var(--fg-1e9e62, #1e9e62);
        }

        .dropdown-item i {
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .dropdown-divider {
            height: 1px;
            background: var(--bg-e0e8e0, #e0e8e0);
            margin: 8px 0;
        }

        .dropdown-item.danger {
            color: var(--fg-d04030, #d04030);
        }

        .dropdown-item.danger:hover {
            background: rgba(208, 64, 48, 0.08);
            color: var(--fg-b83828, #b83828);
        }

        .container {
            position: fixed;
            top: 60px;
            left: 0;
            right: 0;
            bottom: 0;
            display: flex;
        }

        .sidebar {
            width: 260px;
            background: var(--bg-ffffff, #fff);
            border-right: 1px solid var(--bd-e0e8e0, #e0e8e0);
            display: flex;
            flex-direction: column;
            /* The links scroll inside .sidebar-nav; the profile and logout (.sidebar-footer) stay at the bottom. */
            overflow: hidden;
            padding: 0;
        }

        .sidebar-section {
            margin-bottom: 24px;
        }

        .sidebar-title {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #9ab0a0;
            padding: 8px 16px;
        }

        .sidebar-item {
            display: flex;
            align-items: center;
            gap: 12px;
                        padding: 10px 16px 10px 19px;
            color: var(--fg-6a8a6a, #6a8a6a);
            transition: all 0.15s;
            margin: 0 8px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
        }

        /* The feedback item is a <button>: match the <a> items. Kept here in <head> (not in partials/feedback-modal,
           which loads at the end of the page) so it never shows the browser's grey button box while loading. */
        button.sidebar-item {
            width: calc(100% - 16px);
            border: 0;
            background: transparent;
            font-family: inherit;
            text-align: left;
            cursor: pointer;
        }

        .sidebar-item i {
            font-size: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sidebar-notification-icon {
            position: relative;
        }

        .sidebar-notification-badge {
            position: absolute;
            top: -7px;
            right: -10px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 17px;
            height: 17px;
            padding: 0 4px;
            border: 2px solid var(--bd-ffffff, #fff);
            border-radius: 9px;
            background: #ef4444;
            color: #fff;
            font-size: 9px;
            font-weight: 800;
            line-height: 1;
        }

        .sidebar-item:hover {
            background: var(--bg-f5f7f6, #f5f7f6);
            color: var(--fg-1a2e1a, #1a2e1a);
        }

        .sidebar-item.active {
            background: #1d593d;
                        color: #fff;
            font-weight: 700;
            box-shadow: 0 3px 9px rgba(29, 89, 61, 0.18);
        }

        .sidebar-item.active i {
            color: #bcebd0;
        }

        .sidebar-item.has-unread {
            font-weight: 800;
        }

        .sidebar-logout {
            width: calc(100% - 16px);
            border: 0;
            background: transparent;
            font-family: inherit;
            text-align: left;
            cursor: pointer;
            color: var(--fg-b83828, #b83828);
        }

        .sidebar-logout-form {
            margin-top: auto !important;
            padding-top: 16px;
            border-top: 1px solid var(--bd-f0d8d4, #f0d8d4);
        }

        .sidebar-logout:hover {
            background: var(--bg-fdf0ee, #fdf0ee);
            color: var(--fg-a52f21, #a52f21);
            border-left-color: #d04030;
        }

        .sidebar-profile-footer {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: auto;
            padding: 16px 12px 0;
            border-top: 1px solid var(--bd-e0e8e0, #e0e8e0);
        }

        .sidebar-profile-link {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1;
            padding: 8px;
            color: inherit;
            text-decoration: none;
            border-radius: 8px;
        }

        .sidebar-profile-link:hover {
            background: var(--bg-f5f7f6, #f5f7f6);
        }

        .sidebar-profile-avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            overflow: hidden;
            border-radius: 50%;
            background: var(--bg-edf7f2, #edf7f2);
            color: var(--fg-1e9e62, #1e9e62);
            font-size: 15px;
            font-weight: 700;
        }

        .sidebar-profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .sidebar-profile-details {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .sidebar-profile-name,
        .sidebar-profile-email {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sidebar-profile-name {
            color: var(--fg-1a2e1a, #1a2e1a);
            font-size: 12px;
            font-weight: 700;
        }

        .sidebar-profile-email,
        .sidebar-profile-type {
            margin-top: 2px;
            color: #7a9a7a;
            font-size: 10px;
        }

        .sidebar-profile-logout {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            flex: 0 0 36px;
            padding: 0;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: var(--fg-b83828, #b83828);
            cursor: pointer;
            font-size: 17px;
        }

        .sidebar-profile-logout:hover {
            background: var(--bg-fdf0ee, #fdf0ee);
            color: var(--fg-a52f21, #a52f21);
        }

        .sidebar-version {
            margin-top: auto;
            padding: 0 16px 8px;
            color: #7a9a7a;
            font-size: 10px;
            text-align: center;
        }

        .sidebar-version + .sidebar-profile-footer {
            margin-top: 0;
        }

        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .content {
            flex: 1;
            overflow-y: auto;
            padding: 28px 32px;
        }

        .content.content-flush {
            padding: 0 !important;
            overflow: hidden !important;
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .bi {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: inherit;
        }

        @media (max-width: 1024px) {
            .sidebar {
                width: 220px;
            }
        }

        @media (max-width: 768px) {
            .header {
                padding: 0 16px;
                height: 56px;
            }

            .header-left {
                gap: 12px;
            }

            .admin-info {
                display: none;
            }

            .admin-profile {
                display: none;
            }

            .profile-toggle {
                padding: 6px;
                gap: 0;
            }

            .mobile-menu-btn {
                display: flex !important;
                align-items: center;
                justify-content: center;
                background: transparent;
                border: none;
                cursor: pointer;
                font-size: 20px;
                color: var(--fg-1a2e1a, #1a2e1a);
                padding: 8px;
                border-radius: 6px;
                transition: all 0.2s;
            }

            .mobile-menu-btn:hover {
                background: var(--bg-f5f7f6, #f5f7f6);
                color: var(--fg-1e9e62, #1e9e62);
            }

            .sidebar {
                position: fixed;
                left: 0;
                top: 56px;
                bottom: 0;
                width: 260px;
                z-index: 1900;
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }

            .sidebar.active {
                transform: translateX(0);
                box-shadow: 2px 0 8px rgba(0, 0, 0, 0.1);
            }

            .container {
                top: 56px;
            }

            .content {
                padding: 20px 16px;
            }
        }
    </style>

    @yield('styles')
    @stack('styles')
    @include('partials.sidebar-collapse')
    @include('partials.scrollbar-styles')
    @include('partials.action-feedback')
    @include('partials.live-notifications')
    @include('partials.device-push-restore')
</head>

{{-- data-page set here (not only by script) so page-specific CSS such as Delineate hiding the Summary panel applies from the first paint. --}}
<body @hasSection('body-page') data-page="@yield('body-page')" @endif>
    @include('partials.nav-progress')
    @include('partials.pull-to-refresh')
    <header class="header">
        <div class="header-left">
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open navigation menu">
                <i class="bi bi-list"></i>
                @include('partials.mobile-menu-badge')
            </button>
            @include('partials.sidebar-collapse-button')
            {{-- Goes to the user's own dashboard (reloads it when already there). --}}
            <a href="{{ auth()->user()->homeRoute() }}" class="logo" aria-label="MangroveMap, go to your dashboard" title="Go to your dashboard">
                <div class="logo-mark"><img src="/icon-192.png" alt=""></div>
                <span>MangroveMap</span>
            </a>
        </div>

        <div class="header-right">
            @include('partials.theme-toggle')
        </div>
    </header>

    <div class="container">
        <!-- End User Sidebar -->
        <aside class="sidebar">
            {{-- Links scroll here; the footer below (install, version, profile, logout) always stays in view. --}}
            <div class="sidebar-nav">
            <div class="sidebar-section">
                <div class="sidebar-title">MAIN</div>
                @if (auth()->user()->isAdmin())
                    {{-- Admins only reach the shared Map here (the dashboard's "Compare on the map"); the resident
                         tools are closed to them (not_admin middleware), so lead back to the admin pages. --}}
                    <a href="{{ route('admin.dashboard') }}" class="sidebar-item">
                        <i class="bi bi-speedometer2"></i>
                        <span>Admin Dashboard</span>
                    </a>
                    <a href="{{ route('map') }}" class="sidebar-item {{ request()->routeIs('map') ? 'active' : '' }}">
                        <i class="bi bi-map"></i>
                        <span>Map</span>
                    </a>
                    <a href="{{ route('admin.map-layers.index') }}" class="sidebar-item">
                        <i class="bi bi-layers"></i>
                        <span>Map Layers</span>
                    </a>
                @else
                <a href="{{ auth()->user()->isExpert() ? route('expert.dashboard') : route('dashboard') }}"
                    class="sidebar-item {{ request()->routeIs('dashboard') || request()->routeIs('expert.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
                <a href="{{ auth()->user()->isExpert() ? route('expert.map') : route('map') }}"
                    class="sidebar-item {{ request()->routeIs('map') || request()->routeIs('expert.map') ? 'active' : '' }}">
                    <i class="bi bi-map"></i>
                    <span>Map</span>
                </a>
                <a href="{{ auth()->user()->isExpert() ? route('expert.delineate') : route('delineate') }}"
                    class="sidebar-item {{ request()->routeIs('delineate') || request()->routeIs('expert.delineate') || request()->routeIs('delineations.*') ? 'active' : '' }}">
                    <i class="bi bi-pencil-square"></i>
                    <span>Delineate</span>
                </a>
                @if (auth()->user()->isExpert())
                    <a href="{{ route('expert.recommendations.index') }}"
                        class="sidebar-item {{ request()->routeIs('expert.recommendations.*') ? 'active' : '' }}">
                        <i class="bi bi-tree"></i>
                        <span>Planting Recommendation</span>
                    </a>
                @endif
                <a href="{{ route('drone-imagery.page') }}"
                    class="sidebar-item {{ request()->routeIs('drone-imagery.page', 'drone-imagery.edit') ? 'active' : '' }}">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>Drone Upload</span>
                </a>
                <a href="{{ route('tile-explorer.page') }}"
                    class="sidebar-item {{ request()->routeIs('tile-explorer.*') ? 'active' : '' }}">
                    <i class="bi bi-grid-3x3-gap"></i>
                    <span>Tile Explorer</span>
                </a>
                @endif
            </div>

            <div class="sidebar-section">
                <div class="sidebar-title">ACCOUNT</div>
                <a href="{{ route('profile.show') }}"
                    class="sidebar-item {{ request()->routeIs('profile.*') ? 'active' : '' }}">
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
                <div class="sidebar-title">SUPPORT</div>
                <a href="{{ route('guide') }}"
                    class="sidebar-item {{ request()->routeIs('guide') ? 'active' : '' }}">
                    <i class="bi bi-question-circle"></i>
                    <span>Help &amp; Guide</span>
                </a>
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
                {{-- With an unsaved Delineate draft (session only), the question warns that it is lost; the Delineate
                     page updates data-confirm-message live (workspace-scripts, setLogoutDraftWarning). --}}
                @php($hasDelineationDraft = (bool) \App\Http\Controllers\DelineationDraftController::current(request()))
                <form method="POST" action="{{ route('logout') }}" data-logout-form data-confirm="Log out?"
                    data-default-confirm-message="You will need to log in again to continue."
                    data-confirm-message="{{ $hasDelineationDraft ? 'Your unsaved delineation draft will be lost. Save it on the Delineate page first if you want to keep it.' : 'You will need to log in again to continue.' }}" data-confirm-label="Log out" data-confirm-tone="danger" data-confirm-icon="bi-box-arrow-right" data-busy-label="Logging out..." data-busy-overlay="Signing you out safely.">
                    @csrf
                    <button type="submit" class="sidebar-profile-logout" title="Logout" aria-label="Logout">
                        <i class="bi bi-box-arrow-right"></i>
                    </button>
                </form>
            </div>
            </div>
        </aside>

        <div class="main-content">
            <div class="content @yield('content-class')">
                @yield('content')
            </div>
        </div>
    </div>

    @unless(auth()->user()?->isAdmin())
    @include('partials.feedback-modal')
    @endunless
    @include('partials.onboarding-tour')

    @yield('scripts')
    @stack('scripts')

    <script>
        (function () {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.classList.remove('active');
            }

            const notificationToggle = document.getElementById('notificationToggle');
            const notificationDropdown = document.getElementById('notificationDropdown');
            const profileToggle = document.getElementById('profileToggle');
            const profileDropdown = document.getElementById('profileDropdown');
            const mobileMenuBtn = document.getElementById('mobileMenuBtn');

            if (notificationToggle && notificationDropdown) {
                notificationToggle.addEventListener('click', function (e) {
                    e.stopPropagation();
                    notificationDropdown.classList.toggle('active');
                    profileDropdown?.classList.remove('active');
                    sidebar?.classList.remove('active');
                });

                document.addEventListener('click', function (e) {
                    if (!notificationToggle.contains(e.target) && !notificationDropdown.contains(e.target)) {
                        notificationDropdown.classList.remove('active');
                    }
                });

                notificationDropdown.addEventListener('click', function (e) {
                    e.stopPropagation();
                });
            }

            if (profileToggle && profileDropdown) {
                profileToggle.addEventListener('click', function (e) {
                    e.stopPropagation();
                    profileDropdown.classList.toggle('active');
                    notificationDropdown?.classList.remove('active');
                    sidebar?.classList.remove('active');
                });

                document.addEventListener('click', function (e) {
                    if (!profileToggle.contains(e.target) && !profileDropdown.contains(e.target)) {
                        profileDropdown.classList.remove('active');
                    }
                });

                profileDropdown.addEventListener('click', function (e) {
                    e.stopPropagation();
                });
            }

            if (mobileMenuBtn && sidebar) {
                mobileMenuBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    sidebar.classList.toggle('active');
                    notificationDropdown?.classList.remove('active');
                    profileDropdown?.classList.remove('active');
                });

                document.addEventListener('click', function (e) {
                    if (!sidebar.contains(e.target) && !mobileMenuBtn.contains(e.target)) {
                        sidebar.classList.remove('active');
                    }
                });
            }

            document.querySelectorAll('.sidebar-item').forEach(function (item) {
                item.addEventListener('click', function () {
                    sidebar?.classList.remove('active');
                });
            });

            window.addEventListener('resize', function () {
                if (window.innerWidth > 768) {
                    sidebar?.classList.remove('active');
                }
            });
        })();
    </script>
</body>

</html>
