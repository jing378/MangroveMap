@php
    // Shown as the contact address in section 15. Set MAIL_FROM_ADDRESS to the project's real inbox.
    $contactEmail = config('mail.from.address');
    $lastUpdated = 'November 12, 2026';
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    @include('partials.theme')
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Terms and Conditions - MangroveMap</title>
    <link rel="icon" type="image/png" href="/favicon-round.png" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet" />
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Manrope', system-ui, -apple-system, Segoe UI, Tahoma, Geneva, Verdana, sans-serif;
            color: var(--fg-1a2e1a, #1a2e1a);
            line-height: 1.65;
            background: radial-gradient(900px 500px at 10% 0%, rgba(16, 185, 129, 0.12), transparent 55%),
                radial-gradient(900px 500px at 90% 10%, rgba(59, 130, 246, 0.08), transparent 55%),
                var(--bg-f5f7f6, #f5f7f6);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            overflow-x: clip;
        }

        .terms-header {
            background: linear-gradient(135deg, #0b3a2b 0%, #0f3a45 100%);
            color: #fff;
            padding: 40px 20px 36px;
        }

        .terms-header-inner,
        .terms-main {
            max-width: 860px;
            margin: 0 auto;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: rgba(226, 232, 240, 0.9);
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .back-link:hover {
            color: #fff;
        }

        .terms-header h1 {
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.2;
        }

        .terms-header p {
            margin-top: 8px;
            font-size: 14px;
            color: rgba(226, 232, 240, 0.9);
        }

        .terms-main {
            padding: 28px 20px 56px;
        }

        .terms-card {
            background: rgba(var(--bg-ffffff-rgb, 255, 255, 255), 0.9);
            border: 1px solid rgba(148, 163, 184, 0.45);
            border-radius: 18px;
            box-shadow: 0 18px 44px rgba(15, 23, 42, 0.08);
            padding: 32px 36px;
        }

        .terms-intro {
            font-size: 15px;
            color: var(--fg-365a45, #365a45);
            padding-bottom: 20px;
            margin-bottom: 8px;
            border-bottom: 1px solid var(--bd-e2e8e4, #e2e8e4);
        }

        .toc {
            margin: 18px 0 8px;
            padding: 16px 20px;
            background: var(--bg-edf7f2, #edf7f2);
            border: 1px solid var(--bd-b0e0c0, #b0e0c0);
            border-radius: 12px;
        }

        .toc strong {
            display: block;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--fg-365a45, #365a45);
            margin-bottom: 8px;
        }

        .toc ol {
            columns: 2;
            column-gap: 28px;
            padding-left: 20px;
            font-size: 13.5px;
        }

        .toc a {
            color: var(--fg-1e7a4f, #1e7a4f);
            text-decoration: none;
        }

        .toc a:hover {
            text-decoration: underline;
        }

        section {
            padding-top: 24px;
            scroll-margin-top: 16px;
        }

        h2 {
            font-size: 18px;
            font-weight: 800;
            color: var(--fg-1a2e1a, #1a2e1a);
            margin-bottom: 8px;
        }

        p,
        li {
            font-size: 14.5px;
            color: var(--fg-2f4a3a, #2f4a3a);
        }

        p+p,
        p+ul,
        ul+p {
            margin-top: 10px;
        }

        section ul {
            padding-left: 22px;
        }

        section li+li {
            margin-top: 5px;
        }

        .note {
            margin-top: 12px;
                        padding: 12px 14px;
            border: 1px solid var(--bd-cfe9da, #cfe9da);
            background: var(--bg-f3faf6, #f3faf6);
            border-radius: 10px;
        }

        a {
            color: var(--fg-1e7a4f, #1e7a4f);
        }

        .terms-footer {
            text-align: center;
            margin-top: 22px;
            font-size: 13px;
            color: var(--fg-7a8a7f, #7a8a7f);
        }

        /* ---------- Sliding animations ---------- */
        html {
            scroll-behavior: smooth;
        }

        .terms-header {
            overflow: hidden;
        }

        /* Header text slides down, the card slides up, the contents list slides in item by item. */
        .terms-header-inner > * {
            animation: termsSlideDown .7s cubic-bezier(.16, 1, .3, 1) backwards;
        }

        .terms-header-inner > :nth-child(2) { animation-delay: .08s; }
        .terms-header-inner > :nth-child(3) { animation-delay: .16s; }

        .terms-card {
            animation: termsSlideUp .8s cubic-bezier(.16, 1, .3, 1) .15s backwards;
        }

        .toc li {
            animation: termsSlideRight .55s cubic-bezier(.16, 1, .3, 1) backwards;
            animation-delay: calc(.35s + var(--i, 0) * 40ms);
        }

        .toc a {
            display: inline-block;
            transition: transform .2s ease;
        }

        .toc a:hover {
            transform: translateX(4px);
        }

        @keyframes termsSlideDown {
            from { opacity: 0; transform: translateY(-18px); }
        }

        @keyframes termsSlideUp {
            from { opacity: 0; transform: translateY(40px); }
        }

        @keyframes termsSlideRight {
            from { opacity: 0; transform: translateX(-16px); }
        }

        /* Sections slide in as they scroll into view, alternating sides (classes added in JS). */
        .js-slide section {
            opacity: 0;
            transform: translateX(-36px);
            transition: opacity .7s ease, transform .7s cubic-bezier(.16, 1, .3, 1);
        }

        .js-slide section:nth-of-type(even) {
            transform: translateX(36px);
        }

        .js-slide section.is-in {
            opacity: 1;
            transform: none;
        }

        /* The heading you jumped to from the contents gets a sweeping underline. */
        h2 {
            position: relative;
            display: inline-block;
        }

        h2::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: -3px;
            height: 3px;
            border-radius: 3px;
            background: linear-gradient(90deg, #1e9e62, #4ade80);
            transform: scaleX(0);
            transform-origin: 0 50%;
        }

        section.is-target h2::after {
            animation: termsUnderline 1.8s cubic-bezier(.16, 1, .3, 1);
        }

        @keyframes termsUnderline {
            0% { transform: scaleX(0); transform-origin: 0 50%; }
            35% { transform: scaleX(1); transform-origin: 0 50%; }
            65% { transform: scaleX(1); transform-origin: 100% 50%; }
            100% { transform: scaleX(0); transform-origin: 100% 50%; }
        }

        /* Reading progress bar. */
        .terms-progress {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 3px;
            transform-origin: 0 50%;
            transform: scaleX(var(--progress, 0));
            background: linear-gradient(90deg, #1e9e62, #4ade80);
            z-index: 50;
            pointer-events: none;
        }

        @media (prefers-reduced-motion: reduce) {
            html {
                scroll-behavior: auto;
            }

            *,
            *::before,
            *::after {
                animation: none !important;
                transition: none !important;
            }

            .js-slide section {
                opacity: 1;
                transform: none;
            }
        }

        @media (max-width: 640px) {
            /* Narrow screens: slide up instead of sideways so nothing pokes past the edge. */
            .js-slide section,
            .js-slide section:nth-of-type(even) {
                transform: translateY(24px);
            }

            .js-slide section.is-in {
                transform: none;
            }
        }

        @media (max-width: 640px) {
            .terms-header h1 {
                font-size: 24px;
            }

            .terms-card {
                padding: 22px 18px;
            }

            .toc ol {
                columns: 1;
            }
        }

        @media print {
            body {
                background: var(--bg-ffffff, #fff);
            }

            .terms-header {
                background: none;
                color: var(--fg-000000, #000);
                padding-bottom: 0;
            }

            .terms-header p {
                color: var(--fg-333333, #333);
            }

            .back-link,
            .toc,
            .terms-progress {
                display: none;
            }

            /* Print everything, unanimated. */
            .js-slide section {
                opacity: 1 !important;
                transform: none !important;
            }

            .terms-card {
                border: none;
                box-shadow: none;
                padding: 0;
            }
        }
    </style>
    @include('partials.scrollbar-styles')
</head>

<body>
    <header class="terms-header">
        <div class="terms-header-inner">
            {{-- Opened from the sign-up form (?from=register, in a new tab): Back returns to sign-up. --}}
            @php
                $fromRegister = request()->query('from') === 'register';
                $backUrl = $fromRegister
                    ? route('register')
                    : (url()->previous() !== url()->current() ? url()->previous() : url('/'));
            @endphp
            <a class="back-link" href="{{ $backUrl }}" @if ($fromRegister) data-back-to-register @endif>
                <svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="M12.5 16.25L5.75 9.5L12.5 2.75" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                {{ $fromRegister ? 'Back to sign up' : 'Back' }}
            </a>
            <h1>Terms and Conditions</h1>
            <p>Web-Based Mangrove Extent Mapping, Genus Classification, and Expert-Based Planting Suitability Recommendation System &middot; Last updated {{ $lastUpdated }}</p>
        </div>
    </header>

    <main class="terms-main">
        <article class="terms-card">
            <p class="terms-intro">
                These Terms and Conditions ("Terms") govern your use of MangroveMap (the "System"), a web platform for
                mapping mangrove areas in Southern Leyte, Philippines, classifying mangrove genera, and sharing
                expert-based planting suitability recommendations. By creating an account or using the System, you
                agree to these Terms. If you do not agree, please do not use the System.
            </p>

            <nav class="toc" aria-label="Contents">
                <strong>Contents</strong>
                <ol>
                    <li><a href="#about">About the System</a></li>
                    <li><a href="#accounts">Accounts and Eligibility</a></li>
                    <li><a href="#roles">User Roles</a></li>
                    <li><a href="#contributions">Delineations and Contributions</a></li>
                    <li><a href="#imagery">Drone Imagery Uploads</a></li>
                    <li><a href="#ai">AI Segmentation and Classification</a></li>
                    <li><a href="#recommendations">Planting Recommendations</a></li>
                    <li><a href="#acceptable-use">Acceptable Use</a></li>
                    <li><a href="#privacy">Privacy, Personal Data, and Cookies</a></li>
                    <li><a href="#moderation">Review, Moderation, and Removal</a></li>
                    <li><a href="#ip">Intellectual Property</a></li>
                    <li><a href="#disclaimer">Disclaimers</a></li>
                    <li><a href="#liability">Limitation of Liability</a></li>
                    <li><a href="#changes">Changes and Governing Law</a></li>
                    <li><a href="#contact">Contact</a></li>
                </ol>
            </nav>

            <section id="about">
                <h2>1. About the System</h2>
                <p>
                    The System lets registered users draw mangrove delineation polygons on a map, upload drone
                    orthomosaic imagery for automated mangrove segmentation, and view mangrove extent, genus, and
                    planting suitability information. Experts review contributions and give recommendations, and
                    administrators manage accounts, map layers, and the AI models used by the System.
                </p>
                <p>
                    The System supports mangrove research, conservation, and community participation. It is not an
                    official government registry, and nothing in it replaces the maps, surveys, or decisions of the
                    Department of Environment and Natural Resources (DENR), local government units, or other
                    authorities.
                </p>
            </section>

            <section id="accounts">
                <h2>2. Accounts and Eligibility</h2>
                <ul>
                    <li>You must give accurate and complete information when you register, including your real name
                        and a working email address, and keep it up to date.</li>
                    <li>You must verify your email address before you can use the System's mapping features.</li>
                    <li>If you are under 18, you may use the System only with the consent and supervision of a parent,
                        guardian, or teacher.</li>
                    <li>You are responsible for keeping your password confidential and for all activity under your
                        account. Tell an administrator right away if you think your account has been used without your
                        permission.</li>
                    <li>Each person may hold only one account. Accounts may not be shared, sold, or transferred.</li>
                </ul>
            </section>

            <section id="roles">
                <h2>3. User Roles</h2>
                <p>The System has three roles:</p>
                <ul>
                    <li><strong>Residents</strong> can view the map, submit delineations for expert review, revise
                        rejected submissions, and upload drone imagery.</li>
                    <li><strong>Experts</strong> are mangrove specialists who approve or reject delineations, record
                        yearly observations, and give planting recommendations.</li>
                    <li><strong>Administrators</strong> manage users, expert applications, map layers, activity logs,
                        and AI models.</li>
                </ul>
                <p>
                    You may apply for an expert account when you register. Your organization and qualifications are
                    reviewed by an administrator, who may approve or reject the application at their discretion. Until
                    it is approved, your account remains a resident account. Experts must give honest, good-faith
                    reviews and recommendations within their area of expertise, and must disclose any conflict of
                    interest that could affect a review.
                </p>
            </section>

            <section id="contributions">
                <h2>4. Delineations and Contributions</h2>
                <ul>
                    <li>Delineations you submit should reflect your honest, best-effort observation of mangrove areas.
                        Do not submit polygons you know to be false or misleading.</li>
                    <li>Submissions are reviewed by experts and may be approved, rejected, or edited. A rejection is
                        not a penalty, and you may revise and resubmit a rejected delineation.</li>
                    <li>The System keeps the revision history of delineations and observations so that changes can be
                        traced.</li>
                    <li><strong>Approved delineations are public.</strong> They appear on the System's public map,
                        together with the name of the contributor, and may be visible to anyone who visits the
                        System.</li>
                    <li>The System automatically labels your polygons with a barangay and municipality based on their
                        location. These labels are approximate.</li>
                </ul>
            </section>

            <section id="imagery">
                <h2>5. Drone Imagery Uploads</h2>
                <ul>
                    <li>Upload only imagery that you captured yourself or that you have permission to use and share.
                    </li>
                    <li>You are responsible for following the laws that apply to your drone flights, including the
                        rules of the Civil Aviation Authority of the Philippines (CAAP) and any permits needed for
                        protected areas.</li>
                    <li>Do not upload imagery that shows people, homes, or private property in a way that invades
                        privacy, or imagery unrelated to mangrove mapping.</li>
                    <li>Uploaded files are stored privately. Until the imagery is approved, the processed imagery and
                        the AI results (mangrove areas, genus suggestion and tree canopies) are available only to you,
                        to experts, and to administrators. When you confirm it, the mangrove areas are submitted as a
                        delineation and go through the normal review process. Once that delineation is approved, the
                        imagery and its AI results appear on the System's maps, including the public map. Imagery
                        uploaded by an expert is published as soon as it is processed.</li>
                    <li>Files uploaded to the Tile Explorer are used only to make tiles for you to download. They are
                        never added to the map or sent for review, and only you can see them.</li>
                    <li>Processing large files can take a long time and may fail. The System may limit file size and
                        the number of uploads, and does not guarantee that every file can be processed.</li>
                </ul>
            </section>

            <section id="ai">
                <h2>6. AI Segmentation and Classification</h2>
                <p>
                    The System uses machine-learning models to detect mangrove areas in imagery and to classify
                    mangrove genera. These results are generated automatically and can be wrong. They are offered as
                    drafts and aids, not as verified facts.
                </p>
                <p>
                    You should check AI-generated boundaries before you confirm them. AI output becomes part of the
                    shared map only after it has been confirmed and reviewed.
                </p>
            </section>

            <section id="recommendations">
                <h2>7. Planting Recommendations</h2>
                <p>
                    Planting suitability recommendations reflect the opinion of the reviewing expert based on the
                    information available to them. They are advisory only.
                </p>
                <div class="note">
                    A recommendation in the System is <strong>not</strong> a permit or authorization to plant, cut,
                    clear, or develop any area. Mangrove areas are generally protected under Philippine law. Before
                    any planting or rehabilitation activity, coordinate with the DENR (CENRO/PENRO), the local
                    government unit, and the affected community, and secure any required permits.
                </div>
            </section>

            <section id="acceptable-use">
                <h2>8. Acceptable Use</h2>
                <p>You agree not to:</p>
                <ul>
                    <li>submit false, misleading, offensive, or unlawful content;</li>
                    <li>impersonate another person or misrepresent your qualifications or affiliation;</li>
                    <li>use the System to plan or justify illegal cutting, conversion, reclamation, or other harm to
                        mangrove areas;</li>
                    <li>try to access accounts, files, or pages that you are not authorized to see;</li>
                    <li>upload malware or files designed to disrupt the System;</li>
                    <li>overload the System with automated requests, scraping, or repeated large uploads;</li>
                    <li>copy, resell, or republish data from the System in a way that breaks these Terms or the
                        rights of other contributors.</li>
                </ul>
            </section>

            <section id="privacy">
                <h2>9. Privacy, Personal Data, and Cookies</h2>
                <p>
                    The System processes personal data in line with the Data Privacy Act of 2012 (Republic Act No.
                    10173). We collect:
                </p>
                <ul>
                    <li><strong>Account information:</strong> your name, email address, optional contact number, and
                        password (stored only in encrypted, hashed form).</li>
                    <li><strong>Expert application information:</strong> your organization and qualifications, if you
                        apply.</li>
                    <li><strong>Contributions:</strong> the delineations, observations, recommendations, and imagery
                        you submit, with their dates and locations.</li>
                    <li><strong>Activity logs:</strong> the actions you take in the System, together with your IP
                        address and browser information, kept for security and auditing.</li>
                </ul>
                <p>
                    We use this data to run the System, verify accounts, review contributions, notify you about your
                    submissions, keep the System secure, and support mangrove research and conservation. We do not
                    sell your personal data. Approved delineations show your name publicly, as described in Section 4.
                    Contributions and imagery may be used to evaluate and improve the System's mapping and AI models.
                </p>
                <p>
                    You may ask to access, correct, or delete your personal data by contacting us (see Section 15).
                    Some records, such as approved delineations and activity logs, may be kept after an account is
                    deleted where they are needed for the integrity of the map or for security.
                </p>
                <p id="cookies">
                    <strong>Cookies.</strong> The System uses only the cookies it needs to work: a session cookie
                    that keeps you signed in while you use the System, and a security cookie that protects forms
                    from cross-site request forgery. If you tick <em>Remember Me</em> when signing in, we also set a
                    cookie that keeps you signed in on that device until you log out. We do not use cookies for
                    advertising, analytics, or tracking. Your light or dark display preference is saved in your
                    browser's local storage and is not sent to us.
                </p>
            </section>

            <section id="moderation">
                <h2>10. Review, Moderation, and Removal</h2>
                <p>
                    Experts and administrators may approve, reject, edit, hide, or delete delineations, imagery, and
                    other content to keep the map accurate and safe. Administrators may change a user's role, or
                    suspend or delete an account, if the user breaks these Terms or misuses the System. Where
                    practical, we will tell you why.
                </p>
                <p>You may stop using the System at any time and may ask an administrator to delete your account.</p>
            </section>

            <section id="ip">
                <h2>11. Intellectual Property</h2>
                <p>
                    You keep ownership of the content and imagery you submit. By submitting it, you give the System
                    and its operators a non-exclusive, royalty-free license to store, process, display, and share it
                    within the System and for mangrove research, education, and conservation purposes, including
                    showing approved delineations and drone imagery on the public map.
                </p>
                <p>
                    The System's software, design, and compiled map data belong to its developers and operators.
                    Basemaps and other third-party data shown in the System remain the property of their providers
                    and are subject to their own terms.
                </p>
            </section>

            <section id="disclaimer">
                <h2>12. Disclaimers</h2>
                <p>
                    The System is provided "as is" and "as available". Maps, boundaries, area figures, AI results, and
                    recommendations may be incomplete, out of date, or inaccurate. Do not use them as the sole basis
                    for legal, land-ownership, boundary, navigation, or safety decisions. We do not guarantee that
                    the System will always be available, free of errors, or free of data loss, so keep your own
                    copies of important files.
                </p>
            </section>

            <section id="liability">
                <h2>13. Limitation of Liability</h2>
                <p>
                    To the extent allowed by law, the System's developers, operators, and reviewing experts are not
                    liable for any loss or damage arising from your use of, or reliance on, the System or its
                    content, including decisions made based on maps, AI output, or recommendations.
                </p>
            </section>

            <section id="changes">
                <h2>14. Changes and Governing Law</h2>
                <p>
                    We may update these Terms from time to time. The "Last updated" date at the top shows when they
                    last changed. If you continue to use the System after a change, you accept the updated Terms.
                </p>
                <p>These Terms are governed by the laws of the Republic of the Philippines.</p>
            </section>

            <section id="contact">
                <h2>15. Contact</h2>
                <p>
                    For questions about these Terms, data privacy requests, or to report misuse, contact the System
                    administrators
                    @if ($contactEmail)
                        at <!--email_off--><a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a><!--/email_off-->.
                    @else
                        through the System.
                    @endif
                </p>
            </section>
        </article>

        <p class="terms-footer">&copy; {{ date('Y') }} MangroveMap. Empowering coastal communities through spatial science.</p>
    </main>
    @include('partials.theme-toggle', ['floating' => true])

    <div class="terms-progress" id="termsProgress" aria-hidden="true"></div>
    <script>
        // "Back to sign up" returns to the sign-up form with what the user already typed:
        // - came here from sign-up in this window (always the case in the installed app): go back in history;
        // - a separate browser tab opened by sign-up: close it, which shows the sign-up tab again;
        // - otherwise (or if the browser refuses): the link's href opens the sign-up page.
        // Never window.close() in the installed app: there the window is the app itself, so it would exit.
        document.querySelector('[data-back-to-register]')?.addEventListener('click', event => {
            const link = event.currentTarget;
            const installedApp = window.matchMedia('(display-mode: standalone)').matches
                || window.matchMedia('(display-mode: fullscreen)').matches
                || window.matchMedia('(display-mode: minimal-ui)').matches
                || window.navigator.standalone === true;
            let cameFromSignUp = false;
            try {
                cameFromSignUp = document.referrer !== '' && new URL(document.referrer).pathname === new URL(link.href).pathname;
            } catch (e) { /* no usable referrer */ }

            if (cameFromSignUp && window.history.length > 1) {
                event.preventDefault();
                window.history.back();
                return;
            }
            if (installedApp || window.history.length > 1) return; // follow the link

            event.preventDefault();
            window.close();
            setTimeout(() => { window.location.href = link.href; }, 300); // still open: close was refused
        });
    </script>
    <script>
        // Sliding sections, contents links that highlight their section, and the reading progress bar.
        (() => {
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const sections = [...document.querySelectorAll('.terms-card section')];

            document.querySelectorAll('.toc li').forEach((item, index) => item.style.setProperty('--i', index));

            if (!reduceMotion && 'IntersectionObserver' in window) {
                document.documentElement.classList.add('js-slide');
                const observer = new IntersectionObserver(entries => {
                    entries.forEach(entry => {
                        if (!entry.isIntersecting) return;
                        entry.target.classList.add('is-in');
                        observer.unobserve(entry.target);
                    });
                }, { threshold: 0.08, rootMargin: '0px 0px -30px 0px' });
                sections.forEach(section => observer.observe(section));
            }

            function highlight(section) {
                section.classList.add('is-in');
                section.classList.remove('is-target');
                void section.offsetWidth; // replay when the same link is clicked again
                section.classList.add('is-target');
                clearTimeout(section._targetTimer);
                section._targetTimer = setTimeout(() => section.classList.remove('is-target'), 1900);
            }

            document.querySelectorAll('.toc a').forEach(link => {
                link.addEventListener('click', event => {
                    const section = document.querySelector(link.getAttribute('href'));
                    if (!section) return;
                    // Scroll without adding a history entry: otherwise every contents click is one more step
                    // that Back (the browser's, or "Back to sign up") has to undo before leaving the page.
                    event.preventDefault();
                    section.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                    history.replaceState(history.state, '', link.getAttribute('href'));
                    // Underline once the smooth scroll has mostly arrived.
                    setTimeout(() => highlight(section), reduceMotion ? 0 : 450);
                });
            });

            if (location.hash) {
                const section = document.getElementById(location.hash.slice(1));
                if (section && sections.includes(section)) setTimeout(() => highlight(section), 400);
            }

            const progress = document.getElementById('termsProgress');
            let ticking = false;
            function updateProgress() {
                ticking = false;
                const max = document.documentElement.scrollHeight - window.innerHeight;
                progress.style.setProperty('--progress', max > 0 ? Math.min(1, window.scrollY / max) : 0);
            }
            window.addEventListener('scroll', () => {
                if (!ticking) {
                    ticking = true;
                    requestAnimationFrame(updateProgress);
                }
            }, { passive: true });
            updateProgress();
        })();
    </script>
</body>

</html>
