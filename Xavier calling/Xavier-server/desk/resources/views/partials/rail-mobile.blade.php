<script>
(function () {
    const shell = document.getElementById('shell');
    if (!shell) return;
    const menuBtn = shell.querySelector('.x-menu');
    const closeRail = function () {
        shell.classList.remove('open');
        if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
    };
    shell.querySelectorAll('.x-rail-close, .x-rail-backdrop').forEach(function (el) {
        el.addEventListener('click', closeRail);
    });
    if (menuBtn) {
        menuBtn.setAttribute('aria-expanded', shell.classList.contains('open') ? 'true' : 'false');
        menuBtn.addEventListener('click', function () {
            requestAnimationFrame(function () {
                menuBtn.setAttribute('aria-expanded', shell.classList.contains('open') ? 'true' : 'false');
            });
        });
    }
    shell.querySelectorAll('.x-nav a').forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.matchMedia('(max-width: 980px)').matches) closeRail();
        });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && shell.classList.contains('open')) closeRail();
    });
})();
</script>
