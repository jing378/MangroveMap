<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    @include('partials.theme')
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Register - Web-Based Mangrove Extent Mapping, Genus Classification, and Expert-Based Planting Suitability Recommendation System</title>
    <link rel="icon" type="image/png" href="/favicon-round.png" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet" />
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html,
        body {
            height: 100%;
            overflow: hidden;
        }

        body {
            font-family: 'Manrope', system-ui, -apple-system, Segoe UI, Tahoma, Geneva, Verdana, sans-serif;
            height: 100vh;
            height: 100dvh;
            display: flex;
            color: var(--fg-1a2e1a, #1a2e1a);
            background: radial-gradient(900px 500px at 10% 10%, rgba(16, 185, 129, 0.12), transparent 55%),
                radial-gradient(900px 500px at 90% 20%, rgba(59, 130, 246, 0.10), transparent 55%),
                var(--bg-f5f7f6, #f5f7f6);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        /* Left Panel - Register Form */
        /* Same light backdrop and white card as login, forgot/reset password and verify email. */
        .register-left {
            flex: 1;
            background: radial-gradient(700px 420px at 15% 10%, rgba(16, 185, 129, 0.12), transparent 60%),
                radial-gradient(700px 420px at 90% 90%, rgba(59, 130, 246, 0.08), transparent 60%),
                var(--bg-f5f7f6, #f5f7f6);
            display: flex;
            padding: 24px 20px;
            height: 100%;
            /* Still scrollable on very short screens, but without a visible scrollbar. */
            overflow-y: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }

        .register-left::-webkit-scrollbar {
            display: none;
        }

        .register-container {
            width: 100%;
            max-width: 440px;
            /* Centers the card, and starts it at the top if the screen is too short. */
            margin: auto;
        }

        .register-card {
            background: rgba(var(--bg-ffffff-rgb, 255, 255, 255), 0.92);
            border-radius: 22px;
            padding: 28px 30px 24px;
            box-shadow: 0 18px 44px rgba(15, 23, 42, 0.12);
            border: 1px solid rgba(148, 163, 184, 0.30);
            position: relative;
        }

        .register-header {
            margin-bottom: 20px;
            text-align: center;
        }

        .logo-section {
            display: flex;
            align-items: center;
            gap: 12px;
            justify-content: center;
            margin-bottom: 6px;
        }

        .back-btn {
            background: transparent;
            border: 1.5px solid rgba(148, 163, 184, 0.50);
            border-radius: 10px;
            padding: 8px 8px;
            cursor: pointer;
            color: var(--fg-365a45, #365a45);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            width: 34px;
            height: 34px;
            position: absolute;
            /* Level with the brand row at the top of the card. */
            top: 28px;
            left: 24px;
        }

        .back-btn:hover {
            border-color: #1e9e62;
            background: rgba(30, 158, 98, 0.08);
            color: var(--fg-1e9e62, #1e9e62);
        }

        .back-btn:active {
            transform: scale(0.96);
        }

        .logo-text {
            font-size: 24px;
            font-weight: 800;
            color: var(--fg-1a2e1a, #1a2e1a);
            letter-spacing: -0.02em;
        }

        .register-subtitle {
            font-size: 12px;
            color: var(--fg-5b7864, #5b7864);
            margin-top: 0;
            line-height: 1.45;
        }

        .form-group {
            margin-bottom: 14px;
        }

        .form-label {
            display: block;
            font-size: 12px;
            font-weight: 800;
            color: var(--fg-365a45, #365a45);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-input {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid rgba(148, 163, 184, 0.50);
            border-radius: 12px;
            font-family: inherit;
            font-size: 14px;
            color: var(--fg-1a2e1a, #1a2e1a);
            transition: all 0.2s ease;
            background: rgba(var(--bg-ffffff-rgb, 255, 255, 255), 0.85);
        }

        .form-input:hover {
            border-color: var(--bd-c0e8d0, #c0e8d0);
        }

        .form-input:focus {
            outline: none;
            border-color: #1e9e62;
            box-shadow: 0 0 0 3px rgba(30, 158, 98, 0.1);
        }

        .password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .password-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 330px) {
            .password-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }

        /* Hidden until the user is working on the password, to keep the card compact. */
        .password-rules {
            list-style: none;
            margin: -4px 0 0;
            padding: 0;
            display: none;
            grid-template-columns: 1fr 1fr;
            gap: 4px 12px;
            font-size: 11.5px;
            color: var(--fg-7a8a7f, #7a8a7f);
        }

        .password-rules.is-visible {
            display: grid;
            animation: password-rules-in 0.15s ease-out;
        }

        @keyframes password-rules-in {
            from { opacity: 0; transform: translateY(-3px); }
            to { opacity: 1; transform: none; }
        }

        .password-rules li {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .password-rules li::before {
            content: "";
            width: 12px;
            height: 12px;
            flex: none;
            border-radius: 50%;
            border: 1.5px solid var(--bd-b8c4bc, #b8c4bc);
            box-sizing: border-box;
        }

        .password-rules li.met {
            color: var(--fg-1e9e62, #1e9e62);
        }

        .password-rules li.met::before {
            border-color: #1e9e62;
            background: #1e9e62 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12'%3E%3Cpath d='M3 6.2l2 2 4-4.4' fill='none' stroke='%23fff' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center/10px no-repeat;
        }

        .password-rules li.unmet {
            color: var(--fg-d04030, #d04030);
        }

        .password-rules li.unmet::before {
            border-color: #d04030;
        }

        @media (max-width: 330px) {
            .password-rules {
                grid-template-columns: 1fr;
            }
        }

        .field-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        /* Email gets the wider column; the 09 number needs less room. */
        .field-row--contact {
            grid-template-columns: 3fr 2fr;
        }

        /* A suffix is a few characters; give the last name most of the row. */
        .field-row--surname {
            grid-template-columns: 3fr 2fr;
        }

        .label-optional {
            font-weight: 600;
            color: #7a9a85;
        }

        .field-hint {
            display: block;
            margin-top: 4px;
            font-size: 11px;
            color: #7a9a85;
        }

        .field-row > *,
        .password-row > * {
            min-width: 0;
        }

        /* On phones, email and contact number stack; names and passwords stay paired. */
        @media (max-width: 520px) {
            .field-row--contact {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }

        @media (max-width: 330px) {
            .field-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }

        .phone-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .phone-prefix {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            font-weight: 700;
            color: var(--fg-1a2e1a, #1a2e1a);
            pointer-events: none;
            user-select: none;
        }

        .phone-wrapper .form-input {
            padding-left: 38px;
        }

        .password-toggle {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            padding: 0;
        }

        .password-toggle svg {
            width: 20px;
            height: 20px;
            color: var(--fg-6b7280, #6b7280);
        }

        .password-toggle:hover svg {
            color: var(--fg-374151, #374151);
        }

        .form-input.error-input {
            border-color: #d04030;
            background-color: rgba(208, 64, 48, 0.03);
        }

        .form-input.error-input:focus {
            border-color: #d04030;
            box-shadow: 0 0 0 3px rgba(208, 64, 48, 0.1);
        }

        .error-message {
            font-size: 12px;
            color: var(--fg-d04030, #d04030);
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .error-message::before {
            content: "!";
            width: 18px;
            min-width: 18px;
            height: 18px;
            min-height: 18px;
            border-radius: 50%;
            background: #d04030;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            padding: 0;
            flex: none;
            text-align: center;
            box-sizing: border-box;
        }

        .expert-apply {
            margin-top: 16px;
            border: 1.5px solid rgba(148, 163, 184, 0.45);
            border-radius: 12px;
            padding: 12px 13px;
            background: rgba(var(--bg-ffffff-rgb, 255, 255, 255), 0.6);
        }

        .expert-apply-toggle {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            cursor: pointer;
        }

        .expert-apply-toggle input {
            margin-top: 3px;
            width: 16px;
            height: 16px;
            flex: none;
            accent-color: #1e9e62;
        }

        .expert-apply-toggle strong {
            display: block;
            font-size: 13px;
            color: var(--fg-1a2e1a, #1a2e1a);
        }

        .expert-apply-toggle small {
            display: block;
            font-size: 11.5px;
            line-height: 1.45;
            color: var(--fg-5b7864, #5b7864);
            margin-top: 2px;
        }

        .expert-fields {
            margin-top: 12px;
        }

        .expert-fields[hidden] {
            display: none;
        }

        .expert-fields .form-group:last-child {
            margin-bottom: 0;
        }

        .certificate-drop {
            position: relative;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            border: 1.5px dashed rgba(148, 163, 184, 0.7);
            border-radius: 10px;
            background: var(--bg-ffffff, #ffffff);
            color: var(--fg-5b7864, #5b7864);
            font-size: 13px;
            cursor: pointer;
            transition: border-color 0.2s, background 0.2s;
        }

        .certificate-drop:hover,
        .certificate-drop:focus-within {
            border-color: #1e9e62;
            background: var(--bg-f3fbf6, #f3fbf6);
        }

        .certificate-drop.has-file {
            border-style: solid;
            border-color: #1e9e62;
            color: var(--fg-1a2e1a, #1a2e1a);
        }

        .certificate-drop:has(.error-input) {
            border-color: #dc2626;
        }

        .certificate-icon {
            width: 18px;
            height: 18px;
            flex: none;
            color: var(--fg-1e9e62, #1e9e62);
        }

        .certificate-text {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            min-width: 0;
        }

        /* The native input stays focusable and clickable but invisible over the drop area. */
        .certificate-input {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            padding: 0;
        }

        textarea.form-input {
            resize: vertical;
            min-height: 72px;
            line-height: 1.45;
        }

        .terms-agree {
            margin: 14px 0 0;
        }

        .terms-agree-toggle {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            cursor: pointer;
            font-size: 12.5px;
            line-height: 1.45;
            color: var(--fg-365a45, #365a45);
        }

        .terms-agree-toggle input {
            margin-top: 2px;
            width: 16px;
            height: 16px;
            flex: none;
            accent-color: #1e9e62;
        }

        .terms-agree-toggle a {
            color: var(--fg-1e9e62, #1e9e62);
            font-weight: 700;
        }

        .submit-btn {
            width: 100%;
            padding: 12px 16px;
            background: linear-gradient(135deg, #1e9e62 0%, #16a34a 100%);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-family: inherit;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 18px;
            box-shadow: 0 4px 12px rgba(30, 158, 98, 0.2);
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(30, 158, 98, 0.3);
        }

        .submit-btn:active {
            transform: translateY(0px);
        }

        .submit-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .submit-btn:disabled,
        .submit-btn.is-loading {
            cursor: wait;
            opacity: 0.85;
            transform: none;
            box-shadow: 0 4px 12px rgba(30, 158, 98, 0.2);
        }

        .submit-spinner {
            display: none;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.45);
            border-top-color: var(--bd-ffffff, #fff);
            border-radius: 50%;
            animation: submit-spin 0.7s linear infinite;
        }

        .submit-btn.is-loading .submit-spinner {
            display: inline-block;
        }

        @keyframes submit-spin {
            to {
                transform: rotate(360deg);
            }
        }

        .register-footer {
            text-align: center;
            margin-top: 14px;
            font-size: 13px;
            color: #7a9a7a;
        }

        .register-footer a {
            color: var(--fg-1e9e62, #1e9e62);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .register-footer a:hover {
            color: var(--fg-16a34a, #16a34a);
            text-decoration: underline;
        }

        /* Right Panel - Mangrove Image */
        .register-right {
            flex: 1;
            background:
                radial-gradient(900px 420px at 30% 10%, rgba(16, 185, 129, 0.25), transparent 60%),
                radial-gradient(900px 520px at 90% 70%, rgba(2, 132, 199, 0.22), transparent 60%),
                linear-gradient(135deg, #0b3a2b 0%, #0f3a45 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .mangrove-visual {
            position: relative;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .hero-photo {
            position: absolute;
            inset: 0;
            background-image: linear-gradient(180deg, rgba(3, 12, 10, 0.35), rgba(3, 12, 10, 0.68)),
            url("{{ asset('images/mangrove-login.jpg') }}");
            background-size: cover;
            background-position: center;
            transform: scale(1.02);
            filter: saturate(1.05) contrast(1.03);
        }

        .hero-photo::after {
            content: "";
            position: absolute;
            inset: 0;
            background:
                radial-gradient(800px 420px at 20% 10%, rgba(16, 185, 129, 0.22), transparent 55%),
                radial-gradient(900px 520px at 80% 80%, rgba(2, 132, 199, 0.18), transparent 60%);
            mix-blend-mode: screen;
            opacity: 0.85;
        }

        .hero-copy {
            position: relative;
            width: min(520px, 86%);
            padding: 22px 22px;
            border-radius: 18px;
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: rgba(10, 27, 21, 0.32);
            backdrop-filter: blur(10px);
            box-shadow: 0 22px 52px rgba(0, 0, 0, 0.35);
        }

        .hero-title {
            color: rgba(255, 255, 255, 0.96);
            font-size: 24px;
            line-height: 1.18;
            letter-spacing: -0.02em;
            font-weight: 800;
            margin-bottom: 10px;
        }

        /* One line on who does what, then the system's three steps in order. */
        .hero-tagline {
            color: rgba(226, 232, 240, 0.95);
            font-size: 15px;
            font-weight: 600;
            line-height: 1.5;
        }

        .hero-steps {
            list-style: none;
            margin: 16px 0 0;
            padding: 0;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .hero-steps li {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 11px 5px 5px;
            white-space: nowrap;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: rgba(255, 255, 255, 0.10);
            color: rgba(255, 255, 255, 0.92);
            font-size: 12px;
            font-weight: 700;
        }

        .hero-steps .step-num {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(46, 204, 113, 0.9);
            color: rgba(var(--fg-0b2416-rgb, 11, 36, 22), 1);
            font-size: 11px;
            font-weight: 800;
        }

        /* Steps stay on one line; where the panel is too narrow they wrap and the arrows hide. */
        .hero-copy {
            container-type: inline-size;
        }

        @container (max-width: 470px) {
            .hero-steps .step-arrow {
                display: none;
            }
        }

        .hero-steps .step-arrow {
            padding: 0;
            border: 0;
            background: none;
            color: rgba(255, 255, 255, 0.55);
        }

        /* ===== RESPONSIVE STYLES - RIGHT PANEL DISAPPEARS ON MOBILE ===== */
        @media (max-width: 768px) {

            /* Hide the right panel completely on mobile */
            .register-right {
                display: none;
            }

            /* Phones: the whole page scrolls (like login), not a box inside a locked page. A locked page can't
               be scrolled in the installed app or once the keyboard covers its lower half, so the last
               fields and the Create account button were out of reach. */
            html,
            body {
                height: auto;
                overflow: visible;
            }

            body {
                min-height: 100vh;
                min-height: 100dvh;
            }

            /* Left panel takes full width and at least the full height */
            /* Top padding keeps the card clear of the floating dark-mode button. */
            .register-left {
                flex: none;
                width: 100%;
                height: auto;
                min-height: 100vh;
                min-height: 100dvh;
                overflow: visible;
                padding: 72px 16px 20px;
            }

            /* Adjust card styling for better mobile experience */
            .register-card {
                padding: 24px 20px 20px;
                max-width: 100%;
            }

            .logo-text {
                font-size: 24px;
            }

            /* Adjust back button position for smaller screens */
            .back-btn {
                top: 24px;
                left: 20px;
            }
        }

        /* Extra small devices (phones under 480px) - fine-tune spacing */
        @media (max-width: 480px) {
            .register-left {
                padding: 72px 12px 16px;
            }

            .register-card {
                padding: 22px 16px 18px;
            }

            .back-btn {
                top: 23px;
                left: 16px;
                width: 32px;
                height: 32px;
            }

            .back-btn svg {
                width: 18px;
                height: 18px;
            }

            .logo-text {
                font-size: 22px;
            }

            .register-subtitle {
                font-size: 11px;
            }

            .form-input {
                padding: 10px 12px;
                font-size: 13px;
            }

            .submit-btn {
                padding: 11px 14px;
                font-size: 13px;
            }

            .register-footer {
                font-size: 12px;
            }

            .form-label {
                font-size: 11px;
            }

            .form-group {
                margin-bottom: 12px;
            }
        }

        /* Landscape orientation on mobile - keep right panel hidden */
        @media (max-width: 768px) and (orientation: landscape) {
            .register-left {
                padding: 64px 20px 12px;
            }

            .register-card {
                padding: 20px 18px;
            }

            .back-btn {
                top: 20px;
                left: 16px;
            }
        }

        /* Tablet sizes (optional - keep both panels but slightly adjust) */
        @media (min-width: 769px) and (max-width: 1024px) {
            .hero-title {
                font-size: 20px;
            }

            .hero-tagline {
                font-size: 13px;
            }

            .hero-copy {
                padding: 18px 18px;
            }

            .register-card {
                padding: 26px 24px 22px;
            }
        }

        /* Loading Modal Styles */
        .loading-modal {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            backdrop-filter: blur(3px);
        }

        .loading-modal.active {
            display: flex;
        }

        .loading-content {
            background: var(--bg-ffffff, #fff);
            border-radius: 18px;
            padding: 48px 40px;
            max-width: 420px;
            width: 90%;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid var(--bd-e0e8e0, #e0e8e0);
            border-top-color: #1e9e62;
            border-radius: 50%;
            margin: 0 auto 24px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        .loading-title {
            font-size: 22px;
            font-weight: 800;
            color: var(--fg-1a2e1a, #1a2e1a);
            margin-bottom: 12px;
        }

        .loading-subtitle {
            font-size: 13px;
            color: #7a9a7a;
            line-height: 1.6;
            margin-bottom: 24px;
        }

        .loading-info {
            background: var(--bg-edf7f2, #edf7f2);
            border: 1px solid var(--bd-b0e0c0, #b0e0c0);
            border-radius: 10px;
            padding: 16px;
            font-size: 12px;
            color: var(--fg-3a5a3a, #3a5a3a);
            line-height: 1.6;
        }

        .loading-info strong {
            color: var(--fg-1e9e62, #1e9e62);
            display: block;
            margin-bottom: 6px;
        }
    </style>
    @include('partials.scrollbar-styles')
</head>

<body>
    <!-- Right Panel - Mangrove Visual (hidden on mobile) -->
    <div class="register-right">
        <div class="mangrove-visual">
            <div class="hero-photo" aria-hidden="true"></div>
            <div class="hero-copy" role="note" aria-label="Project overview">
                <div class="hero-title">
                    Web-Based Mangrove Extent Mapping, Genus Classification, and Expert-Based Planting Suitability Recommendation System
                </div>
                <div class="hero-tagline">Residents map it. AI classifies it. Experts decide where to plant.</div>
                <ol class="hero-steps" aria-label="How it works">
                    <li><span class="step-num">1</span>Map extent</li>
                    <li class="step-arrow" aria-hidden="true">&rarr;</li>
                    <li><span class="step-num">2</span>Classify genus</li>
                    <li class="step-arrow" aria-hidden="true">&rarr;</li>
                    <li><span class="step-num">3</span>Recommend planting</li>
                </ol>
            </div>
        </div>
    </div>

    <!-- Left Panel - Register Form (takes full screen on mobile) -->
    <div class="register-left">
        <div class="register-container">
            <div class="register-card">
                <button type="button" class="back-btn" onclick="window.location.href = '/'" title="Go to home">
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12.5 16.25L5.75 9.5L12.5 2.75" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
                @include('auth.partials.brand')
                <div class="register-header">
                    <div class="logo-section">
                        <div class="logo-text">Create Account</div>
                    </div>
                    <p class="register-subtitle">Create your account to start mapping mangroves.</p>
                </div>

                <form method="POST" action="/register" enctype="multipart/form-data" novalidate>
                    @csrf

                    <div class="field-row">
                        <div class="form-group">
                            <label class="form-label" for="first_name">First Name</label>
                            <input type="text" id="first_name" name="first_name" class="form-input" placeholder="Juan" required maxlength="100" autocomplete="given-name" value="{{ old('first_name') }}">
                            @error('first_name')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="middle_name">Middle Name <span class="label-optional">(Optional)</span></label>
                            <input type="text" id="middle_name" name="middle_name" class="form-input" placeholder="Santos" maxlength="100" autocomplete="additional-name" aria-describedby="middle_name_hint" value="{{ old('middle_name') }}">
                            <small class="field-hint" id="middle_name_hint">Leave empty if no middle name.</small>
                            @error('middle_name')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="field-row field-row--surname">
                        <div class="form-group">
                            <label class="form-label" for="last_name">Last Name</label>
                            <input type="text" id="last_name" name="last_name" class="form-input" placeholder="Dela Cruz" required maxlength="100" autocomplete="family-name" value="{{ old('last_name') }}">
                            @error('last_name')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="suffix">Suffix <span class="label-optional">(Optional)</span></label>
                            <input type="text" id="suffix" name="suffix" class="form-input" placeholder="Jr., Sr., III" maxlength="10" autocomplete="honorific-suffix" list="suffix_options" aria-describedby="suffix_hint" value="{{ old('suffix') }}">
                            <datalist id="suffix_options">
                                <option value="Jr."></option>
                                <option value="Sr."></option>
                                <option value="II"></option>
                                <option value="III"></option>
                                <option value="IV"></option>
                                <option value="V"></option>
                            </datalist>
                            <small class="field-hint" id="suffix_hint">Leave empty if no suffix.</small>
                            @error('suffix')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="field-row field-row--contact">
                        <div class="form-group">
                            <label class="form-label" for="email">Email Address</label>
                            <input type="email" id="email" name="email" class="form-input" placeholder="your@email.com" required autocomplete="email" value="{{ old('email') }}">
                            @error('email')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="phone">Contact No.</label>
                            <div class="phone-wrapper">
                                <span class="phone-prefix" aria-hidden="true">09</span>
                                <input type="tel" id="phone" name="phone" class="form-input" placeholder="123456789" inputmode="numeric" pattern="[0-9]{9}" autocomplete="off" aria-label="Contact number after 09" title="Enter the 9 digits after 09" value="{{ old('phone') }}">
                            </div>
                            @error('phone')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="password-row">
                        <div class="form-group">
                            <label class="form-label" for="password">Password</label>
                            <div class="password-wrapper">
                                <input id="password" type="password" name="password" class="form-input" placeholder="••••••••" required autocomplete="new-password" aria-describedby="passwordRules">
                                <button type="button" class="password-toggle" aria-label="Show password" title="Show password"></button>
                            </div>
                            @error('password')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="password_confirmation">Confirm Password</label>
                            <div class="password-wrapper">
                                <input id="password_confirmation" type="password" name="password_confirmation" class="form-input" placeholder="••••••••" required autocomplete="new-password">
                                <button type="button" class="password-toggle" aria-label="Show password" title="Show password"></button>
                            </div>
                            @error('password_confirmation')
                            <div class="error-message">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <ul class="password-rules" id="passwordRules" aria-live="polite">
                        <li data-rule="length">At least 8 characters</li>
                        <li data-rule="upper">One uppercase letter</li>
                        <li data-rule="lower">One lowercase letter</li>
                        <li data-rule="number">One number</li>
                    </ul>

                    <div class="expert-apply">
                        <label class="expert-apply-toggle" for="apply_as_expert">
                            <input type="checkbox" id="apply_as_expert" name="apply_as_expert" value="1" aria-controls="expertFields" @checked(old('apply_as_expert'))>
                            <span>
                                <strong>Apply for an expert account</strong>
                                <small>For mangrove specialists who review delineations and give planting recommendations. An administrator approves each application; you can use a resident account until then.</small>
                            </span>
                        </label>

                        <div class="expert-fields" id="expertFields" @if(!old('apply_as_expert')) hidden @endif>
                            <div class="form-group">
                                <label class="form-label" for="organization">Organization / Affiliation</label>
                                <input type="text" id="organization" name="organization" class="form-input" placeholder="e.g. DENR CENRO Maasin, SLSU" maxlength="255" autocomplete="organization" value="{{ old('organization') }}">
                                @error('organization')
                                <div class="error-message">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="expert_certificate">Certificate / Proof of Expertise</label>
                                <label class="certificate-drop" for="expert_certificate">
                                    <input type="file" id="expert_certificate" name="expert_certificate" class="form-input certificate-input" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" aria-describedby="expert_certificate_hint">
                                    <svg class="certificate-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                    <span class="certificate-text" id="certificateText">Choose a file</span>
                                </label>
                                <small class="field-hint" id="expert_certificate_hint">PDF, JPG, or PNG up to 5 MB, e.g. a diploma, license, or certificate of employment. Only administrators can see it.</small>
                                @error('expert_certificate')
                                <div class="error-message">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="expert_qualifications">Qualifications &amp; Experience <span class="label-optional">(Optional)</span></label>
                                <textarea id="expert_qualifications" name="expert_qualifications" class="form-input" rows="3" maxlength="2000" placeholder="Other qualifications or experience you'd like to add." aria-describedby="expert_qualifications_hint">{{ old('expert_qualifications') }}</textarea>
                                <small class="field-hint" id="expert_qualifications_hint">Not needed when your certificate already shows your expertise.</small>
                                @error('expert_qualifications')
                                <div class="error-message">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="form-group terms-agree">
                        <label class="terms-agree-toggle" for="terms">
                            <input type="checkbox" id="terms" name="terms" value="1" required @checked(old('terms'))>
                            <span>I have read and agree to the <a href="{{ route('terms', ['from' => 'register']) }}" target="_blank" rel="noopener">Terms and Conditions</a>, including how my data is used.</span>
                        </label>
                        @error('terms')
                        <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="submit-btn">
                        <span class="submit-spinner" aria-hidden="true"></span>
                        <span class="submit-label">Create Account</span>
                    </button>
                </form>

                <div class="register-footer">
                    Already have an account? <a href="/login">Sign in here</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Loading Modal -->
    <div class="loading-modal" id="loadingModal">
        <div class="loading-content">
            <div class="loading-spinner"></div>
            <h2 class="loading-title">Account Created!</h2>
            <p class="loading-subtitle">Verification email sent to your inbox</p>
            <div class="loading-info">
                <strong>📧 Check your email</strong>
                Click the verification link to activate your account and start mapping mangroves!
            </div>
            <div class="loading-info" id="expertPendingInfo" style="margin-top: 12px;" hidden>
                <strong>🧭 Expert application submitted</strong>
                An administrator will review your application. You'll be notified once it's decided; until then you can use your account as a resident.
            </div>
        </div>
    </div>

    <script>
        const form = document.querySelector('form');
        const modal = document.getElementById('loadingModal');
        const submitBtn = form.querySelector('.submit-btn');
        const submitLabel = submitBtn.querySelector('.submit-label');

        function setSubmitting(isSubmitting) {
            submitBtn.disabled = isSubmitting;
            submitBtn.classList.toggle('is-loading', isSubmitting);
            submitBtn.setAttribute('aria-busy', isSubmitting ? 'true' : 'false');
            submitLabel.textContent = isSubmitting ? 'Signing up...' : 'Create Account';
        }

        // Clear validation error displays
        function clearErrors() {
            document.querySelectorAll('.error-message').forEach(el => el.remove());
            document.querySelectorAll('.form-input').forEach(el => el.classList.remove('error-input'));
        }

        // Display field-specific validation errors
        function displayValidationErrors(errors) {
            clearErrors();

            const fieldErrors = {
                ...errors
            };
            const passwordError = fieldErrors.password?.[0] ?? null;

            if (passwordError && !fieldErrors.password_confirmation) {
                const lowerMessage = passwordError.toLowerCase();
                if (lowerMessage.includes('confirm') || lowerMessage.includes('confirmation') || lowerMessage.includes('match')) {
                    fieldErrors.password_confirmation = [passwordError];
                }
            }

            for (const field in fieldErrors) {
                const input = form.querySelector(`[name="${field}"]`);
                if (input) {
                    input.classList.add('error-input');
                    const errorDiv = document.createElement('div');
                    errorDiv.className = 'error-message';
                    errorDiv.textContent = fieldErrors[field][0];

                    // Append to the form-group (works for both regular and password fields)
                    const formGroup = input.closest('.form-group');
                    if (formGroup) {
                        formGroup.appendChild(errorDiv);
                    }
                }
            }
        }

        function initPasswordToggles() {
            const showIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 5c-7 0-11 7-11 7s4 7 11 7 11-7 11-7-4-7-11-7zm0 12a5 5 0 110-10 5 5 0 010 10zm0-8a3 3 0 100 6 3 3 0 000-6z"/></svg>';
            const hideIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M1.39 4.22l1.41 1.41A11.94 11.94 0 001 12s4 7 11 7c2.24 0 4.33-.66 6.1-1.79l1.44 1.44 1.42-1.42L2.81 2.81 1.39 4.22zM12 17a5 5 0 01-5-5c0-.66.14-1.29.39-1.87l1.87 1.87A3 3 0 0012 15a2.99 2.99 0 002.76-1.85l1.89 1.89A4.98 4.98 0 0112 17zm1.61-3.41l-2.1-2.1A1 1 0 0111 10c0-.55.45-1 1-1 .27 0 .52.11.7.29l1.91 1.91a1.01 1.01 0 01-.0 1.39zM12 7a5 5 0 014.61 3.11l1.53-1.53A11.96 11.96 0 0012 5c-2.24 0-4.33.66-6.1 1.79l1.5 1.5A9.94 9.94 0 0112 7z"/></svg>';

            document.querySelectorAll('.password-wrapper').forEach(wrapper => {
                const input = wrapper.querySelector('input.form-input');
                const toggle = wrapper.querySelector('.password-toggle');
                if (!input || !toggle) return;

                toggle.innerHTML = showIcon;

                function updateToggleVisibility() {
                    if (input.value.trim()) {
                        toggle.style.display = 'inline-flex';
                    } else {
                        toggle.style.display = 'none';
                        input.type = 'password';
                        toggle.innerHTML = showIcon;
                        toggle.setAttribute('aria-label', 'Show password');
                        toggle.setAttribute('title', 'Show password');
                    }
                }

                input.addEventListener('input', updateToggleVisibility);
                toggle.addEventListener('click', function() {
                    const isPassword = input.type === 'password';
                    input.type = isPassword ? 'text' : 'password';
                    toggle.innerHTML = isPassword ? hideIcon : showIcon;
                    toggle.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
                    toggle.setAttribute('title', isPassword ? 'Hide password' : 'Show password');
                });

                updateToggleVisibility();
            });
        }

        // Handle form submission
        initPasswordToggles();
        const phoneInput = document.querySelector('input[name="phone"]');
        if (phoneInput) {
            // "09" is a fixed prefix; the field holds only the 9 digits after it.
            phoneInput.addEventListener('input', function(e) {
                let digits = this.value.replace(/[^0-9]/g, '');
                // Allow pasting a full number like 09123456789 or 639123456789.
                if (digits.length > 9 && digits.startsWith('09')) digits = digits.slice(2);
                else if (digits.length > 9 && digits.startsWith('639')) digits = digits.slice(3);
                this.value = digits.slice(0, 9);
            });
        }

        // ---------- Live validation while typing ----------
        const checkEmailUrl = @json(route('register.check-email'));
        const fieldInput = name => form.querySelector(`[name="${name}"]`);
        const expertToggle = document.getElementById('apply_as_expert');
        const expertFields = document.getElementById('expertFields');
        const appliesAsExpert = () => expertToggle.checked;
        const certificateExtensions = @json(\App\Models\User::EXPERT_CERTIFICATE_MIMES);
        const certificateMaxBytes = {{ \App\Models\User::EXPERT_CERTIFICATE_MAX_KB }} * 1024;
        const certificateInput = fieldInput('expert_certificate');
        const certificateText = document.getElementById('certificateText');

        certificateInput.addEventListener('change', () => {
            const file = certificateInput.files[0];
            certificateText.textContent = file ? file.name : 'Choose a file';
            certificateInput.closest('.certificate-drop').classList.toggle('has-file', !!file);
            // A picked file is checked right away; the field counts as touched from here on.
            touched.add('expert_certificate');
            validateField('expert_certificate');
        });

        expertToggle.addEventListener('change', () => {
            expertFields.hidden = !appliesAsExpert();
            if (appliesAsExpert()) {
                fieldInput('organization').focus();
            } else {
                ['organization', 'expert_qualifications', 'expert_certificate'].forEach(name => {
                    touched.delete(name);
                    setFieldError(fieldInput(name), null);
                });
            }
        });

        function setFieldError(input, message) {
            const formGroup = input.closest('.form-group');
            if (!formGroup) return;
            let errorDiv = formGroup.querySelector('.error-message');
            if (!message) {
                input.classList.remove('error-input');
                input.removeAttribute('aria-invalid');
                errorDiv?.remove();
                return;
            }
            input.classList.add('error-input');
            input.setAttribute('aria-invalid', 'true');
            if (!errorDiv) {
                errorDiv = document.createElement('div');
                errorDiv.className = 'error-message';
                errorDiv.setAttribute('role', 'alert');
                formGroup.appendChild(errorDiv);
            }
            errorDiv.textContent = message;
        }

        // Password requirements, shown as a live checklist under the field.
        function passwordRuleResults(value) {
            return {
                length: value.length >= 8,
                upper: /[A-Z]/.test(value),
                lower: /[a-z]/.test(value),
                number: /[0-9]/.test(value),
            };
        }

        function updatePasswordRules(showUnmet) {
            const results = passwordRuleResults(fieldInput('password').value);
            document.querySelectorAll('#passwordRules li').forEach(item => {
                const met = !!results[item.dataset.rule];
                item.classList.toggle('met', met);
                item.classList.toggle('unmet', !met && showUnmet);
            });
            updatePasswordRulesVisibility();
        }

        // Show the checklist only while the password is being entered, or while a
        // password that was already typed still misses a requirement.
        const passwordWrapper = fieldInput('password').closest('.password-wrapper');

        function updatePasswordRulesVisibility() {
            const input = fieldInput('password');
            const results = passwordRuleResults(input.value);
            const allMet = Object.values(results).every(Boolean);
            const editing = passwordWrapper.contains(document.activeElement);
            const show = editing || (input.value !== '' && !allMet && touched.has('password'));
            document.getElementById('passwordRules').classList.toggle('is-visible', show);
        }

        passwordWrapper.addEventListener('focusin', updatePasswordRulesVisibility);
        // Wait for focus to settle so clicking the show/hide button doesn't flicker the list.
        passwordWrapper.addEventListener('focusout', () => setTimeout(updatePasswordRulesVisibility, 0));

        // Client-side rules (the server still validates everything on submit).
        const validators = {
            first_name: value => value.trim() ? null : 'First name is required.',
            last_name: value => value.trim() ? null : 'Last name is required.',
            suffix: value => (!value.trim() || /^[\p{L}.\s]+$/u.test(value.trim()))
                ? null
                : 'Suffix can only contain letters and periods (e.g. Jr., Sr., III).',
            email: value => {
                const email = value.trim();
                if (!email) return 'Email address is required.';
                return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ? null : 'Please enter a valid email address.';
            },
            phone: value => (!value || /^[0-9]{9}$/.test(value)) ? null : 'Enter the 9 digits after 09 (e.g. 09123456789).',
            password: value => {
                if (!value) return 'Password is required.';
                const rules = passwordRuleResults(value);
                // The checklist below the fields shows which requirement is missing.
                return (rules.length && rules.upper && rules.lower && rules.number)
                    ? null
                    : 'Password does not meet all requirements.';
            },
            password_confirmation: value => {
                if (!value) return 'Please confirm your password.';
                return value === fieldInput('password').value ? null : 'Password confirmation does not match.';
            },
            organization: value => (!appliesAsExpert() || value.trim())
                ? null
                : 'Organization or affiliation is required for an expert application.',
            // Optional: the uploaded certificate is the proof of expertise.
            expert_qualifications: value => (!appliesAsExpert() || value.length <= 2000)
                ? null
                : 'Qualifications must be 2000 characters or fewer.',
            expert_certificate: () => {
                if (!appliesAsExpert()) return null;
                const file = fieldInput('expert_certificate').files[0];
                if (!file) return 'Upload a certificate or proof of expertise for your expert application.';
                const extension = (file.name.split('.').pop() || '').toLowerCase();
                if (!certificateExtensions.includes(extension)) return 'The certificate must be a PDF, JPG, or PNG file.';
                return file.size <= certificateMaxBytes ? null : 'The certificate must be 5 MB or smaller.';
            },
            terms: () => fieldInput('terms').checked
                ? null
                : 'You must agree to the Terms and Conditions to create an account.',
        };

        // A field only shows "required"/format errors after the user has left it once,
        // so they are not warned while still typing for the first time.
        const touched = new Set();
        let emailTakenMessage = null;
        let emailCheckTimer = null;
        let emailCheckController = null;

        function validateField(name) {
            const input = fieldInput(name);
            if (!input || !validators[name]) return true;
            let message = validators[name](input.value);
            if (!message && name === 'email' && emailTakenMessage) message = emailTakenMessage;
            if (name === 'password') updatePasswordRules(true);
            setFieldError(input, message);
            return !message;
        }

        function scheduleEmailCheck() {
            clearTimeout(emailCheckTimer);
            emailCheckController?.abort();
            emailTakenMessage = null;
            const email = fieldInput('email').value.trim();
            if (validators.email(email)) return; // Only ask the server about well-formed emails.

            emailCheckTimer = setTimeout(() => {
                emailCheckController = new AbortController();
                fetch(`${checkEmailUrl}?email=${encodeURIComponent(email)}`, {
                        headers: { 'Accept': 'application/json' },
                        signal: emailCheckController.signal,
                    })
                    .then(response => response.ok ? response.json() : null)
                    .then(data => {
                        if (!data || fieldInput('email').value.trim() !== email) return;
                        emailTakenMessage = data.available ? null : (data.message || null);
                        if (emailTakenMessage) {
                            touched.add('email');
                        }
                        if (touched.has('email')) validateField('email');
                    })
                    .catch(error => {
                        if (error.name !== 'AbortError') console.warn('Email check failed:', error);
                    });
            }, 500);
        }

        Object.keys(validators).forEach(name => {
            const input = fieldInput(name);
            if (!input) return;

            input.addEventListener('input', () => {
                if (name === 'email') scheduleEmailCheck();
                if (name === 'password') updatePasswordRules(touched.has('password'));
                if (touched.has(name)) validateField(name);
                if (name === 'password' && touched.has('password_confirmation')) {
                    validateField('password_confirmation');
                }
            });

            input.addEventListener('blur', () => {
                // A checkbox is only checked on submit, not when the user tabs past it.
                if (input.type === 'checkbox') return;
                // Don't nag about an untouched empty field when the user just tabs past it.
                if (!input.value && !touched.has(name)) return;
                touched.add(name);
                validateField(name);
            });
        });

        // Keep server-rendered errors (non-JS fallback) in sync once the user edits the field.
        form.querySelectorAll('.form-input').forEach(input => {
            if (input.parentElement.closest('.form-group')?.querySelector('.error-message')) {
                touched.add(input.name);
            }
        });

        function validateAll() {
            let firstInvalid = null;
            Object.keys(validators).forEach(name => {
                touched.add(name);
                if (!validateField(name) && !firstInvalid) firstInvalid = fieldInput(name);
            });
            firstInvalid?.focus();
            return !firstInvalid;
        }

        form.addEventListener('submit', function(e) {
            e.preventDefault(); // Prevent default submission
            if (!validateAll()) return;
            clearErrors();

            // Show loading state on the submit button
            setSubmitting(true);

            // Submit form via AJAX
            const formData = new FormData(this);
            const csrfToken = document.querySelector('input[name="_token"]').value;

            fetch(this.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                })
                .then(async response => {
                    const contentType = response.headers.get('content-type') || '';
                    const body = contentType.includes('application/json') ? await response.json() : null;

                    if (response.ok) {
                        return body;
                    }

                    // Handle validation errors (422 status)
                    if (response.status === 422 && body?.errors) {
                        displayValidationErrors(body.errors);
                        throw new Error('Please fix the errors above and try again.');
                    }

                    const serverMessage = body?.message || response.statusText || 'Registration failed';
                    throw new Error(serverMessage);
                })
                .then(data => {
                    // Only show modal if registration succeeded
                    document.getElementById('expertPendingInfo').hidden = !appliesAsExpert();
                    modal.classList.add('active');
                    // Modal stays showing - user must verify email
                })
                .catch(error => {
                    console.error('Error:', error);
                    // On error, hide modal and re-enable form
                    modal.classList.remove('active');
                    setSubmitting(false);

                    // Only show alert if validation errors weren't displayed inline
                    if (!error.message.includes('errors above')) {
                        alert(`Registration failed. ${error.message}`);
                    }
                });
        });
    </script>
    <script>
        // In the installed app there are no tabs: a new-tab link either opens outside the app or replaces it.
        // Open the terms in the same window instead; their "Back to sign up" goes back to this form.
        (() => {
            const installedApp = window.matchMedia('(display-mode: standalone)').matches
                || window.matchMedia('(display-mode: fullscreen)').matches
                || window.matchMedia('(display-mode: minimal-ui)').matches
                || window.navigator.standalone === true;
            if (!installedApp) return;
            document.querySelectorAll('a[href*="/terms"][target="_blank"]').forEach(link => link.removeAttribute('target'));
        })();
    </script>
    @include('partials.theme-toggle', ['floating' => true])
</body>

</html>