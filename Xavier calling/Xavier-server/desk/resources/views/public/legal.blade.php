<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Xavier College of Hotel Management</title>
    <link rel="icon" href="/images/xchm-logo.png?v=3" type="image/png">
    <style>
        :root {
            --midnight: #0e1b2e;
            --emerald: #0a6234;
            --emerald-soft: #edf7f2;
            --honey: #f3d187;
            --bg: #f3f5f8;
            --ink: #1c2430;
            --muted: #5b697c;
            --line: #e4eaf2;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--ink);
            line-height: 1.58;
        }
        .legal-top {
            background: #fff;
            border-bottom: 1px solid var(--line);
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .legal-top-in {
            max-width: 860px;
            margin: 0 auto;
            padding: 12px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .legal-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .legal-brand img { height: 40px; width: auto; display: block; }
        .legal-nav { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .legal-pill {
            display: inline-flex;
            align-items: center;
            padding: 7px 13px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            color: var(--muted);
            background: #f1f5f9;
        }
        .legal-pill.is-active { background: var(--midnight); color: #fff; }
        .legal-wrap {
            max-width: 860px;
            margin: 0 auto;
            padding: 22px 18px 44px;
        }
        .legal-hero {
            background: linear-gradient(135deg, var(--midnight) 0%, #103b2a 100%);
            color: #fff;
            border-radius: 22px;
            padding: 24px 22px;
            margin-bottom: 18px;
        }
        .legal-hero h1 { margin: 0 0 6px; font-size: 26px; letter-spacing: -0.02em; }
        .legal-hero p { margin: 0; color: rgba(255,255,255,.82); font-size: 14px; }
        .legal-badge {
            display: inline-block;
            margin-top: 12px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            background: rgba(255,255,255,.12);
            color: var(--honey);
        }
        .legal-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 18px 20px;
            margin-bottom: 12px;
        }
        .legal-card h2 {
            margin: 0 0 10px;
            font-size: 16px;
            color: var(--midnight);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .legal-num {
            display: inline-grid;
            place-items: center;
            width: 24px;
            height: 24px;
            border-radius: 8px;
            background: var(--emerald-soft);
            color: var(--emerald);
            font-size: 12px;
            font-weight: 800;
            flex: none;
        }
        .legal-card ul { margin: 0; padding-left: 20px; color: #475569; font-size: 14px; }
        .legal-card li + li { margin-top: 7px; }
        .legal-foot {
            margin-top: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            font-size: 12.5px;
            color: var(--muted);
        }
        .legal-foot a { color: var(--emerald); font-weight: 700; text-decoration: none; }
        .legal-foot a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<header class="legal-top">
    <div class="legal-top-in">
        <a class="legal-brand" href="/login">
            <img src="/images/xchm-logo.png?v=3" alt="Xavier College of Hotel Management">
        </a>
        <nav class="legal-nav" aria-label="Legal navigation">
            <a class="legal-pill {{ $active === 'privacy' ? 'is-active' : '' }}" href="/privacy-policy">Privacy Policy</a>
            <a class="legal-pill {{ $active === 'terms' ? 'is-active' : '' }}" href="/terms-and-conditions">Terms &amp; Conditions</a>
            <a class="legal-pill" href="/login">Staff Login</a>
        </nav>
    </div>
</header>
<main class="legal-wrap">
    @if ($active === 'privacy')
        <section class="legal-hero">
            <h1>Privacy Policy</h1>
            <p>How {{ $college }} collects, uses, and safeguards student enquiries, call logs, and staff profile data.</p>
            <span class="legal-badge">Effective: December 2026 · {{ $city }}</span>
        </section>

        <article class="legal-card">
            <h2><span class="legal-num">1</span> Information We Collect</h2>
            <ul>
                <li><strong>Student Applicant Records:</strong> Name, mobile number, city, course interest, enquiry source, language preference, follow-up schedules, and counselling notes submitted on official enquiry forms or WhatsApp/voice channels.</li>
                <li><strong>Authorised Staff Data:</strong> Name, work email, phone number, role permissions, duty availability status, and optional staff profile photo uploaded inside the mobile or web desk app.</li>
            </ul>
        </article>
        <article class="legal-card">
            <h2><span class="legal-num">2</span> App Permissions &amp; Calling Data</h2>
            <ul>
                <li><strong>SIM Phone Calls (Android App):</strong> Triggered only when an authorised counsellor taps Phone Call to dial a student directly.</li>
                <li><strong>Camera &amp; Photo Gallery:</strong> Accessed only when you choose to upload or replace your staff profile photo.</li>
                <li><strong>Voice &amp; AI Call Transcripts:</strong> Call outcomes, durations, audio links, and transcripts are maintained strictly for admission guidance, follow-up continuity, and institutional audit.</li>
            </ul>
        </article>
        <article class="legal-card">
            <h2><span class="legal-num">3</span> Data Usage &amp; Protection</h2>
            <ul>
                <li>Data is used exclusively for official admissions counselling for the 2026–27 academic intake at {{ $college }} ({{ $city }}).</li>
                <li>Personal contact numbers and enquiry records are never sold or disclosed to external marketing brokers.</li>
                <li>Access is restricted via administrator-approved accounts, role-scoped lead queries, and bearer token authentication.</li>
            </ul>
        </article>
        <article class="legal-card">
            <h2><span class="legal-num">4</span> Retention &amp; Contact</h2>
            <ul>
                <li>Staff profile photos may be removed at any time from <em>My Profile</em> inside the Xavier Counsellor app.</li>
                <li>For data correction or privacy questions, contact {{ $college }}, Saheed Nagar, {{ $city }} (www.xchm.in).</li>
            </ul>
        </article>
    @else
        <section class="legal-hero">
            <h1>Terms &amp; Conditions</h1>
            <p>Institutional usage rules for the Xavier Admission Desk web portal, public enquiry form, and Xavier Counsellor mobile app.</p>
            <span class="legal-badge">Effective: December 2026 · {{ $city }}</span>
        </section>

        <article class="legal-card">
            <h2><span class="legal-num">1</span> Authorised Access Only</h2>
            <ul>
                <li>The Staff Desk and Xavier Counsellor app are strictly for administrator-approved staff and counsellors of {{ $college }}.</li>
                <li>Account credentials and device sessions are non-transferable and must remain confidential.</li>
            </ul>
        </article>
        <article class="legal-card">
            <h2><span class="legal-num">2</span> Calling &amp; Messaging Conduct</h2>
            <ul>
                <li>Staff may contact applicants only for genuine admission support, campus visit scheduling, and consented follow-ups.</li>
                <li>All fee details, programme eligibility, and hostel/campus information shared with students must reflect current official college circulars.</li>
            </ul>
        </article>
        <article class="legal-card">
            <h2><span class="legal-num">3</span> Confidentiality &amp; AI Assistance</h2>
            <ul>
                <li>Exporting, copying, or distributing student phone numbers, notes, or transcripts outside official college systems is strictly prohibited.</li>
                <li>AI call summaries and automated transcripts assist counsellors and must be cross-checked before official enrolment confirmation.</li>
            </ul>
        </article>
        <article class="legal-card">
            <h2><span class="legal-num">4</span> Suspension &amp; Policy Updates</h2>
            <ul>
                <li>Administrators may revoke portal/app permissions or pause lead allocation upon role exit or breach of these terms.</li>
                <li>Continued use of the portal or mobile application constitutes acceptance of updated Terms &amp; Conditions.</li>
            </ul>
        </article>
    @endif

    <footer class="legal-foot">
        <span>© 2026 {{ $college }}, {{ $city }} · www.xchm.in</span>
        <span>
            <a href="/privacy-policy">Privacy Policy</a> ·
            <a href="/terms-and-conditions">Terms &amp; Conditions</a> ·
            <a href="/enquire">Student Enquiry</a>
        </span>
    </footer>
</main>
</body>
</html>
