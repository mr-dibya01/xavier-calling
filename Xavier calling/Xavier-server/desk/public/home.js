(() => {
  // Sticky header shadow once the page scrolls (Home only).
  const topBar = document.querySelector('.x-top');
  const onScroll = () => {
    if (topBar) topBar.classList.toggle('is-scrolled', window.scrollY > 8);
  };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  // Filters show / hide.
  const filterToggle = document.getElementById('dash-filter-toggle');
  const filterForm = document.getElementById('dash-filter-form');
  filterToggle?.addEventListener('click', () => {
    const open = filterForm.hidden;
    filterForm.hidden = !open;
    filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    filterToggle.querySelector('span').textContent = open ? 'Hide' : 'Show';
  });

  // Compact journey: stage rows steer the spotlight detail panel.
  const studio = document.getElementById('path-studio');
  if (!studio) return;

  const stepsData = window.__journeySteps || [];
  if (!stepsData.length) return;

  const rows = Array.from(studio.querySelectorAll('.path-row'));
  const counter = document.getElementById('path-counter');
  const spotlight = document.getElementById('path-spotlight');
  const spotStep = document.getElementById('path-spot-step');
  const spotBadge = document.getElementById('path-spot-badge');
  const spotTitle = document.getElementById('path-spot-title');
  const spotSummary = document.getElementById('path-spot-summary');
  const spotPills = document.getElementById('path-spot-pills');
  const spotCta = document.getElementById('path-spot-cta');
  const spotCtaLabel = document.getElementById('path-spot-cta-label');
  const tourBtn = document.getElementById('path-tour-btn');
  const prevBtn = document.getElementById('path-prev');
  const nextBtn = document.getElementById('path-next');

  let activeIndex = 0;
  let tourTimer = 0;

  function renderStage(index) {
    activeIndex = (index + stepsData.length) % stepsData.length;
    const item = stepsData[activeIndex];

    rows.forEach((row, i) => {
      const on = i === activeIndex;
      row.classList.toggle('is-active', on);
      row.classList.toggle('is-passed', i < activeIndex);
      row.setAttribute('aria-selected', on ? 'true' : 'false');
    });

    if (counter) counter.textContent = 'Stage ' + item.n + ' / 0' + stepsData.length;
    if (spotlight) spotlight.className = 'path-spotlight ' + item.tone;
    if (spotStep) spotStep.textContent = 'Stage ' + item.n;
    if (spotBadge) spotBadge.textContent = item.badge;
    if (spotTitle) spotTitle.textContent = item.title;
    if (spotSummary) spotSummary.textContent = item.summary;
    if (spotCta) spotCta.href = item.href;
    if (spotCtaLabel) spotCtaLabel.textContent = item.link;
    if (spotPills) {
      spotPills.innerHTML = '';
      (item.pills || []).forEach((text) => {
        const span = document.createElement('span');
        span.textContent = text;
        spotPills.appendChild(span);
      });
    }
  }

  function tourLabel(text) {
    const label = tourBtn?.querySelector('span:last-child');
    if (label) label.textContent = text;
  }

  function stopTour() {
    if (tourTimer) {
      clearInterval(tourTimer);
      tourTimer = 0;
    }
    if (tourBtn) {
      tourBtn.classList.remove('is-playing');
      tourBtn.setAttribute('aria-pressed', 'false');
      tourLabel('Auto-tour');
    }
  }

  function toggleTour() {
    if (tourTimer) {
      stopTour();
      return;
    }
    if (tourBtn) {
      tourBtn.classList.add('is-playing');
      tourBtn.setAttribute('aria-pressed', 'true');
      tourLabel('Playing');
    }
    tourTimer = setInterval(() => renderStage(activeIndex + 1), 3200);
  }

  rows.forEach((row) => {
    const idx = Number(row.dataset.stepIndex || 0);
    row.addEventListener('click', () => { stopTour(); renderStage(idx); });
  });

  prevBtn?.addEventListener('click', () => { stopTour(); renderStage(activeIndex - 1); });
  nextBtn?.addEventListener('click', () => { stopTour(); renderStage(activeIndex + 1); });
  tourBtn?.addEventListener('click', toggleTour);

  studio.addEventListener('keydown', (ev) => {
    if (/^(INPUT|SELECT|TEXTAREA)$/.test(ev.target.tagName || '')) return;
    if (ev.key === 'ArrowRight') { stopTour(); renderStage(activeIndex + 1); }
    if (ev.key === 'ArrowLeft') { stopTour(); renderStage(activeIndex - 1); }
  });
  window.addEventListener('pagehide', stopTour);

  renderStage(0);
})();
