(() => {
  const initial = window.__floorInitial;
  if (!initial) return;
  const meta = window.__floorMeta || {};

  const el = (id) => document.getElementById(id);
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

  const ICONS = {
    user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="3"/><path d="M21 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a3 3 0 0 1 0 5.74"/>',
    phone: '<path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/>',
    chat: '<path d="M21 12a8 8 0 0 1-8 8H7l-4 3V12a8 8 0 1 1 18 0z"/>',
    pin: '<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.2"/>',
    cap: '<path d="M3 9l9-4 9 4-9 4-9-4z"/><path d="M7 11v4c0 1.5 2.2 3 5 3s5-1.5 5-3v-4"/>',
    flame: '<path d="M12 3s6 5 6 10a6 6 0 0 1-12 0c0-2 1-3.5 2-4.5C9 10 10 11 12 11c0-3 0-6 0-8z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    check: '<path d="M20 6L9 17l-5-5"/>',
    pulse: '<path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V3"/>',
  };
  const svgIcon = (name) => `<svg class="ico-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${ICONS[name] || ICONS.pulse}</svg>`;
  const CHEVRON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 6l6 6-6 6"/></svg>';
  const TL_ICONS = { lead: 'user', call: 'phone', visit: 'pin', admit: 'cap', hot: 'flame', follow: 'clock' };

  let tab = 'all';
  let showAllCalls = false;
  let showAllOverdue = false;
  let activityOpen = false;
  let lastData = initial;
  let timer = null;
  let failures = 0;
  let lastOkAt = Date.now();
  let inFlight = false;
  const seenCallIds = new Set((initial.activity || []).map((r) => String(r.id || '')));

  function setText(id, value) {
    const node = el(id);
    if (node && node.textContent !== String(value)) node.textContent = String(value);
  }

  function setKpi(id, value) {
    const node = el(id);
    if (!node) return;
    const v = String(value);
    if (node.dataset.v !== v) {
      const hadValue = node.dataset.v !== undefined;
      node.textContent = v;
      node.dataset.v = v;
      if (hadValue) {
        node.classList.remove('is-flash');
        void node.offsetWidth;
        node.classList.add('is-flash');
      }
    }
  }

  function lineText(count, singular, plural, empty) {
    if (!count) return empty;
    return count + ' ' + (count === 1 ? singular : plural);
  }

  function initialsOf(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    if (parts.length > 1) return (parts[0].charAt(0) + parts[1].charAt(0)).toUpperCase();
    return parts[0].slice(0, 2).toUpperCase();
  }

  function avaStyle(row) {
    return `background:${esc(row.toneBg || '#eef2ff')};color:${esc(row.toneFg || '#3730a3')}`;
  }

  function waBadge(row) {
    return row.whatsapp ? '<em class="floor-wa" aria-label="WhatsApp conversation exists">WA</em>' : '';
  }

  function emptyState(icon, title, sub) {
    return `<li class="floor-empty-state"><span class="floor-empty-ico">${svgIcon(icon)}</span><span><strong>${esc(title)}</strong><small>${esc(sub)}</small></span></li>`;
  }

  function renderKpis(data) {
    const live = Number(data.liveCount || 0);
    setKpi('kpi-live', live);
    setText('kpi-live-sub', lineText(live, 'call happening now', 'calls happening now', 'No one is on a call right now'));

    const split = el('kpi-live-split');
    if (split) split.hidden = live === 0;
    setText('kpi-out', data.liveOutbound || 0);
    setText('kpi-in', data.liveInbound || 0);

    const liveRows = (data.activity || []).filter((r) => ['IN_PROGRESS', 'RINGING'].includes(r.status || '')).slice(0, 2);
    const namesEl = el('kpi-live-names');
    if (namesEl) {
      const text = liveRows.map((r) => `${r.name} is ${String(r.statusLabel || '').toLowerCase()}`).join(' · ');
      namesEl.hidden = text === '';
      if (text) namesEl.textContent = 'Now: ' + text;
    }

    setKpi('kpi-leads', data.todayLeads || 0);
    setText('kpi-leads-sub', lineText(data.todayLeads, 'new student today', 'new students today', 'No new students today'));
    const diff = Number(data.todayLeads || 0) - Number(data.yesterdayLeads || 0);
    const chip = el('kpi-leads-delta');
    if (chip) {
      chip.dataset.dir = diff > 0 ? 'up' : diff < 0 ? 'down' : 'flat';
      chip.textContent = diff > 0 ? `+${diff} vs yesterday` : diff < 0 ? `${diff} vs yesterday` : 'Same as yesterday';
    }

    const target = Number(data.target || 0);
    const enrolled = Number(data.enrolled || 0);
    setKpi('kpi-admitted', `${enrolled}/${target}`);
    setText('kpi-admitted-sub', `${enrolled} of ${target} seats filled`);
    const bar = el('kpi-seatbar');
    if (bar) bar.style.width = `${Number(data.seatPct || 0)}%`;
    setText('kpi-seatpct', `${Number(data.seatPct || 0)}% filled`);
    setText('kpi-seatleft', `${Math.max(0, target - enrolled)} seats left`);

    setKpi('kpi-overdue', data.overdueCount || 0);
    setText('kpi-overdue-sub', lineText(data.overdueCount, 'student still waiting', 'students still waiting', 'Nobody is waiting'));
    const newEl = el('kpi-overdue-new');
    if (newEl) {
      newEl.hidden = !Number(data.overdueNew || 0);
      newEl.textContent = `${Number(data.overdueNew || 0)} in last 24h`;
    }
    const hotEl = el('kpi-hot');
    if (hotEl) {
      hotEl.hidden = !Number(data.hot || 0);
      hotEl.textContent = `${Number(data.hot || 0)} hot leads`;
    }

    if (data.dateLong) setText('floor-date-label', data.dateLong);
  }

  function renderCallStats(data) {
    const cs = data.callStats || {};
    const segments = [
      ['connected', cs.connectedPct, cs.connected],
      ['no_answer', cs.noAnswerPct, cs.noAnswer],
      ['busy', cs.busyPct, cs.busy],
      ['failed', cs.failedPct, cs.failed],
      ['other', cs.otherPct, cs.other],
    ];
    segments.forEach(([key, pct, count]) => {
      const seg = el('cs-' + key);
      if (seg) seg.style.width = `${Number(pct || 0)}%`;
      setText('cs-' + key + '-n', count || 0);
    });
    setText('calls-total', cs.total || 0);
    setText('avg-duration', cs.avgDuration || '0:00');
    const delta = el('avg-delta');
    if (delta) {
      const dd = cs.durationDelta;
      if (dd === null || dd === undefined) {
        delta.hidden = true;
      } else {
        delta.hidden = false;
        delta.textContent = dd > 0 ? `▲ ${dd}% vs yesterday` : dd < 0 ? `▼ ${-dd}% vs yesterday` : 'Same as yesterday';
      }
    }
    const empty = el('calls-empty');
    if (empty) empty.hidden = Number(cs.total || 0) > 0;
  }

  function renderSources(data) {
    const rows = data.sources || [];
    const max = Math.max(1, Number(data.sourceMax || 0));
    const list = el('source-rows');
    if (list) {
      list.innerHTML = rows.map((r) => {
        const pct = Math.round(Number(r.total || 0) * 100 / max);
        return `<li><a href="${esc(r.url || '/employee/leads')}"><span>${esc(r.label)}</span><span class="floor-srcbar"><i style="width:${pct}%"></i></span><b>${esc(r.total || 0)}</b></a></li>`;
      }).join('');
    }
    const sum = rows.reduce((a, r) => a + Number(r.total || 0), 0);
    const empty = el('sources-empty');
    if (empty) empty.hidden = sum > 0;
  }

  function renderChart(data) {
    const svg = el('adm-chart');
    if (!svg) return;
    const months = Array.isArray(data.months) ? data.months : [];
    const monthly = Array.isArray(data.monthly) ? data.monthly : [];
    const target = Number(data.target || 0);
    const through = Math.max(0, Math.min(Number(data.monthlyThrough || months.length || 0), months.length));
    if (!months.length || !through) {
      svg.innerHTML = '<text x="10" y="62" fill="#94a3b8" font-size="11">No admission data yet</text>';
      return;
    }
    const W = 320, H = 124, pL = 10, pR = 10, pT = 14, pB = 22;
    const pW = W - pL - pR, pH = H - pT - pB;
    const upto = monthly.slice(0, through).map((v) => Number(v || 0));
    const maxY = Math.max(target, ...upto, 1) * 1.12;
    const X = (i) => pL + (months.length > 1 ? i * (pW / (months.length - 1)) : pW / 2);
    const Y = (v) => pT + pH - (Number(v || 0) / maxY) * pH;
    const base = Y(0);
    let s = `<line x1="${pL}" y1="${base}" x2="${W - pR}" y2="${base}" stroke="#e7edf5"/>`;
    if (target > 0) {
      s += `<line x1="${pL}" y1="${Y(target)}" x2="${W - pR}" y2="${Y(target)}" stroke="#e4c35a" stroke-width="1.6" stroke-dasharray="5 4"/><text x="${W - pR}" y="${Y(target) - 4}" text-anchor="end" fill="#a16207" font-size="8" font-weight="700">Target ${target}</text>`;
    }
    const pts = upto.map((v, i) => [X(i), Y(v)]);
    if (pts.length > 1) {
      const line = pts.map((p) => p.join(',')).join(' ');
      s += `<polygon points="${pL},${base} ${line} ${X(through - 1)},${base}" fill="rgba(37,99,235,.10)"/><polyline points="${line}" fill="none" stroke="#2563eb" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/>`;
    }
    pts.forEach((p, i) => {
      const last = i === pts.length - 1;
      s += `<circle cx="${p[0]}" cy="${p[1]}" r="${last ? 3.6 : 2.6}" fill="${last ? '#2563eb' : '#fff'}" stroke="#2563eb" stroke-width="1.6"><title>${esc(months[i])}: ${upto[i]}</title></circle>`;
      if (last) s += `<text x="${p[0]}" y="${p[1] - 8}" text-anchor="middle" fill="#1d4ed8" font-size="10" font-weight="800">${upto[i]}</text>`;
    });
    months.forEach((m, i) => {
      s += `<text x="${X(i)}" y="${H - 6}" text-anchor="middle" fill="#94a3b8" font-size="7.5">${esc(m)}</text>`;
    });
    svg.innerHTML = s;
    setText('adm-now', `${Number(data.enrolled || 0)} admitted`);
    setText('adm-target', target);
    setText('adm-month-val', `${months[through - 1]}: ${upto[through - 1] || 0}`);
  }

  function renderCounsellors(data) {
    const rows = data.counsellors || [];
    const sec = el('counsellors-section');
    if (!sec) return;
    sec.hidden = !rows.length;
    setText('counsellors-title', meta.isAdmin ? 'Team today' : 'Your day today');
    const holder = el('counsellor-row');
    if (holder) {
      holder.innerHTML = rows.map((c) => `<a class="floor-couns-card" href="${esc(c.url || '/employee/leads')}"><i class="floor-ava" style="${avaStyle(c)}">${esc(initialsOf(c.name))}<i class="floor-pres ${c.available ? 'on' : ''}"></i></i><span class="floor-couns-info"><strong>${esc(c.name)}</strong><small>${esc(c.leads || 0)} leads · ${esc(c.calls || 0)} calls today</small></span><span class="floor-couns-nums"><em><b>${esc(c.hot || 0)}</b> hot</em><em><b>${esc(c.admitted || 0)}</b> admitted</em><em class="conv"><b>${esc(c.conversion || 0)}%</b> conv.</em></span></a>`).join('');
    }
  }

  function callRow(row, isNew) {
    const key = String(row.statusKey || '').toLowerCase();
    const pillCls = 'p-' + key.replace(/[^a-z_]/g, '');
    const dot = (key === 'speaking' || key === 'ringing') ? '<i class="floor-pill-dot"></i>' : '';
    const hideDur = ['IN_PROGRESS', 'RINGING', 'QUEUED'].includes(row.status || '');
    const dur = row.duration && !['—', '0:00', '-'].includes(row.duration) && !hideDur ? ` · ${esc(row.duration)}` : '';
    const href = esc(row.leadUrl || row.url || '#');
    const callHref = esc(row.url || href);
    return `<li class="floor-row${isNew ? ' is-new' : ''}"><a class="floor-row-main" href="${href}"><i class="floor-ava" style="${avaStyle(row)}">${esc(initialsOf(row.name))}</i><span class="floor-row-info"><strong>${esc(row.name)}</strong><small>${esc(row.direction || '')} · ${esc(row.time || '')}${dur}</small></span>${waBadge(row)}<em class="floor-pill ${pillCls}">${dot}${esc(row.statusLabel || '')}</em>${CHEVRON}</a><span class="floor-row-acts"><a href="${href}" aria-label="Open student file for ${esc(row.name)}">${svgIcon('user')}</a><a href="${callHref}" aria-label="Call detail for ${esc(row.name)}">${svgIcon('phone')}</a></span></li>`;
  }

  function filteredCalls(data) {
    const rows = data.activity || [];
    if (tab === 'connected') return rows.filter((r) => r.statusKey === 'connected');
    if (tab === 'failed') return rows.filter((r) => r.statusKey === 'failed');
    if (tab === 'speaking') return rows.filter((r) => ['speaking', 'ringing', 'queued'].includes(r.statusKey || ''));
    return rows;
  }

  function renderCalls(data) {
    const all = data.activity || [];
    setText('tab-count-all', all.length);
    setText('tab-count-connected', all.filter((r) => r.statusKey === 'connected').length);
    setText('tab-count-failed', all.filter((r) => r.statusKey === 'failed').length);
    setText('tab-count-speaking', all.filter((r) => ['speaking', 'ringing', 'queued'].includes(r.statusKey || '')).length);

    const rows = filteredCalls(data);
    const list = el('call-rows');
    if (list) {
      if (!rows.length) {
        const msg = {
          all: ['phone', 'No calls yet', 'Calls will appear here as they happen.'],
          connected: ['check', 'No connected calls', 'Connected calls will appear here.'],
          failed: ['phone', 'No failed calls', 'Nothing failed in this view.'],
          speaking: ['pulse', 'No live calls right now', 'Speaking and ringing calls will appear here.'],
        }[tab] || ['phone', 'No calls yet', 'Calls will appear here as they happen.'];
        list.innerHTML = emptyState(msg[0], msg[1], msg[2]);
      } else {
        const visible = showAllCalls ? rows : rows.slice(0, 5);
        list.innerHTML = visible.map((r) => callRow(r, !seenCallIds.has(String(r.id || '')))).join('');
      }
    }
    all.forEach((r) => seenCallIds.add(String(r.id || '')));

    const more = el('call-more');
    if (more) {
      more.hidden = rows.length <= 5;
      more.textContent = showAllCalls ? 'Show less' : `Show all ${rows.length} calls`;
    }
  }

  function dueParts(due) {
    const parts = String(due || '').split(/[·•]/);
    const label = (parts[0] || '').trim();
    const rest = parts.slice(1).join(' · ').trim();
    const cls = label.startsWith('Overdue') ? 'p-overdue' : label.startsWith('Today') ? 'p-ringing' : 'p-queued';
    return { label, rest, cls };
  }

  function overdueRow(row) {
    const due = dueParts(row.due);
    const href = esc(row.url || '#');
    return `<li class="floor-row"><a class="floor-row-main" href="${href}"><i class="floor-ava" style="${avaStyle(row)}">${esc(initialsOf(row.name))}</i><span class="floor-row-info"><strong>${esc(row.name)}</strong><small class="floor-clamp">${esc(row.reason || 'Follow-up')}</small><small class="floor-assigned">Assigned to ${esc(row.assigned || 'Unassigned')}</small></span>${waBadge(row)}<span class="floor-duewrap"><em class="floor-pill ${due.cls}">${esc(due.label)}</em>${due.rest ? `<small>${esc(due.rest)}</small>` : ''}</span>${CHEVRON}</a><span class="floor-row-acts"><a href="${href}" aria-label="Open file to call ${esc(row.name)}">${svgIcon('phone')}</a><a href="${href}" aria-label="Open file for WhatsApp with ${esc(row.name)}">${svgIcon('chat')}</a></span></li>`;
  }

  function renderOverdue(data) {
    const rows = data.overdue || [];
    setText('overdue-sub', `${Number(data.overdueCount || rows.length)} waiting · ${Number(data.overdueNew || 0)} in the last 24h`);
    const list = el('overdue-rows');
    if (list) {
      list.innerHTML = rows.length
        ? (showAllOverdue ? rows : rows.slice(0, 5)).map(overdueRow).join('')
        : emptyState('check', 'Everyone is up to date', 'No student is waiting for a callback.');
    }
    const more = el('overdue-more');
    if (more) {
      more.hidden = rows.length <= 5;
      more.textContent = showAllOverdue ? 'Show less' : `Show all ${rows.length} waiting`;
    }
  }

  function renderActivity(data) {
    const rows = data.activities || [];
    const list = el('activity-rows');
    if (list) {
      list.classList.toggle('is-open', activityOpen);
      list.innerHTML = rows.length
        ? rows.map((a, i) => `<li class="${i >= 4 ? 'is-extra' : ''}"><a href="${esc(a.url || '#')}"><span class="floor-tl-ico k-${esc(a.kind || 'call')}">${svgIcon(TL_ICONS[a.kind] || 'pulse')}</span><span class="floor-tl-info"><strong>${esc(a.event || '')} · ${esc(a.student || '')}</strong><small>${esc(a.details || '')}</small></span><span class="floor-tl-meta"><b>${esc(a.ago || '')}</b><small>by ${esc(a.by || '')}</small></span></a></li>`).join('')
        : '<li class="floor-note" style="padding:12px 4px">No activity in this view yet.</li>';
    }
    setText('activity-count', `${rows.length} updates`);
    const more = el('activity-more');
    if (more) {
      more.hidden = rows.length <= 4;
      more.textContent = activityOpen ? 'Show less' : `Show all ${rows.length} updates`;
    }
  }

  function renderUpdated() {
    const node = el('floor-updated');
    if (!node) return;
    if (failures > 0) {
      node.textContent = 'Connection hiccup — retrying…';
      return;
    }
    const s = Math.max(0, Math.floor((Date.now() - lastOkAt) / 1000));
    node.textContent = s < 2 ? 'Updated just now' : s < 60 ? `Updated ${s}s ago` : `Updated ${Math.floor(s / 60)}m ago`;
  }

  function render(data) {
    lastData = data;
    renderKpis(data);
    renderCallStats(data);
    renderSources(data);
    renderChart(data);
    renderCounsellors(data);
    renderCalls(data);
    renderOverdue(data);
    renderActivity(data);
    if (window.XavierCallsOrb && typeof window.XavierCallsOrb.applyFeed === 'function') {
      window.XavierCallsOrb.applyFeed(data);
    }
    lastOkAt = Date.now();
    failures = 0;
    renderUpdated();
  }

  function schedule(ms) {
    if (timer) clearTimeout(timer);
    timer = setTimeout(() => { void refresh(); }, ms);
  }

  async function refresh() {
    if (inFlight) return;
    inFlight = true;
    const btn = el('floor-refresh');
    if (btn) btn.disabled = true;
    try {
      if (document.hidden) {
        schedule(4000);
        return;
      }
      const url = '/live/feed' + (meta.date ? '?date=' + encodeURIComponent(meta.date) : '');
      const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (!res.ok) throw new Error('feed ' + res.status);
      const payload = await res.json();
      render(payload);
      schedule(Number(payload.liveCount || 0) > 0 ? 2500 : 6000);
    } catch (err) {
      failures += 1;
      renderUpdated();
      schedule(Math.min(15000, 2500 + failures * 2000));
    } finally {
      inFlight = false;
      if (btn) btn.disabled = false;
    }
  }

  // Seed KPI baselines so the first render does not flash every number.
  ['kpi-live', 'kpi-leads', 'kpi-admitted', 'kpi-overdue'].forEach((id) => {
    const node = el(id);
    if (node) node.dataset.v = node.textContent.trim();
  });

  render(initial);
  schedule(Number(initial.liveCount || 0) > 0 ? 2500 : 6000);

  const tabsEl = el('call-tabs');
  if (tabsEl) {
    tabsEl.addEventListener('click', (event) => {
      const btn = event.target.closest('[data-tab]');
      if (!btn) return;
      tab = btn.dataset.tab;
      tabsEl.querySelectorAll('.floor-tab').forEach((b) => {
        const on = b === btn;
        b.classList.toggle('on', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      renderCalls(lastData);
    });
  }

  const callMore = el('call-more');
  if (callMore) callMore.addEventListener('click', () => { showAllCalls = !showAllCalls; renderCalls(lastData); });
  const overdueMore = el('overdue-more');
  if (overdueMore) overdueMore.addEventListener('click', () => { showAllOverdue = !showAllOverdue; renderOverdue(lastData); });
  const activityMore = el('activity-more');
  if (activityMore) activityMore.addEventListener('click', () => { activityOpen = !activityOpen; renderActivity(lastData); });
  const refreshBtn = el('floor-refresh');
  if (refreshBtn) {
    refreshBtn.addEventListener('click', () => {
      if (timer) clearTimeout(timer);
      void refresh();
    });
  }

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      if (timer) clearTimeout(timer);
      void refresh();
    }
  });

  const clockBase = initial.clockIso ? Date.parse(initial.clockIso) : NaN;
  const shownAt = Date.now();
  function tickClock() {
    const node = el('floor-clock');
    if (!node || Number.isNaN(clockBase)) return;
    const t = new Date(clockBase + (Date.now() - shownAt));
    node.textContent = t.toLocaleTimeString('en-IN', {
      timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true,
    }).toUpperCase();
  }
  tickClock();
  const clockTimer = setInterval(tickClock, 1000);
  const updatedTimer = setInterval(renderUpdated, 1000);

  window.addEventListener('pagehide', () => {
    if (timer) clearTimeout(timer);
    clearInterval(clockTimer);
    clearInterval(updatedTimer);
  });
})();
