<?php
declare(strict_types=1);

$config = require __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/permissions.php';

requirePermission($config, 'tools');

$pageTitle  = 'Tools - Cent Notes';
$activePage = 'tools';
require __DIR__ . '/../app/partials/header.php';
?>
<style>
    /* ── Tools page layout ── */
    .tools-wrap {
        flex: 1;
        padding: 2rem;
        max-width: 85vw;
        margin: 0 auto;
        width: 100%;
    }

    .tool-controls {
        display: flex;
        align-items: center;
        gap: .6rem;
        flex-wrap: wrap;
        margin-top: 1.25rem;
    }

    .tool-btn {
        padding: .5rem 1.25rem;
        background: #1a1a2e;
        color: #fff;
        border: none;
        border-radius: 7px;
        font-size: .85rem;
        font-weight: 600;
        font-family: inherit;
        cursor: pointer;
        transition: background .15s;
    }

    .tool-btn:hover { background: #2d2d5e; }
    .tool-btn:disabled { opacity: .5; cursor: default; }

    .tool-btn.secondary { background: #fff; color: #1a1a2e; border: 1px solid #d1d5db; }
    .tool-btn.secondary:hover { background: #f5f5f5; }

    .tool-note { font-size: .8rem; color: #888; margin-top: .75rem; line-height: 1.45; }

    .tool-loading {
        display: none;
        align-items: center;
        gap: .6rem;
        padding: 1.25rem 0;
        font-size: .875rem;
        color: #888;
    }

    .tool-loading.visible { display: flex; }

    .tool-error {
        display: none;
        padding: .8rem 1rem;
        background: #fff5f5;
        border: 1px solid #fca5a5;
        border-radius: 7px;
        color: #b91c1c;
        font-size: .85rem;
        margin-top: 1rem;
    }

    .tool-error.visible { display: block; }

    /* ── Printer check ── */
    .pc-steps { list-style: none; margin-top: 1.25rem; display: flex; flex-direction: column; gap: .6rem; }
    .pc-steps:empty { display: none; }

    .pc-step {
        display: grid;
        grid-template-columns: 5.5rem 1fr auto;
        gap: .25rem 1rem;
        align-items: baseline;
        padding: .7rem 1rem;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: .85rem;
    }

    .pc-badge {
        justify-self: start;
        padding: .15rem .55rem;
        border-radius: 999px;
        font-size: .7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    .pc-badge.pass    { background: #dcfce7; color: #166534; }
    .pc-badge.fail    { background: #fee2e2; color: #991b1b; }
    .pc-badge.warn    { background: #fef3c7; color: #92400e; }
    .pc-badge.info    { background: #e0e7ff; color: #3730a3; }
    .pc-badge.skipped { background: #f1f5f9; color: #64748b; }

    .pc-label   { font-weight: 600; color: #1a1a2e; }
    .pc-summary { color: #444; line-height: 1.45; margin-top: .15rem; word-break: break-word; }
    .pc-time    { color: #888; font-variant-numeric: tabular-nums; white-space: nowrap; }

    .pc-output {
        grid-column: 2 / -1;
        margin-top: .4rem;
        padding: .6rem .8rem;
        background: #1a1a2e;
        color: #e2e8f0;
        border-radius: 6px;
        font-size: .75rem;
        white-space: pre-wrap;
        word-break: break-word;
        max-height: 16rem;
        overflow: auto;
    }

    /* ── Logs ── */
    .lv-select {
        padding: .5rem .75rem;
        border: 1px solid #d1d5db;
        border-radius: 7px;
        background: #fff;
        font-size: .85rem;
        font-family: inherit;
        max-width: 100%;
    }

    .lv-text {
        margin-top: .75rem;
        padding: .8rem 1rem;
        background: #1a1a2e;
        color: #e2e8f0;
        border-radius: 6px;
        font-size: .75rem;
        line-height: 1.5;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        height: 60vh;
        overflow: auto;
    }

    @media (max-width: 700px) {
        .tools-wrap { padding: 1rem; }
        .pc-step { grid-template-columns: 1fr auto; }
        .pc-badge { grid-column: 1 / -1; }
        .pc-output { grid-column: 1 / -1; }
    }
</style>

<div class="tools-wrap">
    <div class="page-header">
        <h1>Tools</h1>
        <span class="subtitle">Diagnostics</span>
    </div>

    <div class="accordion" id="accordion">

        <!-- ── Card 1: Printer connectivity ── -->
        <div class="accordion-card" id="card-printer-check">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-printer-check"
                 onclick="toggleAccordion('card-printer-check')">
                <div class="accordion-header-icon">
                    <!-- printer icon -->
                    <svg viewBox="0 0 24 24">
                        <polyline points="6 9 6 2 18 2 18 9"/>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                        <rect x="6" y="14" width="12" height="8"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Printer connectivity</h2>
                    <p>Check every hop from Cent Notes to the Brother QL-820NWB bottle-label printer, or print a test label.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-printer-check">

                <div class="tool-controls">
                    <button type="button" class="tool-btn" id="pc-run-btn">Run checks</button>
                    <button type="button" class="tool-btn secondary" id="pc-print-btn"
                            data-confirm="Print one test label?  This uses tape.">Print test label</button>
                </div>
                <p class="tool-note">
                    The checks print nothing.  A printer can accept a connection and still fail to
                    print, so only a test label proves the whole chain.
                </p>

                <!-- Loading -->
                <div class="tool-loading" id="pc-loading">
                    <div class="spinner"></div>
                    <span id="pc-loading-text"></span>
                </div>

                <!-- Error -->
                <div class="tool-error" id="pc-error"></div>

                <!-- Results -->
                <ul class="pc-steps" id="pc-steps"></ul>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 2: Logs ── -->
        <div class="accordion-card" id="card-logs">
            <div class="accordion-header" id="lv-header" role="button" aria-expanded="false"
                 aria-controls="body-logs"
                 onclick="toggleAccordion('card-logs')">
                <div class="accordion-header-icon">
                    <!-- document icon -->
                    <svg viewBox="0 0 24 24">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="8" y1="13" x2="16" y2="13"/>
                        <line x1="8" y1="17" x2="16" y2="17"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Logs</h2>
                    <p>Read what the sync jobs, webhooks and label printing have logged.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-logs">

                <div class="tool-controls">
                    <select class="lv-select" id="lv-select" aria-label="Log"></select>
                    <button type="button" class="tool-btn secondary" id="lv-oldest" disabled>Oldest</button>
                    <button type="button" class="tool-btn secondary" id="lv-older" disabled>Older</button>
                    <button type="button" class="tool-btn secondary" id="lv-newer" disabled>Newer</button>
                    <button type="button" class="tool-btn secondary" id="lv-newest" disabled>Newest</button>
                </div>
                <p class="tool-note">
                    Compressed logs are not listed.  Times inside a log are as it wrote them, which
                    may not be local time.
                </p>

                <!-- Error -->
                <div class="tool-error" id="lv-error"></div>

                <!-- Page -->
                <p class="tool-note" id="lv-status" aria-live="polite"></p>
                <pre class="lv-text" id="lv-text" tabindex="0" hidden></pre>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

    </div><!-- /accordion -->
</div>

<script>
(function () {
    'use strict';

    // escHtml, apiUrl, toggleAccordion and CSRF_TOKEN are provided by app/partials/header.php.

    // ── Printer connectivity ────────────────────────────────────────────────────

    const runBtn    = document.getElementById('pc-run-btn');
    const printBtn  = document.getElementById('pc-print-btn');
    const loadingEl = document.getElementById('pc-loading');
    const loadingTx = document.getElementById('pc-loading-text');
    const errorEl   = document.getElementById('pc-error');
    const stepsEl   = document.getElementById('pc-steps');

    const STATUS_LABEL = { pass: 'Pass', fail: 'Fail', warn: 'Check', info: 'Info', skipped: 'Skipped' };

    function begin(text) {
        runBtn.disabled = true;
        printBtn.disabled = true;
        errorEl.classList.remove('visible');
        stepsEl.innerHTML = '';
        loadingTx.textContent = text;
        loadingEl.classList.add('visible');
    }

    function end() {
        loadingEl.classList.remove('visible');
        runBtn.disabled = false;
        printBtn.disabled = false;
    }

    function fail(msg, fallback) {
        end();
        errorEl.textContent = typeof msg === 'string' ? msg : fallback;
        errorEl.classList.add('visible');
    }

    function stepHtml(s) {
        return '<li class="pc-step">' +
            '<span class="pc-badge ' + escHtml(s.status) + '">' + escHtml(STATUS_LABEL[s.status] || s.status) + '</span>' +
            '<div><div class="pc-label">' + escHtml(s.label) + '</div>' +
                '<div class="pc-summary">' + escHtml(s.summary) + '</div></div>' +
            '<span class="pc-time">' + (s.seconds === null ? '' : s.seconds.toFixed(2) + 's') + '</span>' +
            (s.output ? '<pre class="pc-output">' + escHtml(s.output) + '</pre>' : '') +
            '</li>';
    }

    function readJson(r) {
        if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
        return r.json();
    }

    runBtn.addEventListener('click', function () {
        begin('Running checks…');
        fetch(apiUrl('printer-check.php'))
            .then(readJson)
            .then(function (data) {
                end();
                stepsEl.innerHTML = data.steps.map(stepHtml).join('');
            })
            .catch(function (msg) { fail(msg, 'Failed to run the checks.'); });
    });

    printBtn.addEventListener('click', function () {
        if (!window.confirm(printBtn.dataset.confirm)) return;
        begin('Printing a test label…');
        fetch(apiUrl('printer-check.php'), { method: 'POST', headers: { 'X-CSRF-Token': CSRF_TOKEN } })
            .then(readJson)
            .then(function (data) {
                end();
                stepsEl.innerHTML = stepHtml({
                    status:  data.ok ? 'pass' : 'fail',
                    label:   'Test label',
                    seconds: data.seconds,
                    summary: data.ok
                        ? 'Sent a 1ml label stamped ' + data.printed_at + '.  Check that it came out of the printer.'
                        : 'The print command exited ' + data.exit + '.  Nothing may have printed.',
                    output:  data.output,
                });
            })
            .catch(function (msg) { fail(msg, 'Failed to print the test label.'); });
    });

    // ── Logs ────────────────────────────────────────────────────────────────────

    const logSelect = document.getElementById('lv-select');
    const logError  = document.getElementById('lv-error');
    const logStatus = document.getElementById('lv-status');
    const logText   = document.getElementById('lv-text');
    const oldestBtn = document.getElementById('lv-oldest');
    const olderBtn  = document.getElementById('lv-older');
    const newerBtn  = document.getElementById('lv-newer');
    const newestBtn = document.getElementById('lv-newest');

    let logPage = null;

    function fmtSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1024 / 1024).toFixed(1) + ' MB';
    }

    function setLogControls(busy) {
        logSelect.disabled = busy;
        oldestBtn.disabled = olderBtn.disabled = busy || !logPage || logPage.start === 0;
        newerBtn.disabled  = busy || !logPage || logPage.end >= logPage.size;
        // Stays on at the end of the file, where it fetches lines written since.
        newestBtn.disabled = busy || !logPage;
    }

    function beginLogs() {
        logError.classList.remove('visible');
        logStatus.textContent = 'Loading…';
        setLogControls(true);
    }

    function failLogs(msg, fallback) {
        logPage = null;
        logText.hidden = true;
        logStatus.textContent = '';
        logError.textContent = typeof msg === 'string' ? msg : fallback;
        logError.classList.add('visible');
        setLogControls(false);
    }

    function loadLogList() {
        const chosen = logSelect.value;
        beginLogs();
        fetch(apiUrl('logs.php'))
            .then(readJson)
            .then(function (data) {
                logSelect.innerHTML = '<option value="">Choose a log…</option>' + data.logs.map(function (l) {
                    return '<option value="' + escHtml(l.name) + '"' + (l.readable ? '' : ' disabled') + '>' +
                        escHtml(l.name + ' - ' + fmtSize(l.size) + ' - ' + fmtDate(l.modified) +
                            (l.readable ? '' : ' - no permission to read it')) + '</option>';
                }).join('');
                logSelect.value = data.logs.some(function (l) { return l.name === chosen && l.readable; }) ? chosen : '';
                if (logSelect.value) {
                    loadLogPage('', true);
                    return;
                }
                logPage = null;
                logText.hidden = true;
                logStatus.textContent = data.logs.length ? '' : 'There are no logs yet.';
                setLogControls(false);
            })
            .catch(function (msg) { failLogs(msg, 'Failed to list the logs.'); });
    }

    function loadLogPage(position, scrollToEnd) {
        beginLogs();
        fetch(apiUrl('logs.php') + '?file=' + encodeURIComponent(logSelect.value) + position)
            .then(readJson)
            .then(function (data) {
                logPage = data;
                // textContent, because innerHTML would drop a page's leading blank line.
                logText.textContent = data.text;
                logText.hidden = data.size === 0;
                logText.scrollTop = scrollToEnd || data.past_end ? logText.scrollHeight : 0;
                logStatus.textContent =
                    (data.past_end ? 'This log was rotated while you were reading it, so these are its newest lines.  ' : '') +
                    (data.size === 0 ? 'This log is empty.'
                        : 'Showing ' + fmtSize(data.end - data.start) + ' of ' + fmtSize(data.size) +
                          (data.start === 0 && data.end >= data.size ? ', the whole log.'
                              : data.end >= data.size ? ', the newest lines.'
                              : data.start === 0 ? ', the oldest lines.'
                              : ', ending ' + (data.end / data.size * 100).toFixed(1) + '% of the way through.'));
                setLogControls(false);
            })
            .catch(function (msg) { failLogs(msg, 'Failed to read the log.'); });
    }

    document.getElementById('lv-header').addEventListener('click', function () {
        if (document.getElementById('card-logs').classList.contains('open')) loadLogList();
    });

    logSelect.addEventListener('change', function () {
        if (logSelect.value) { loadLogPage('', true); return; }
        logPage = null;
        logText.hidden = true;
        logStatus.textContent = '';
        logError.classList.remove('visible');
        setLogControls(false);
    });

    oldestBtn.addEventListener('click', function () { loadLogPage('&after=0', false); });
    olderBtn.addEventListener('click',  function () { loadLogPage('&before=' + logPage.start, true); });
    newerBtn.addEventListener('click',  function () { loadLogPage('&after=' + logPage.end, false); });
    newestBtn.addEventListener('click', function () { loadLogPage('', true); });
}());
</script>

<?php require __DIR__ . '/../app/partials/footer.php'; ?>
