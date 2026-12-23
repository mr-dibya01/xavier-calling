<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Xavier Admission Desk' }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="/images/xchm-logo.png?v=3" type="image/png">
    <link rel="stylesheet" href="/auth.css?v=13">
</head>
<body class="gate">
<div class="gate-backdrop" aria-hidden="true">
    <img src="/images/college-bg.jpg?v=1" alt="Xavier College of Hotel Management campus" fetchpriority="high">
</div>
<div class="gate-stage">
    <main class="gate-shell" aria-label="Xavier College Admin Portal">
        <div class="gate-card">
            <div class="gate-brand">
                <img src="/images/xchm-logo.png?v=3" alt="Xavier College of Hotel Management">
                <span class="gate-portal-badge" title="Admin &amp; Admissions Portal">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M22 10 12 5 2 10l10 5 10-5z"/>
                        <path d="M6 12v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5"/>
                        <path d="M22 10v6"/>
                    </svg>
                    <span>Admin Portal</span>
                </span>
            </div>
            @yield('card')
        </div>
        <footer class="gate-foot">
            <span class="gate-foot-live">
                <i></i>
                <span>{{ \App\Support\Desk::collegeCity() }} · {{ \App\Support\Desk::yearLabel() }}</span>
            </span>
            <span class="gate-foot-lock">
                <a href="/privacy-policy" style="color:inherit;text-decoration:none;">Privacy</a> ·
                <a href="/terms-and-conditions" style="color:inherit;text-decoration:none;">Terms</a>
            </span>
        </footer>
    </main>
</div>

@yield('scripts')
<script>
(() => {
  document.querySelectorAll('form.gate-form').forEach((form) => {
    const btn = form.querySelector('.gate-btn[data-pending]');
    if (!btn) return;
    const label = btn.querySelector('.gate-btn-label');
    let sent = false;
    form.addEventListener('submit', (event) => {
      if (!form.checkValidity()) return;
      if (sent) {
        event.preventDefault();
        return;
      }
      sent = true;
      btn.classList.add('is-busy');
      btn.setAttribute('aria-busy', 'true');
      if (label) label.textContent = btn.dataset.pending;
    });
  });
})();
</script>
@include('partials.toasts')
</body>
</html>
