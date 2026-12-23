@php
    $toastOk = session('status');
    $toastErr = $errors->any() ? $errors->first() : null;
@endphp
@if ($toastOk || $toastErr)
<div class="x-toasts" id="x-toasts" aria-live="polite">
    @if ($toastOk)
        <div class="x-toast ok" role="status" data-hold="4500">
            <span class="x-toast-ico" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg>
            </span>
            <p>{{ $toastOk }}</p>
            <button type="button" class="x-toast-x" aria-label="Dismiss">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </div>
    @endif
    @if ($toastErr)
        <div class="x-toast err" role="alert" data-hold="8000">
            <span class="x-toast-ico" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
            </span>
            <p>{{ $toastErr }}</p>
            <button type="button" class="x-toast-x" aria-label="Dismiss">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </div>
    @endif
</div>
@endif
<script>
(function () {
    const hideToast = function (el) {
        if (!el || el.classList.contains('out')) return;
        el.classList.add('out');
        setTimeout(function () {
            const root = el.parentElement;
            el.remove();
            if (root && !root.children.length) root.remove();
        }, 220);
    };
    const bind = function (el) {
        el.querySelector('.x-toast-x')?.addEventListener('click', function () { hideToast(el); });
        const hold = Number(el.getAttribute('data-hold') || 4500);
        setTimeout(function () { hideToast(el); }, hold);
    };
    window.xToast = function (message, kind) {
        let root = document.getElementById('x-toasts');
        if (!root) {
            root = document.createElement('div');
            root.className = 'x-toasts';
            root.id = 'x-toasts';
            root.setAttribute('aria-live', 'polite');
            document.body.appendChild(root);
        }
        const ok = kind !== 'err' && kind !== 'error';
        const el = document.createElement('div');
        el.className = 'x-toast ' + (ok ? 'ok' : 'err');
        el.setAttribute('role', ok ? 'status' : 'alert');
        el.setAttribute('data-hold', ok ? '4500' : '8000');
        el.innerHTML = '<span class="x-toast-ico" aria-hidden="true">'
            + (ok
                ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg>'
                : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>')
            + '</span><p></p><button type="button" class="x-toast-x" aria-label="Dismiss">'
            + '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button>';
        el.querySelector('p').textContent = String(message || '');
        root.appendChild(el);
        bind(el);
        return el;
    };
    document.querySelectorAll('#x-toasts .x-toast').forEach(bind);
})();
</script>
