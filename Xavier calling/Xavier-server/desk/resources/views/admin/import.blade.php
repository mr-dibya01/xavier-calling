@extends('layouts.app')
@php
    $portals = [
        [
            'id' => 'shiksha',
            'name' => 'Shiksha',
            'hint' => 'shiksha.com export',
            'tone' => 'gold',
            'short' => 'SH',
        ],
        [
            'id' => 'collegedunia',
            'name' => 'CollegeDunia',
            'hint' => 'collegedunia.com export',
            'tone' => 'blue',
            'short' => 'CD',
        ],
        [
            'id' => 'collegedekho',
            'name' => 'CollegeDekho',
            'hint' => 'collegedekho.com export',
            'tone' => 'green',
            'short' => 'CK',
        ],
    ];
    $columns = [
        ['key' => 'name', 'req' => true],
        ['key' => 'phone', 'req' => true],
        ['key' => 'city', 'req' => false],
        ['key' => 'course', 'req' => false],
        ['key' => 'stream', 'req' => false],
        ['key' => 'percentage', 'req' => false],
        ['key' => 'consent', 'req' => false],
    ];
    $picked = old('source', 'shiksha');
@endphp
@section('title-ico')
    <span class="page-head-ico imp-head-ico">@include('partials.icon', ['name' => 'upload'])</span>
@endsection
@section('content')
<div class="imp-board imp-deck imp-studio">
    @if (session('status'))
        <div class="imp-flash-ok" role="status">
            <span class="imp-flash-ico">@include('partials.icon', ['name' => 'check'])</span>
            <span>{{ session('status') }}</span>
        </div>
    @endif
    @if ($errors->any())
        <div class="imp-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <form id="imp-form" method="post" action="/admin/import" enctype="multipart/form-data">
        @csrf

        {{-- Top Hero & Portal Selector --}}
        <section class="imp-stage">
            <div class="imp-stage-copy">
                <span class="imp-eyebrow">Import desk</span>
                <h2>Validate the file before it touches a lead.</h2>
                <p>Select your portal source, drop the CSV export, and we check headers, phone numbers, duplicates, and calling consent before saving.</p>
            </div>
            <div class="imp-portals" role="radiogroup" aria-label="Portal source">
                @foreach ($portals as $portal)
                    <label class="imp-portal {{ $portal['tone'] }}">
                        <input type="radio" name="source" value="{{ $portal['id'] }}" @checked($picked === $portal['id'])>
                        <div class="imp-portal-top">
                            <span class="imp-portal-badge">{{ $portal['short'] }}</span>
                            <span class="imp-portal-check" aria-hidden="true">@include('partials.icon', ['name' => 'check'])</span>
                        </div>
                        <strong>{{ $portal['name'] }}</strong>
                        <small>{{ $portal['hint'] }}</small>
                        <em>{{ (int) ($counts[$portal['id']] ?? 0) }} on desk</em>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- Balanced 2-Column Workspace --}}
        <section class="imp-workspace">
            <div class="imp-upload-col">
                <label class="imp-drop" id="imp-drop">
                    <input id="imp-file" type="file" name="file" accept=".csv,text/csv" required>
                    <span class="imp-drop-ico">@include('partials.icon', ['name' => 'upload'])</span>
                    <div class="imp-drop-copy">
                        <strong>Drag &amp; drop your CSV file here</strong>
                        <small>UTF-8 <code>.csv</code> export · Maximum size 2 MB</small>
                    </div>
                    <span class="imp-drop-btn">Browse computer</span>
                    <div class="imp-file-pill" id="imp-file-pill" hidden>
                        <span class="imp-file-ico">@include('partials.icon', ['name' => 'file'])</span>
                        <b id="imp-name">No file yet</b>
                        <span class="imp-file-size" id="imp-size"></span>
                    </div>
                    <span class="imp-drop-empty" id="imp-empty">No file selected yet</span>
                </label>

                <div class="imp-actions-card">
                    <div class="imp-actions-left">
                        <button class="imp-sample" id="imp-sample" type="button">
                            @include('partials.icon', ['name' => 'file'])
                            <span>Download sample CSV</span>
                        </button>
                        <button class="imp-clear" id="imp-clear" type="button" hidden>Clear file</button>
                    </div>
                    <div class="imp-actions-right">
                        <span class="imp-status-msg" id="imp-status">Nothing is saved until you press Import.</span>
                        <button class="imp-go" type="submit" disabled>
                            @include('partials.icon', ['name' => 'upload'])
                            <span id="imp-go-label">Import CSV</span>
                        </button>
                    </div>
                </div>
            </div>

            <aside class="imp-side-card" aria-label="Import checklist">
                <div class="imp-side-head">
                    <h3>How import works</h3>
                    <span class="imp-side-tag" id="imp-portal-tag">{{ ucfirst($picked) }}</span>
                </div>

                <ol class="imp-flow" id="imp-flow">
                    <li class="is-done" data-step="1">
                        <b>1</b>
                        <div>
                            <strong>Choose portal</strong>
                            <span>Tags imported leads under the right source.</span>
                        </div>
                    </li>
                    <li class="is-active" data-step="2">
                        <b>2</b>
                        <div>
                            <strong>Scan &amp; preview</strong>
                            <span>Checks headers, numbers, duplicates &amp; consent.</span>
                        </div>
                    </li>
                    <li data-step="3">
                        <b>3</b>
                        <div>
                            <strong>Import safely</strong>
                            <span>Saves clean rows only when you confirm.</span>
                        </div>
                    </li>
                </ol>

                <div class="imp-schema">
                    <div class="imp-schema-head">
                        <h4>Expected columns</h4>
                        <span id="imp-col-summary">2 required · 5 optional</span>
                    </div>
                    <ul class="imp-cols" id="imp-cols">
                        @foreach ($columns as $col)
                            <li data-col="{{ $col['key'] }}" class="{{ $col['req'] ? 'is-req' : 'is-opt' }}">
                                <code>{{ $col['key'] }}</code>
                                @if ($col['req'])
                                    <span class="imp-req-dot" title="Required">*</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="imp-rules">
                    <div class="imp-rule">
                        <span class="imp-rule-dot is-green"></span>
                        <span><strong>consent = yes</strong> — saved &amp; queued for AI call</span>
                    </div>
                    <div class="imp-rule">
                        <span class="imp-rule-dot is-amber"></span>
                        <span><strong>consent = no</strong> — saved safely, no auto call</span>
                    </div>
                    <div class="imp-rule">
                        <span class="imp-rule-dot is-indigo"></span>
                        <span><strong>Existing / invalid</strong> — skipped automatically</span>
                    </div>
                </div>
            </aside>
        </section>

        {{-- Live Scan KPI Strip --}}
        <section class="imp-meters" id="imp-meters" hidden aria-live="polite">
            <article data-k="total">
                <span>Total rows</span>
                <b>0</b>
                <small>Found in file</small>
            </article>
            <article data-k="ready">
                <span>Will call</span>
                <b>0</b>
                <small>Consent = yes</small>
            </article>
            <article data-k="quiet">
                <span>Saved, no call</span>
                <b>0</b>
                <small>Consent = no</small>
            </article>
            <article data-k="already">
                <span>Already on desk</span>
                <b>0</b>
                <small>Will skip</small>
            </article>
            <article data-k="bad">
                <span>Invalid / dup</span>
                <b>0</b>
                <small>Will skip</small>
            </article>
        </section>

        {{-- Live Scan Preview Table --}}
        <section class="imp-readout" id="imp-readout" hidden>
            <div class="imp-readout-head">
                <div>
                    <h3>Preview first rows</h3>
                    <p class="imp-note" id="imp-note">Waiting for a file.</p>
                </div>
                <span class="imp-preview-badge" id="imp-preview-badge">Preview</span>
            </div>
            <div class="imp-table-wrap">
                <table class="imp-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>City</th>
                            <th>Course</th>
                            <th>Consent</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody id="imp-rows"></tbody>
                </table>
            </div>
        </section>
    </form>
</div>
<script>
(function () {
    const form = document.getElementById('imp-form');
    const input = document.getElementById('imp-file');
    const drop = document.getElementById('imp-drop');
    const nameEl = document.getElementById('imp-name');
    const sizeEl = document.getElementById('imp-size');
    const filePill = document.getElementById('imp-file-pill');
    const emptyEl = document.getElementById('imp-empty');
    const go = form.querySelector('.imp-go');
    const goLabel = document.getElementById('imp-go-label');
    const meters = document.getElementById('imp-meters');
    const readout = document.getElementById('imp-readout');
    const note = document.getElementById('imp-note');
    const rows = document.getElementById('imp-rows');
    const status = document.getElementById('imp-status');
    const clear = document.getElementById('imp-clear');
    const portalTag = document.getElementById('imp-portal-tag');
    const colSummary = document.getElementById('imp-col-summary');
    const previewBadge = document.getElementById('imp-preview-badge');
    const flowSteps = document.querySelectorAll('#imp-flow li');
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const labels = { ready: 'Will call', quiet: 'No call', already: 'On desk', bad: 'Bad number', duplicate: 'Duplicate' };
    const portalNames = { shiksha: 'Shiksha', collegedunia: 'CollegeDunia', collegedekho: 'CollegeDekho' };
    let scan = 0;

    function formatBytes(bytes) {
        if (!bytes) return '';
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function setFlow(step) {
        flowSteps.forEach(function (li) {
            const idx = Number(li.dataset.step);
            li.classList.toggle('is-done', idx < step);
            li.classList.toggle('is-active', idx === step);
        });
    }

    function setStatusTone(kind) {
        status.classList.remove('is-ok', 'is-warn', 'is-err');
        if (kind) status.classList.add('is-' + kind);
    }

    function paint(data) {
        meters.hidden = false;
        readout.hidden = false;
        clear.hidden = false;
        ['total', 'ready', 'quiet', 'already', 'bad'].forEach(function (key) {
            const node = meters.querySelector('[data-k="' + key + '"] b');
            const value = key === 'total' ? data.total : (data.counts[key] || 0);
            if (key === 'bad') node.textContent = (data.counts.bad || 0) + (data.counts.duplicate || 0);
            else node.textContent = value;
        });
        const missing = data.missing || [];
        let matched = 0;
        document.querySelectorAll('#imp-cols li').forEach(function (item) {
            const isMiss = missing.indexOf(item.dataset.col) !== -1;
            item.classList.toggle('miss', isMiss);
            item.classList.toggle('hit', !isMiss);
            if (!isMiss) matched++;
        });
        colSummary.textContent = matched + ' / 7 matched';

        const preview = data.preview || [];
        previewBadge.textContent = 'Showing ' + preview.length + ' of ' + data.total;
        rows.innerHTML = preview.map(function (row) {
            const consentText = row.consent ? esc(row.consent) : '—';
            return '<tr>' +
                '<td class="imp-cell-name">' + (esc(row.name) || '—') + '</td>' +
                '<td class="imp-cell-mono">' + (esc(row.phone) || '—') + '</td>' +
                '<td>' + (esc(row.city) || '—') + '</td>' +
                '<td>' + (esc(row.course) || '—') + '</td>' +
                '<td>' + consentText + '</td>' +
                '<td><em class="st ' + esc(row.status) + '">' + (labels[row.status] || esc(row.status)) + '</em></td>' +
            '</tr>';
        }).join('') || '<tr><td colspan="6" class="imp-empty-row">No data rows found in this file.</td></tr>';

        const newLeads = (data.counts.ready || 0) + (data.counts.quiet || 0);
        note.classList.remove('is-ok', 'is-warn', 'is-err');
        if (!data.canImport) {
            note.textContent = 'Missing required headers: add "name" and "phone" columns to enable import.';
            note.classList.add('is-err');
            go.disabled = true;
            goLabel.textContent = 'Import CSV';
            status.textContent = 'Fix missing required headers before importing.';
            setStatusTone('err');
            setFlow(2);
        } else if (missing.length) {
            note.textContent = 'Optional columns missing (' + missing.join(', ') + '). Those fields will remain blank — name and phone are enough to import.';
            note.classList.add('is-warn');
            go.disabled = false;
            goLabel.textContent = newLeads > 0 ? 'Import ' + newLeads + ' lead' + (newLeads === 1 ? '' : 's') : 'Import CSV';
            status.textContent = 'Ready with partial columns. Confirm to save.';
            setStatusTone('warn');
            setFlow(3);
        } else {
            note.textContent = 'All 7 columns matched cleanly. Rows with consent = yes will be queued for AI calling.';
            note.classList.add('is-ok');
            go.disabled = false;
            goLabel.textContent = newLeads > 0 ? 'Import ' + newLeads + ' lead' + (newLeads === 1 ? '' : 's') : 'Import CSV';
            status.textContent = 'Checked against the desk. Ready to import.';
            setStatusTone('ok');
            setFlow(3);
        }
    }

    function esc(value) {
        return String(value || '').replace(/[&<>"]/g, function (char) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[char];
        });
    }

    function reset() {
        scan++;
        input.value = '';
        nameEl.textContent = 'No file yet';
        sizeEl.textContent = '';
        filePill.hidden = true;
        emptyEl.hidden = false;
        go.disabled = true;
        goLabel.textContent = 'Import CSV';
        drop.classList.remove('has-file', 'is-error');
        meters.hidden = true;
        readout.hidden = true;
        clear.hidden = true;
        colSummary.textContent = '2 required · 5 optional';
        document.querySelectorAll('#imp-cols li').forEach(function (item) {
            item.classList.remove('hit', 'miss');
        });
        status.textContent = 'Nothing is saved until you press Import.';
        setStatusTone('');
        setFlow(2);
    }

    async function inspect(file) {
        const id = ++scan;
        nameEl.textContent = file.name;
        sizeEl.textContent = formatBytes(file.size);
        filePill.hidden = false;
        emptyEl.hidden = true;
        drop.classList.add('has-file');
        drop.classList.remove('is-error');
        go.disabled = true;
        goLabel.textContent = 'Scanning…';
        status.textContent = 'Reading and validating file…';
        setStatusTone('');

        const body = new FormData();
        body.append('file', file);
        body.append('source', form.querySelector('input[name="source"]:checked').value);
        try {
            const response = await fetch('/admin/import/scan', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                body: body,
            });
            if (id !== scan) return;
            if (!response.ok) {
                drop.classList.add('is-error');
                clear.hidden = false;
                goLabel.textContent = 'Import CSV';
                status.textContent = 'This file could not be read. Use a valid .csv under 2 MB.';
                setStatusTone('err');
                return;
            }
            paint(await response.json());
        } catch (err) {
            if (id !== scan) return;
            drop.classList.add('is-error');
            clear.hidden = false;
            goLabel.textContent = 'Import CSV';
            status.textContent = 'Could not reach the server to scan this file.';
            setStatusTone('err');
        }
    }

    function take(file) {
        if (!file) return;
        const ok = /\.csv$/i.test(file.name) || /csv|text/.test(String(file.type || ''));
        if (!ok) {
            nameEl.textContent = 'Only .csv files are supported';
            sizeEl.textContent = '';
            filePill.hidden = false;
            emptyEl.hidden = true;
            drop.classList.add('is-error');
            setStatusTone('err');
            status.textContent = 'Please select a .csv file.';
            return;
        }
        const hold = new DataTransfer();
        hold.items.add(file);
        input.files = hold.files;
        inspect(file);
    }

    input.addEventListener('change', function () {
        if (input.files[0]) inspect(input.files[0]);
    });
    ['dragenter', 'dragover'].forEach(function (eventName) {
        drop.addEventListener(eventName, function (event) {
            event.preventDefault();
            drop.classList.add('over');
        });
    });
    drop.addEventListener('dragleave', function () { drop.classList.remove('over'); });
    drop.addEventListener('drop', function (event) {
        event.preventDefault();
        drop.classList.remove('over');
        take(event.dataTransfer.files[0]);
    });
    clear.addEventListener('click', reset);

    document.getElementById('imp-sample').addEventListener('click', function () {
        const portal = form.querySelector('input[name="source"]:checked').value;
        const csv = 'name,phone,city,course,stream,percentage,consent\nRavi Kumar,9876543210,Bhubaneswar,Bachelor of Hotel Management,Science,78,yes\nAnita Das,9123456789,Cuttack,Diploma in Hotel Management,Arts,64,no\n';
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
        link.download = portal + '-sample.csv';
        link.click();
        URL.revokeObjectURL(link.href);
    });

    form.querySelectorAll('input[name="source"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            portalTag.textContent = portalNames[radio.value] || radio.value;
            if (input.files[0]) inspect(input.files[0]);
        });
    });
})();
</script>
@endsection
