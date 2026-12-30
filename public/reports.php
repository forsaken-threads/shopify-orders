<?php
declare(strict_types=1);

$config = require __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/permissions.php';

$me = requirePermission($config, 'reports');

// Sizes at zero become buttons only where a set could actually go through.
$canSetStock = userCan($me, 'adjust_inventory')
    && $config['shopify_location_id'] !== ''
    && $config['shopify_access_token'] !== '';

$canSeePayroll = userCan($me, 'manage_timecards');

$pageTitle  = 'Reports - Cent Notes';
$activePage = 'reports';
require __DIR__ . '/../app/partials/header.php';
?>
<style>
    /* ── Reports page layout ── */
    .reports-wrap {
        flex: 1;
        padding: 2rem;
        max-width: 85vw;
        margin: 0 auto;
        width: 100%;
    }

    /* ── Search box ── */
    .search-wrap {
        position: relative;
        max-width: 480px;
        margin-top: 1.25rem;
    }

    .search-input-row {
        position: relative;
        display: flex;
        align-items: center;
    }

    .search-icon {
        position: absolute;
        left: .8rem;
        color: #aaa;
        pointer-events: none;
    }

    .search-icon svg {
        width: 1rem;
        height: 1rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
        display: block;
    }

    .search-input {
        width: 100%;
        padding: .65rem .9rem .65rem 2.4rem;
        font-size: .88rem;
        border: 1px solid #d1d5db;
        border-radius: 7px;
        outline: none;
        font-family: inherit;
        color: #1a1a2e;
        background: #fff;
        transition: border-color .15s, box-shadow .15s;
    }

    .search-input:focus {
        border-color: #1a1a2e;
        box-shadow: 0 0 0 3px rgba(26,26,46,.08);
    }

    .search-input::placeholder { color: #bbb; }

    .search-clear {
        position: absolute;
        right: .7rem;
        background: none;
        border: none;
        cursor: pointer;
        color: #aaa;
        padding: .2rem;
        line-height: 0;
        display: none;
        transition: color .15s;
    }

    .search-clear:hover { color: #555; }

    .search-clear svg {
        width: .9rem;
        height: .9rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2.5;
        stroke-linecap: round;
        stroke-linejoin: round;
        display: block;
    }

    /* ── Autocomplete dropdown ── */
    .search-dropdown {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        box-shadow: 0 4px 16px rgba(0,0,0,.10);
        z-index: 100;
        overflow: hidden;
        display: none;
    }

    .search-dropdown.visible { display: block; }

    .dropdown-item {
        padding: .65rem 1rem;
        cursor: pointer;
        transition: background .1s;
        border-bottom: 1px solid #f5f5f5;
    }

    .dropdown-item:last-child { border-bottom: none; }
    .dropdown-item:hover { background: #f7f8fb; }
    .dropdown-item.focused { background: #f0f2f5; }

    .dropdown-item-title {
        font-size: .875rem;
        font-weight: 600;
        color: #1a1a2e;
    }

    .dropdown-item-vendor {
        font-size: .75rem;
        color: #888;
        margin-top: .1rem;
    }

    .dropdown-empty {
        padding: .85rem 1rem;
        font-size: .85rem;
        color: #aaa;
        text-align: center;
    }

    /* ── Results area ── */
    .results-area {
        margin-top: 1.5rem;
        display: none;
    }

    .results-area.visible { display: block; }

    .results-product-header {
        display: flex;
        align-items: baseline;
        gap: .75rem;
        margin-bottom: 1.25rem;
    }

    .results-product-name {
        font-size: 1.05rem;
        font-weight: 700;
    }

    .results-product-vendor {
        font-size: .8rem;
        color: #888;
    }

    .results-clear-btn {
        margin-left: auto;
        background: none;
        border: 1px solid #e2e8f0;
        border-radius: 5px;
        font-size: .75rem;
        color: #888;
        cursor: pointer;
        padding: .25rem .65rem;
        font-family: inherit;
        transition: border-color .15s, color .15s;
    }

    .results-clear-btn:hover { border-color: #aab; color: #444; }

    /* ── Summary row ── */
    .summary-group-row {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 1.25rem;
    }

    .summary-group { flex: 1 1 auto; }

    .summary-group-label {
        font-size: .72rem;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: #1a1a2e;
        font-weight: 700;
        margin-bottom: .45rem;
    }

    .summary-pills {
        display: flex;
        gap: .75rem;
        margin-bottom: 1.25rem;
        flex-wrap: wrap;
    }

    .summary-group .summary-pills { margin-bottom: 0; }

    .summary-group-fulfilled .summary-pill { background: #eef0fb; }

    .summary-pill {
        background: #f0f2f5;
        border-radius: 8px;
        padding: .65rem 1.1rem;
        min-width: 120px;
    }

    .summary-pill-label {
        font-size: .72rem;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: #888;
        font-weight: 600;
        margin-bottom: .25rem;
    }

    .summary-pill-value {
        font-size: 1.3rem;
        font-weight: 700;
        color: #1a1a2e;
        font-variant-numeric: tabular-nums;
    }

    /* ── Variant table ── */
    .variant-table-wrap {
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        overflow: hidden;
    }

    .variant-table {
        width: 100%;
        border-collapse: collapse;
    }

    .variant-table thead { background: #1a1a2e; color: #fff; }

    .variant-table th {
        padding: .65rem 1rem;
        text-align: left;
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .06em;
        white-space: nowrap;
    }

    .variant-table th:not(:first-child) { text-align: right; }
    .variant-table th.col-group { text-align: center; }

    /* ── Fulfilled column group: subtle tint + a divider on the group edge ── */
    .variant-table .col-group-fulfilled { background: rgba(99, 102, 241, .06); }
    .variant-table thead .col-group-fulfilled { background: rgba(255, 255, 255, .08); }
    .variant-table .col-divide { border-left: 1px solid #e2e8f0; }
    .variant-table thead .col-divide { border-left: 1px solid rgba(255, 255, 255, .25); }

    .variant-table td {
        padding: .7rem 1rem;
        border-bottom: 1px solid #f0f0f0;
        font-size: .875rem;
        font-variant-numeric: tabular-nums;
    }

    .variant-table td:not(:first-child) { text-align: right; }

    .variant-table tbody tr:last-child td { border-bottom: none; }
    .variant-table tbody tr:hover td { background: #fafafa; }

    .variant-table tfoot td {
        padding: .7rem 1rem;
        font-size: .875rem;
        font-weight: 700;
        background: #f7f8fb;
        border-top: 2px solid #e2e8f0;
        font-variant-numeric: tabular-nums;
    }

    .variant-table tfoot td:not(:first-child) { text-align: right; }

    .pct-bar-wrap {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: .5rem;
    }

    .pct-bar {
        display: inline-block;
        height: 6px;
        border-radius: 3px;
        background: #1a1a2e;
        opacity: .18;
        min-width: 4px;
    }

    .pct-text { font-size: .8rem; color: #666; min-width: 3.5ch; text-align: right; }

    /* ── Loading / error states ── */
    .lookup-loading {
        display: none;
        align-items: center;
        gap: .6rem;
        padding: 1.25rem 0;
        font-size: .875rem;
        color: #888;
    }

    .lookup-loading.visible { display: flex; }

    .lookup-error {
        display: none;
        padding: .8rem 1rem;
        background: #fff5f5;
        border: 1px solid #fca5a5;
        border-radius: 7px;
        color: #b91c1c;
        font-size: .85rem;
        margin-top: 1rem;
    }

    .lookup-error.visible { display: block; }

    .source-note {
        font-size: .72rem;
        color: #aaa;
        margin-top: .75rem;
    }

    @media (max-width: 700px) {
        .reports-wrap { padding: 1rem; }
        .search-wrap { max-width: 100%; }
        .summary-pill { min-width: 100px; }
    }

    /* ── Top Customers card ── */
    .tc-controls {
        display: flex;
        align-items: center;
        gap: .6rem;
        flex-wrap: wrap;
        margin-top: 1.25rem;
    }

    .tc-control-label { font-size: .85rem; color: #555; }

    .tc-limit-input {
        width: 5rem;
        padding: .5rem .6rem;
        font-size: .88rem;
        font-family: inherit;
        border: 1px solid #d1d5db;
        border-radius: 7px;
        color: #1a1a2e;
        background: #fff;
    }

    .tc-limit-input:focus {
        outline: none;
        border-color: #1a1a2e;
        box-shadow: 0 0 0 3px rgba(26,26,46,.08);
    }

    .tc-period-select {
        padding: .5rem .6rem;
        font-size: .88rem;
        font-family: inherit;
        border: 1px solid #d1d5db;
        border-radius: 7px;
        color: #1a1a2e;
        background: #fff;
        cursor: pointer;
    }

    .tc-period-select:focus {
        outline: none;
        border-color: #1a1a2e;
        box-shadow: 0 0 0 3px rgba(26,26,46,.08);
    }

    .tc-load-btn {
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

    .tc-load-btn:hover { background: #2d2d5e; }
    .tc-load-btn:disabled { opacity: .5; cursor: default; }

    .tc-results-header {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-bottom: 1rem;
        flex-wrap: wrap;
    }

    .tc-results-count { font-size: .85rem; color: #555; font-weight: 600; }

    .tc-table-wrap {
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        overflow: auto;
    }

    .tc-table { width: 100%; border-collapse: collapse; }

    .tc-table thead { background: #1a1a2e; color: #fff; }

    .tc-table th {
        padding: .6rem 1rem;
        text-align: left;
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .05em;
        white-space: nowrap;
    }

    .tc-table th.tc-col-num { text-align: right; }

    .tc-table td {
        padding: .6rem 1rem;
        border-bottom: 1px solid #f0f0f0;
        font-size: .85rem;
        vertical-align: top;
    }

    .tc-table tbody tr:last-child td { border-bottom: none; }
    .tc-table tbody tr:hover td { background: #fafafa; }

    .tc-col-rank { width: 2.5rem; text-align: right; color: #888; font-variant-numeric: tabular-nums; }
    .tc-col-num  { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }

    .tc-cust-name  { font-weight: 600; color: #1a1a2e; }
    .tc-cust-email { font-size: .75rem; color: #888; margin-top: .15rem; }
    .tc-addr       { color: #444; line-height: 1.45; }
    .tc-addr-missing { color: #c0392b; font-style: italic; }

    .tc-modes {
        display: flex;
        gap: .5rem;
        flex-wrap: wrap;
        margin-top: 1.25rem;
    }

    .tc-modes .filter-link { font-family: inherit; cursor: pointer; }

    .tc-mode-note {
        font-size: .8rem;
        color: #666;
        margin-top: .85rem;
        line-height: 1.45;
    }

    .tc-mode-note:empty { display: none; }

    /* Highlight the column the active mode ranks by. */
    .tc-table.mode-spend    th.col-spent,
    .tc-table.mode-orders   th.col-orders,
    .tc-table.mode-items    th.col-items,
    .tc-table.mode-perorder th.col-perorder,
    .tc-table.mode-peritem  th.col-peritem  { background: #2d2d5e; }

    .tc-table.mode-spend    td.col-spent,
    .tc-table.mode-orders   td.col-orders,
    .tc-table.mode-items    td.col-items,
    .tc-table.mode-perorder td.col-perorder,
    .tc-table.mode-peritem  td.col-peritem  { background: #f5f7ff; font-weight: 700; color: #1a1a2e; }

    /* The lifetime-comparison column, shown only for a bounded timeframe. */
    .tc-table th[hidden] { display: none; }

    .tc-table th.col-alltime { background: #3d3d6b; }
    .tc-table td.col-alltime { color: #666; border-left: 1px solid #e2e8f0; }

    /* ── VIPs ── */
    .vip-col-score { text-align: center; width: 3.5rem; }
    .vip-score     { font-weight: 700; color: #1a1a2e; }
    .vip-col-stars { width: 6.5rem; }

    .vip-stars { display: inline-flex; gap: .2rem; }

    .vip-star svg {
        display: block;
        width: .95rem;
        height: .95rem;
        stroke-width: 1.75;
        stroke-linejoin: round;
    }

    .vip-star.on  svg { fill: #f0a500; stroke: #f0a500; }
    .vip-star.off svg { fill: none;    stroke: #d0d5dd; }

    .vip-empty {
        display: none;
        margin-top: 1rem;
        padding: 1.25rem;
        background: #f8f9fb;
        border: 1px dashed #d0d5dd;
        border-radius: 8px;
        font-size: .85rem;
        color: #555;
        line-height: 1.5;
    }

    .vip-empty.visible { display: block; }

    /* ── Bottles Sold ── */
    .bs-dates { display: inline-flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
    .bs-dates[hidden] { display: none; }

    .bs-date-input { width: auto; }

    .bs-note {
        padding: .6rem .9rem;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        border-radius: 7px;
        color: #92400e;
        font-size: .85rem;
        line-height: 1.45;
    }

    /* ── Slow Sellers ── */
    .ss-toggle {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        font-size: .85rem;
        color: #555;
        cursor: pointer;
    }

    .ss-never { color: #c0392b; font-weight: 600; }

    /* ── Out of Stock ── */
    .oos-sold-out { color: #c0392b; font-weight: 600; }

    /* A size at zero, as a button for a viewer who may set its stock. */
    .oos-set-btn {
        padding: .15rem .55rem;
        margin: .1rem .3rem .1rem 0;
        font-size: .78rem;
        font-weight: 600;
        font-family: inherit;
        color: #1a1a2e;
        background: #fff;
        border: 1px solid #d1d5db;
        border-radius: 5px;
        cursor: pointer;
        transition: border-color .15s, background .15s;
    }
    .oos-set-btn:hover { border-color: #1a1a2e; background: #f7f8fb; }
    .oos-set-done { color: #166534; font-weight: 600; }
    .oos-set-note { font-size: .8rem; color: #888; }

    /* ── Stalled Shipments ── */
    .st-table a { color: #1a1a2e; text-decoration-color: #c5c9d3; }
    .st-table a:hover { text-decoration-color: currentColor; }
    .st-table a.st-order { font-weight: 700; text-decoration: none; }
    .st-table a.st-order:hover { text-decoration: underline; }
    .st-table a.st-email { display: block; font-size: .8rem; color: #888; }
    .st-unscanned { color: #c0392b; font-weight: 600; }
    .st-since { display: block; font-size: .8rem; color: #888; }
    /* One click selects the whole number, which is always what gets copied. */
    .st-number { user-select: all; white-space: nowrap; }
    .st-table a.st-track { display: inline-block; margin-left: .3rem; color: #888; vertical-align: -2px; }
    .st-table a.st-track:hover { color: #1a1a2e; }
    .st-track svg { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
    .st-steps { margin-top: .35rem; }
    .st-step { display: block; font-size: .8rem; white-space: nowrap; cursor: pointer; }
    .st-step input { margin: 0 .3rem 0 0; vertical-align: -1px; cursor: pointer; }
    .st-step input:disabled { cursor: wait; }
    .st-step-date { color: #888; }
    .st-table tr.st-claimed > td { opacity: .45; }

    /* ── Payroll ── */
    /* The wrap scrolls, not the page: its sideways scrolling makes it the box
       a sticky heading sticks to. */
    .pr-wrap { max-height: 75vh; }
    .pr-table th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #1a1a2e;
        white-space: normal;
        vertical-align: bottom;
    }
    .pr-table th, .pr-table td { padding-left: .7rem; padding-right: .7rem; }
    .pr-table a { display: block; color: inherit; text-decoration: none; }
    .pr-table a:hover .pr-main { text-decoration: underline; }
    .pr-week { white-space: nowrap; font-weight: 600; color: #1a1a2e; }
    .pr-main { display: block; font-weight: 600; color: #1a1a2e; }
    .pr-sub  { display: block; font-size: .75rem; color: #888; margin-top: .1rem; }
    .pr-flag { display: block; font-size: .75rem; font-weight: 600; color: #92400e; margin-top: .1rem; }
    .pr-warning {
        margin-bottom: 1rem;
        padding: .7rem .9rem;
        font-size: .875rem;
        color: #92400e;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        border-radius: 6px;
    }
    .pr-warning[hidden] { display: none; }
    .pr-action-btn {
        margin-top: .3rem;
        padding: .15rem .55rem;
        font-size: .75rem;
        font-weight: 600;
        font-family: inherit;
        color: #1a1a2e;
        background: #fff;
        border: 1px solid #d1d5db;
        border-radius: 5px;
        cursor: pointer;
    }
    .pr-action-btn:hover { border-color: #1a1a2e; }
    .pr-action-btn:disabled { opacity: .5; cursor: default; }
    .pr-table td.pr-unpaid { background: #fffbeb; }
    .pr-table .pr-unpaid .pr-main,
    .pr-main.pr-est { color: #92400e; font-style: italic; }
    .pr-table .pr-total { background: #f5f7ff; }
    .pr-table tfoot td { border-top: 2px solid #1a1a2e; border-bottom: none; background: #f5f7ff; }
    .pr-total .pr-sub { white-space: normal; }
    .pr-est { font-size: .8rem; margin-top: .1rem; }

    /* ── Set-stock modal ── */
    .modal-overlay {
        position: fixed;
        inset: 0;
        z-index: 2000;
        display: flex;
        align-items: flex-start;
        justify-content: center;
        background: rgba(0,0,0,.55);
        padding: 8vh 1rem 1rem;
    }
    .modal-overlay[hidden] { display: none; }
    .modal-box {
        background: #fff;
        border-radius: 10px;
        box-shadow: 0 20px 60px rgba(0,0,0,.3);
        width: min(420px, 100%);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    .modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #e5e7eb;
    }
    .modal-header h2 { font-size: 1rem; font-weight: 700; }
    .modal-close {
        border: none;
        background: transparent;
        font-size: 1.4rem;
        color: #9ca3af;
        cursor: pointer;
        padding: 0 .25rem;
        line-height: 1;
    }
    .modal-close:hover { color: #1a1a2e; }
    .modal-body { padding: 1.25rem; }
    .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: .5rem;
        padding: 1rem 1.25rem;
        border-top: 1px solid #f0f0f0;
        background: #fafbfc;
    }
    .oos-set-product { font-size: .9rem; font-weight: 600; color: #1a1a2e; margin-bottom: .35rem; }
    .oos-set-hint { font-size: .8rem; color: #666; line-height: 1.5; margin-bottom: 1rem; }
    .oos-set-body label {
        display: block;
        font-size: .78rem;
        font-weight: 600;
        color: #555;
        margin-bottom: .35rem;
    }
    .oos-set-body input[type="number"] {
        width: 6rem;
        padding: .5rem .7rem;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        font-size: .88rem;
        font-family: inherit;
        color: #1a1a2e;
    }
    .oos-set-body input[type="number"]:focus {
        outline: none;
        border-color: #1a1a2e;
        box-shadow: 0 0 0 3px rgba(26,26,46,.08);
    }
    .oos-set-body .lookup-error { margin-top: .9rem; }
    .btn-cancel {
        padding: .5rem 1.1rem;
        background: transparent;
        color: #555;
        border: 1px solid #d1d5db;
        border-radius: 7px;
        font-size: .82rem;
        font-weight: 500;
        font-family: inherit;
        cursor: pointer;
    }
    .btn-cancel:hover { background: #f0f0f5; border-color: #c8d0e0; }

</style>

<div class="reports-wrap">
    <div class="page-header">
        <h1>Reports</h1>
        <span class="subtitle">Quick lookups and analytics</span>
    </div>

    <div class="accordion" id="accordion">

        <!-- ── Card 1: Product Profitability ── -->
        <div class="accordion-card" id="card-product-profitability">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-product-profitability"
                 onclick="toggleAccordion('card-product-profitability')">
                <div class="accordion-header-icon">
                    <!-- bar-chart icon -->
                    <svg viewBox="0 0 24 24">
                        <rect x="3"  y="12" width="4" height="9"/>
                        <rect x="10" y="7"  width="4" height="14"/>
                        <rect x="17" y="3"  width="4" height="18"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Product Profitability</h2>
                    <p>Total sales and per-variant revenue for any product.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-product-profitability">

                <!-- Search input -->
                <div class="search-wrap" id="pp-search-wrap">
                    <div class="search-input-row">
                        <span class="search-icon">
                            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        </span>
                        <input
                            type="text"
                            class="search-input"
                            id="pp-search-input"
                            placeholder="Search products by name…"
                            autocomplete="off"
                            spellcheck="false"
                        >
                        <button class="search-clear" id="pp-search-clear" tabindex="-1" aria-label="Clear search">
                            <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        </button>
                    </div>
                    <div class="search-dropdown" id="pp-dropdown" role="listbox"></div>
                </div>

                <!-- Loading -->
                <div class="lookup-loading" id="pp-loading">
                    <div class="spinner"></div>
                    Fetching sales data…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="pp-error"></div>

                <!-- Results -->
                <div class="results-area" id="pp-results">
                    <div class="results-product-header">
                        <span class="results-product-name" id="pp-product-name"></span>
                        <span class="results-product-vendor" id="pp-product-vendor"></span>
                        <button class="results-clear-btn" onclick="clearProfitability()">Clear</button>
                    </div>

                    <div class="summary-group-row">
                        <div class="summary-group">
                            <div class="summary-group-label">All Orders</div>
                            <div class="summary-pills">
                                <div class="summary-pill">
                                    <div class="summary-pill-label">Total Units Sold</div>
                                    <div class="summary-pill-value" id="pp-total-units">—</div>
                                </div>
                                <div class="summary-pill">
                                    <div class="summary-pill-label">Total Revenue</div>
                                    <div class="summary-pill-value" id="pp-total-revenue">—</div>
                                </div>
                            </div>
                        </div>
                        <div class="summary-group summary-group-fulfilled">
                            <div class="summary-group-label">Fulfilled</div>
                            <div class="summary-pills">
                                <div class="summary-pill">
                                    <div class="summary-pill-label">Units Fulfilled</div>
                                    <div class="summary-pill-value" id="pp-fulfilled-units">—</div>
                                </div>
                                <div class="summary-pill">
                                    <div class="summary-pill-label">Fulfilled Revenue</div>
                                    <div class="summary-pill-value" id="pp-fulfilled-revenue">—</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="variant-table-wrap">
                        <table class="variant-table">
                            <thead>
                                <tr>
                                    <th rowspan="2">Variant</th>
                                    <th colspan="3" class="col-group">All Orders</th>
                                    <th colspan="3" class="col-group col-group-fulfilled col-divide">Fulfilled</th>
                                    <th rowspan="2">Share</th>
                                </tr>
                                <tr>
                                    <th>Units</th>
                                    <th>ML</th>
                                    <th>Revenue</th>
                                    <th class="col-group-fulfilled col-divide">Units</th>
                                    <th class="col-group-fulfilled">ML</th>
                                    <th class="col-group-fulfilled">Revenue</th>
                                </tr>
                            </thead>
                            <tbody id="pp-variant-rows"></tbody>
                            <tfoot>
                                <tr>
                                    <td>Total</td>
                                    <td id="pp-foot-units">—</td>
                                    <td id="pp-foot-ml">—</td>
                                    <td id="pp-foot-revenue">—</td>
                                    <td id="pp-foot-fulfilled-units" class="col-group-fulfilled col-divide">—</td>
                                    <td id="pp-foot-fulfilled-ml" class="col-group-fulfilled">—</td>
                                    <td id="pp-foot-fulfilled-revenue" class="col-group-fulfilled">—</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <p class="source-note" id="pp-source-note"></p>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 2: Top Customers ── -->
        <div class="accordion-card" id="card-top-customers">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-top-customers"
                 onclick="toggleAccordion('card-top-customers')">
                <div class="accordion-header-icon">
                    <!-- users icon -->
                    <svg viewBox="0 0 24 24">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Top Customers</h2>
                    <p>Rank customers by spend, orders or items over any timeframe — with mailing addresses to view or export.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-top-customers">

                <div class="tc-modes" id="tc-modes" role="tablist" aria-label="Ranking basis">
                    <button type="button" class="filter-link active" data-mode="spend"     role="tab" aria-selected="true">Total spend</button>
                    <button type="button" class="filter-link"        data-mode="orders"    role="tab" aria-selected="false">Total orders</button>
                    <button type="button" class="filter-link"        data-mode="items"     role="tab" aria-selected="false">Total items</button>
                    <button type="button" class="filter-link"        data-mode="per_order" role="tab" aria-selected="false">Spend per order</button>
                    <button type="button" class="filter-link"        data-mode="per_item"  role="tab" aria-selected="false">Spend per item</button>
                </div>

                <div class="tc-controls">
                    <label class="tc-control-label" for="tc-limit">Show top</label>
                    <input type="number" id="tc-limit" class="tc-limit-input"
                           value="100" min="1" max="1000" step="1">
                    <span class="tc-control-label">customers over</span>
                    <select id="tc-period" class="tc-period-select" aria-label="Timeframe">
                        <option value="30d" selected>Last 30 days</option>
                        <option value="90d">Last 90 days</option>
                        <option value="ytd">Year to date</option>
                        <option value="ttm">Trailing 12 months</option>
                        <option value="all">All time</option>
                    </select>
                    <button type="button" class="tc-load-btn" id="tc-load-btn">Load</button>
                    <a class="btn-download" id="tc-csv-btn" href="#">Download CSV</a>
                </div>

                <p class="tc-mode-note" id="tc-mode-note"></p>

                <!-- Loading -->
                <div class="lookup-loading" id="tc-loading">
                    <div class="spinner"></div>
                    Crunching customer spend…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="tc-error"></div>

                <!-- Results -->
                <div class="results-area" id="tc-results">
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="tc-count"></span>
                    </div>
                    <div class="tc-table-wrap">
                        <table class="tc-table mode-spend" id="tc-table">
                            <thead>
                                <tr>
                                    <th class="tc-col-rank">#</th>
                                    <th>Customer</th>
                                    <th>Mailing Address</th>
                                    <th class="tc-col-num col-orders">Orders</th>
                                    <th class="tc-col-num col-items">Items</th>
                                    <th class="tc-col-num col-spent">Total Spent</th>
                                    <th class="tc-col-num col-perorder">$/Order</th>
                                    <th class="tc-col-num col-peritem">$/Item</th>
                                    <th class="tc-col-num col-alltime" id="tc-alltime-head" hidden>All Time</th>
                                </tr>
                            </thead>
                            <tbody id="tc-rows"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 3: VIPs ── -->
        <div class="accordion-card" id="card-vips">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-vips"
                 onclick="toggleAccordion('card-vips')">
                <div class="accordion-header-icon">
                    <!-- star icon -->
                    <svg viewBox="0 0 24 24">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>VIPs</h2>
                    <p>The fifty top customers from the nightly ranking — spend and items, over six months and over all time.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-vips">

                <div class="tc-controls">
                    <span class="tc-control-label" id="vip-asof"></span>
                    <button type="button" class="tc-load-btn" id="vip-load-btn">Reload</button>
                    <a class="btn-download" id="vip-csv-btn" href="#">Download CSV</a>
                </div>

                <p class="tc-mode-note">
                    A star is awarded for placing in the top fifty of each measure: spend and
                    items over the trailing six months, and spend and items over all time.
                    Customers tied on every measure are separated at random, so the last places
                    on the list can differ between runs even when nothing underneath has changed.
                </p>

                <!-- Loading -->
                <div class="lookup-loading" id="vip-loading">
                    <div class="spinner"></div>
                    Loading the VIP list…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="vip-error"></div>

                <!-- No list yet -->
                <div class="vip-empty" id="vip-empty">
                    No VIP list yet — the nightly ranking has not run on this deployment.
                    It scores every customer once a night and records the fifty highest;
                    the list appears here after the first run.
                </div>

                <!-- Results -->
                <div class="results-area" id="vip-results">
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="vip-count"></span>
                    </div>
                    <div class="tc-table-wrap">
                        <table class="tc-table" id="vip-table">
                            <thead>
                                <tr>
                                    <th class="tc-col-rank">#</th>
                                    <th>Customer</th>
                                    <th class="vip-col-score">Score</th>
                                    <th class="vip-col-stars">Stars</th>
                                    <th class="tc-col-num">6mo Spent</th>
                                    <th class="tc-col-num">6mo Items</th>
                                    <th class="tc-col-num">All-Time Spent</th>
                                    <th class="tc-col-num">All-Time Items</th>
                                </tr>
                            </thead>
                            <tbody id="vip-rows"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 4: Bottles Sold ── -->
        <div class="accordion-card" id="card-bottles-sold">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-bottles-sold"
                 onclick="toggleAccordion('card-bottles-sold')">
                <div class="accordion-header-icon">
                    <!-- bottle icon -->
                    <svg viewBox="0 0 24 24">
                        <path d="M10 2h4"/>
                        <path d="M10 2v5l-3 3.5V20a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-9.5L14 7V2"/>
                        <path d="M7 14h10"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Bottles Sold</h2>
                    <p>How many 1ml, 5ml and 10ml bottles sold over any timeframe — bundles counted as the bottles inside them.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-bottles-sold">

                <div class="tc-controls">
                    <label class="tc-control-label" for="bs-period">Bottles sold over</label>
                    <select id="bs-period" class="tc-period-select">
                        <option value="30d" selected>Last 30 days</option>
                        <option value="90d">Last 90 days</option>
                        <option value="ytd">Year to date</option>
                        <option value="ttm">Trailing 12 months</option>
                        <option value="all">All time</option>
                        <option value="custom">Custom</option>
                    </select>
                    <span class="bs-dates" id="bs-dates" hidden>
                        <label class="tc-control-label" for="bs-from">From</label>
                        <input type="date" id="bs-from" class="tc-limit-input bs-date-input">
                        <label class="tc-control-label" for="bs-to">To</label>
                        <input type="date" id="bs-to" class="tc-limit-input bs-date-input">
                    </span>
                    <button type="button" class="tc-load-btn" id="bs-load-btn">Load</button>
                </div>

                <!-- Loading -->
                <div class="lookup-loading" id="bs-loading">
                    <div class="spinner"></div>
                    Counting bottles…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="bs-error"></div>

                <!-- Results -->
                <div class="results-area" id="bs-results">
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="bs-timeframe"></span>
                    </div>
                    <div class="summary-pills">
                        <div class="summary-pill">
                            <div class="summary-pill-label">1ml</div>
                            <div class="summary-pill-value" id="bs-ml-1">—</div>
                        </div>
                        <div class="summary-pill">
                            <div class="summary-pill-label">5ml</div>
                            <div class="summary-pill-value" id="bs-ml-5">—</div>
                        </div>
                        <div class="summary-pill">
                            <div class="summary-pill-label">10ml</div>
                            <div class="summary-pill-value" id="bs-ml-10">—</div>
                        </div>
                    </div>
                    <p class="bs-note" id="bs-note" hidden></p>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 5: Slow Sellers ── -->
        <div class="accordion-card" id="card-slow-sellers">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-slow-sellers"
                 onclick="toggleAccordion('card-slow-sellers')">
                <div class="accordion-header-icon">
                    <!-- trending-down icon -->
                    <svg viewBox="0 0 24 24">
                        <polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/>
                        <polyline points="17 18 23 18 23 12"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Slow Sellers</h2>
                    <p>Active products that have sold 5ml or less, ever — including those that have never sold.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-slow-sellers">

                <div class="tc-controls">
                    <label class="ss-toggle">
                        <input type="checkbox" id="ss-bundles">
                        Count bottles sold in bundles
                    </label>
                    <button type="button" class="tc-load-btn" id="ss-load-btn">Load</button>
                </div>

                <!-- Loading -->
                <div class="lookup-loading" id="ss-loading">
                    <div class="spinner"></div>
                    Adding up sales…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="ss-error"></div>

                <!-- Results -->
                <div class="results-area" id="ss-results">
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="ss-count"></span>
                    </div>
                    <div class="tc-table-wrap">
                        <table class="tc-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="tc-col-num">Sold</th>
                                    <th class="tc-col-num">Last Sold</th>
                                    <th class="tc-col-num">Added</th>
                                </tr>
                            </thead>
                            <tbody id="ss-rows"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 6: Out of Stock ── -->
        <div class="accordion-card" id="card-out-of-stock">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-out-of-stock"
                 onclick="toggleAccordion('card-out-of-stock')">
                <div class="accordion-header-icon">
                    <!-- package icon -->
                    <svg viewBox="0 0 24 24">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                        <line x1="12" y1="22.08" x2="12" y2="12"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Out of Stock</h2>
                    <p>Active products with any size at zero inventory in Shopify, sold-out products first.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-out-of-stock">

                <div class="tc-controls">
                    <label class="tc-control-label" for="oos-size">Size</label>
                    <select id="oos-size" class="tc-period-select">
                        <option value="">All sizes</option>
                    </select>
                    <label class="ss-toggle">
                        <input type="checkbox" id="oos-sold-out">
                        Sold out only
                    </label>
                    <button type="button" class="tc-load-btn" id="oos-load-btn">Load</button>
                </div>

                <!-- Loading -->
                <div class="lookup-loading" id="oos-loading">
                    <div class="spinner"></div>
                    Checking stock…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="oos-error"></div>

                <!-- Results -->
                <div class="results-area" id="oos-results">
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="oos-count"></span>
                        <?php if ($canSetStock): ?>
                            <span class="oos-set-note">Click a size to set its stock in Shopify.</span>
                        <?php endif; ?>
                    </div>
                    <div class="tc-table-wrap">
                        <table class="tc-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Brand</th>
                                    <th>Out of Stock</th>
                                </tr>
                            </thead>
                            <tbody id="oos-rows"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <!-- ── Card 7: Stalled Shipments ── -->
        <div class="accordion-card" id="card-stalled-shipments">
            <div class="accordion-header" role="button" aria-expanded="false"
                 aria-controls="body-stalled-shipments"
                 onclick="toggleAccordion('card-stalled-shipments')">
                <div class="accordion-header-icon">
                    <!-- truck icon -->
                    <svg viewBox="0 0 24 24">
                        <rect x="1" y="3" width="15" height="13"/>
                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/>
                        <circle cx="5.5" cy="18.5" r="2.5"/>
                        <circle cx="18.5" cy="18.5" r="2.5"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Stalled Shipments</h2>
                    <p>Packages shipped in the last 30 days that tracking still does not show delivered, oldest first.  One with a step ticked stays for 60 days, the time USPS allows to file a claim.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-stalled-shipments">

                <div class="tc-controls">
                    <label class="tc-control-label" for="st-days">Not delivered after</label>
                    <input type="number" id="st-days" class="tc-limit-input"
                           value="7" min="1" max="29" step="1">
                    <span class="tc-control-label">days</span>
                    <button type="button" class="tc-load-btn" id="st-load-btn">Load</button>
                </div>

                <!-- Loading -->
                <div class="lookup-loading" id="st-loading">
                    <div class="spinner"></div>
                    Reading tracking…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="st-error"></div>

                <!-- Results -->
                <div class="results-area" id="st-results">
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="st-count"></span>
                    </div>
                    <div class="tc-table-wrap">
                        <table class="tc-table st-table">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th class="tc-col-num">Shipped</th>
                                    <th class="tc-col-num">Days</th>
                                    <th>Status</th>
                                    <th>Tracking</th>
                                </tr>
                            </thead>
                            <tbody id="st-rows"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->

        <?php if ($canSeePayroll): ?>
        <!-- ── Card 8: Payroll ── -->
        <div class="accordion-card" id="card-payroll">
            <div class="accordion-header" id="pr-header" role="button" aria-expanded="false"
                 aria-controls="body-payroll"
                 onclick="toggleAccordion('card-payroll')">
                <div class="accordion-header-icon">
                    <!-- dollar icon -->
                    <svg viewBox="0 0 24 24">
                        <line x1="12" y1="1" x2="12" y2="23"/>
                        <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                    </svg>
                </div>
                <div class="accordion-header-text">
                    <h2>Payroll</h2>
                    <p>What each employee was paid for each pay week of a year, and finished weeks still to be approved or marked paid.</p>
                </div>
                <div class="accordion-chevron">
                    <svg viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
            </div>

            <div class="accordion-body" id="body-payroll">

                <div class="tc-controls">
                    <label class="tc-control-label" for="pr-year">Pay weeks starting in</label>
                    <select id="pr-year" class="tc-period-select"></select>
                    <a class="btn-download" id="pr-csv-btn" href="#">Download CSV</a>
                </div>

                <p class="tc-mode-note">
                    Paid amounts are what was recorded when the week was marked paid.  Estimates use
                    the week's hours and rate, and are never added to the paid totals.  Finished
                    weeks nobody has approved are totalled on their own.  The current week is left
                    out unless it is already approved.
                </p>

                <!-- Loading -->
                <div class="lookup-loading" id="pr-loading">
                    <div class="spinner"></div>
                    Adding up pay weeks…
                </div>

                <!-- Error -->
                <div class="lookup-error" id="pr-error"></div>

                <!-- Results -->
                <div class="results-area" id="pr-results">
                    <p class="pr-warning" id="pr-warning" hidden></p>
                    <div class="tc-results-header">
                        <span class="tc-results-count" id="pr-count"></span>
                        <span class="bs-note" id="pr-hidden" hidden>This report leaves out people you do not have access to.</span>
                    </div>
                    <div class="tc-table-wrap pr-wrap">
                        <table class="tc-table pr-table">
                            <thead id="pr-head"></thead>
                            <tbody id="pr-rows"></tbody>
                            <tfoot id="pr-foot"></tfoot>
                        </table>
                    </div>
                </div>

            </div><!-- /accordion-body -->
        </div><!-- /card -->
        <?php endif; ?>

    </div><!-- /accordion -->
</div>

<?php if ($canSetStock): ?>
<!-- ── Set-stock modal (Out of Stock) ─────────────────────────────────── -->
<div id="oos-set-modal" class="modal-overlay" hidden role="dialog" aria-modal="true" aria-labelledby="oos-set-title">
    <div class="modal-box">
        <div class="modal-header">
            <h2 id="oos-set-title">Set stock in Shopify</h2>
            <button type="button" class="modal-close" id="oos-set-close" aria-label="Close">&times;</button>
        </div>
        <form id="oos-set-form" autocomplete="off">
            <div class="modal-body oos-set-body">
                <p class="oos-set-product" id="oos-set-product"></p>
                <p class="oos-set-hint" id="oos-set-hint"></p>
                <label for="oos-set-qty">How many you have now</label>
                <input type="number" id="oos-set-qty" min="1" max="999" step="1" required>
                <div class="lookup-error" id="oos-set-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" id="oos-set-cancel">Cancel</button>
                <button type="submit" class="tc-load-btn" id="oos-set-submit">Set in Shopify</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    'use strict';

    // toggleAccordion and escHtml are provided by app/partials/header.php.

    // ── Product Profitability lookup ───────────────────────────────────────────

    const input      = document.getElementById('pp-search-input');
    const clearBtn   = document.getElementById('pp-search-clear');
    const dropdown   = document.getElementById('pp-dropdown');
    const loadingEl  = document.getElementById('pp-loading');
    const errorEl    = document.getElementById('pp-error');
    const resultsEl  = document.getElementById('pp-results');

    let debounceTimer   = null;
    let activeIndex     = -1;
    let dropdownItems   = [];
    let searchAbort     = null;

    // Show/hide the clear ×
    input.addEventListener('input', function () {
        clearBtn.style.display = this.value.length > 0 ? 'block' : 'none';
        scheduleSearch(this.value.trim());
    });

    clearBtn.addEventListener('click', function () {
        input.value = '';
        clearBtn.style.display = 'none';
        hideDropdown();
        input.focus();
    });

    // Close dropdown when clicking outside
    document.addEventListener('click', function (e) {
        if (!document.getElementById('pp-search-wrap').contains(e.target)) {
            hideDropdown();
        }
    });

    // Keyboard nav in dropdown
    input.addEventListener('keydown', function (e) {
        if (!dropdown.classList.contains('visible')) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setFocused(Math.min(activeIndex + 1, dropdownItems.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setFocused(Math.max(activeIndex - 1, 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (activeIndex >= 0 && activeIndex < dropdownItems.length) {
                selectProduct(dropdownItems[activeIndex]);
            }
        } else if (e.key === 'Escape') {
            hideDropdown();
        }
    });

    function setFocused(idx) {
        const rows = dropdown.querySelectorAll('.dropdown-item');
        rows.forEach((r, i) => r.classList.toggle('focused', i === idx));
        activeIndex = idx;
    }

    function scheduleSearch(q) {
        clearTimeout(debounceTimer);
        if (q.length < 2) { hideDropdown(); return; }
        debounceTimer = setTimeout(() => runSearch(q), 300);
    }

    function runSearch(q) {
        if (searchAbort) searchAbort.abort();
        searchAbort = new AbortController();

        fetch(apiUrl('product-search.php?q=') + encodeURIComponent(q), { signal: searchAbort.signal })
            .then(r => r.json())
            .then(products => renderDropdown(products))
            .catch(err => {
                if (err.name !== 'AbortError') hideDropdown();
            });
    }

    function renderDropdown(products) {
        activeIndex   = -1;
        dropdownItems = products;
        dropdown.innerHTML = '';

        if (products.length === 0) {
            dropdown.innerHTML = '<div class="dropdown-empty">No products found.</div>';
        } else {
            products.forEach(function (p, i) {
                const el = document.createElement('div');
                el.className    = 'dropdown-item';
                el.setAttribute('role', 'option');
                el.innerHTML =
                    '<div class="dropdown-item-title">' + escHtml(p.title) + '</div>' +
                    (p.vendor ? '<div class="dropdown-item-vendor">' + escHtml(p.vendor) + '</div>' : '');
                el.addEventListener('mousedown', function (e) {
                    e.preventDefault(); // prevent blur before click
                    selectProduct(p);
                });
                el.addEventListener('mousemove', function () { setFocused(i); });
                dropdown.appendChild(el);
            });
        }

        dropdown.classList.add('visible');
    }

    function hideDropdown() {
        dropdown.classList.remove('visible');
        dropdown.innerHTML = '';
        dropdownItems = [];
        activeIndex   = -1;
    }

    function selectProduct(product) {
        hideDropdown();
        input.value                = product.title;
        clearBtn.style.display     = 'block';

        clearResults();
        showLoading(true);
        showError('');

        fetch(apiUrl('product-profitability.php?product_id=') + encodeURIComponent(product.shopify_product_id))
            .then(function (r) {
                if (!r.ok) return r.json().then(d => Promise.reject(d.error || 'Server error'));
                return r.json();
            })
            .then(function (data) {
                showLoading(false);
                renderResults(data);
            })
            .catch(function (msg) {
                showLoading(false);
                showError(typeof msg === 'string' ? msg : 'Failed to load sales data.');
            });
    }

    window.clearProfitability = function () {
        input.value            = '';
        clearBtn.style.display = 'none';
        clearResults();
        showError('');
    };

    function clearResults() {
        resultsEl.classList.remove('visible');
    }

    function showLoading(on) {
        loadingEl.classList.toggle('visible', on);
    }

    function showError(msg) {
        errorEl.textContent = msg;
        errorEl.classList.toggle('visible', msg !== '');
    }

    function renderResults(data) {
        const product      = data.product;
        const summary      = data.summary;
        const variants     = data.variants;
        const totalRevenue = summary.total_revenue;

        document.getElementById('pp-product-name').textContent        = product.title;
        document.getElementById('pp-product-vendor').textContent      = product.vendor ? product.vendor : '';
        document.getElementById('pp-total-units').textContent         = fmtNum(summary.total_units);
        document.getElementById('pp-total-revenue').textContent       = fmtCurrency(totalRevenue);
        document.getElementById('pp-fulfilled-units').textContent     = fmtNum(summary.fulfilled_units);
        document.getElementById('pp-fulfilled-revenue').textContent   = fmtCurrency(summary.fulfilled_revenue);
        document.getElementById('pp-foot-units').textContent          = fmtNum(summary.total_units);
        document.getElementById('pp-foot-ml').textContent             = fmtNum(summary.total_ml);
        document.getElementById('pp-foot-revenue').textContent        = fmtCurrency(totalRevenue);
        document.getElementById('pp-foot-fulfilled-units').textContent   = fmtNum(summary.fulfilled_units);
        document.getElementById('pp-foot-fulfilled-ml').textContent      = fmtNum(summary.fulfilled_ml);
        document.getElementById('pp-foot-fulfilled-revenue').textContent = fmtCurrency(summary.fulfilled_revenue);

        const tbody = document.getElementById('pp-variant-rows');
        tbody.innerHTML = '';

        if (variants.length === 0) {
            const tr = document.createElement('tr');
            tr.innerHTML = '<td colspan="8" style="text-align:center;color:#aaa;padding:1.25rem 1rem;">No sales found for this product.</td>';
            tbody.appendChild(tr);
        } else {
            variants.forEach(function (v) {
                const pct    = totalRevenue > 0 ? (v.total_revenue / totalRevenue * 100) : 0;
                const barPct = Math.max(pct, 2);
                const tr     = document.createElement('tr');
                tr.innerHTML =
                    '<td>' + escHtml(v.variant_title) + '</td>' +
                    '<td>' + fmtNum(v.total_units) + '</td>' +
                    '<td>' + fmtNum(v.total_ml) + '</td>' +
                    '<td>' + fmtCurrency(v.total_revenue) + '</td>' +
                    '<td class="col-group-fulfilled col-divide">' + fmtNum(v.fulfilled_units) + '</td>' +
                    '<td class="col-group-fulfilled">' + fmtNum(v.fulfilled_ml) + '</td>' +
                    '<td class="col-group-fulfilled">' + fmtCurrency(v.fulfilled_revenue) + '</td>' +
                    '<td><div class="pct-bar-wrap">' +
                        '<span class="pct-text">' + pct.toFixed(1) + '%</span>' +
                        '<span class="pct-bar" style="width:' + Math.round(barPct * 0.6) + 'px"></span>' +
                    '</div></td>';
                tbody.appendChild(tr);
            });
        }

        const srcMap = { shopify_api: 'Live data from Shopify Admin API.', local_db: 'Based on orders synced to local database.' };
        document.getElementById('pp-source-note').textContent = srcMap[data.source] || '';

        resultsEl.classList.add('visible');
    }

    // ── Formatters ─────────────────────────────────────────────────────────────

    function fmtNum(n) {
        return Number(n).toLocaleString();
    }

    function fmtCurrency(n) {
        return '$' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

})();
</script>

<script>
(function () {
    'use strict';

    // escHtml, apiUrl and toggleAccordion are provided by app/partials/header.php.

    // ── Top Customers lookup ────────────────────────────────────────────────────

    const limitInput = document.getElementById('tc-limit');
    const loadBtn    = document.getElementById('tc-load-btn');
    const csvBtn     = document.getElementById('tc-csv-btn');
    const modesEl    = document.getElementById('tc-modes');
    const periodEl   = document.getElementById('tc-period');
    const noteEl     = document.getElementById('tc-mode-note');
    const loadingEl  = document.getElementById('tc-loading');
    const errorEl    = document.getElementById('tc-error');
    const resultsEl  = document.getElementById('tc-results');
    const countEl    = document.getElementById('tc-count');
    const tableEl    = document.getElementById('tc-table');
    const rowsEl     = document.getElementById('tc-rows');
    const allTimeTh  = document.getElementById('tc-alltime-head');

    let activeMode = 'spend';

    const MODE_CLASS = {
        spend: 'mode-spend', orders: 'mode-orders', items: 'mode-items',
        per_order: 'mode-perorder', per_item: 'mode-peritem',
    };
    // Heading and formatting for the lifetime-comparison column, which mirrors
    // whichever metric the active mode ranks by.
    const MODE_METRIC = {
        spend:     { label: 'All-Time Spend',   field: 'spent',       currency: true  },
        orders:    { label: 'All-Time Orders',  field: 'order_count', currency: false },
        items:     { label: 'All-Time Items',   field: 'items',       currency: false },
        per_order: { label: 'All-Time $/Order', field: 'per_order',   currency: true  },
        per_item:  { label: 'All-Time $/Item',  field: 'per_item',    currency: true  },
    };
    const PERIOD_LABEL = {
        all: 'All time', '30d': 'Last 30 days', '90d': 'Last 90 days',
        ytd: 'Year to date', ttm: 'Trailing 12 months',
    };

    function clampLimit() {
        let n = parseInt(limitInput.value, 10);
        if (!Number.isFinite(n) || n < 1) n = 1;
        if (n > 1000) n = 1000;
        return n;
    }

    function fmtCurrency(n) {
        return '$' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtInt(n) { return Number(n).toLocaleString(); }

    function addressHtml(c) {
        const lines = [];
        if (c.company)  lines.push(escHtml(c.company));
        if (c.address1) lines.push(escHtml(c.address1));
        if (c.address2) lines.push(escHtml(c.address2));
        let cityLine = [c.city, c.state].filter(Boolean).join(', ');
        if (c.zip) cityLine = (cityLine ? cityLine + ' ' : '') + c.zip;
        if (cityLine) lines.push(escHtml(cityLine));
        if (c.country && c.country !== 'US') lines.push(escHtml(c.country));
        return lines.length ? lines.join('<br>') : '<span class="tc-addr-missing">No address on file</span>';
    }

    function noteFor(data) {
        let note;
        if (data.mode === 'orders') {
            note = 'Ranked by total number of orders placed.';
        } else if (data.mode === 'items') {
            note = 'Ranked by total number of items purchased.';
        } else if (data.mode === 'per_order' || data.mode === 'per_item') {
            const perOrder = data.mode === 'per_order';
            const unit = perOrder ? 'orders' : 'items';
            const pct = data.total_customers ? Math.round(100 * data.pool_size / data.total_customers) : 0;
            note = 'Ranked by ' +
                (perOrder ? 'average order value (total spent ÷ orders)'
                          : 'average spend per item (total spent ÷ items)') +
                ', among the ' + fmtInt(data.pool_size) + ' customers with at least ' +
                fmtInt(data.ratio_floor) + ' ' + unit + ' — the top ' + pct + '% by volume.';
        } else {
            note = 'Ranked by total amount spent.';
        }
        if (data.period !== 'all') {
            note += ' Figures cover ' + (PERIOD_LABEL[data.period] || '').toLowerCase() +
                '; the All Time column shows each customer’s lifetime figure for comparison.';
        }
        return note;
    }

    function load() {
        const n = clampLimit();
        limitInput.value = n;
        loadBtn.disabled = true;
        errorEl.classList.remove('visible');
        resultsEl.classList.remove('visible');
        loadingEl.classList.add('visible');

        fetch(apiUrl('top-customers.php?mode=' + encodeURIComponent(activeMode) + '&period=' + encodeURIComponent(periodEl.value) + '&limit=' + n))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                render(data);
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to load customers.';
                errorEl.classList.add('visible');
            });
    }

    function render(data) {
        const list    = data.customers || [];
        const metric  = MODE_METRIC[data.mode] || MODE_METRIC.spend;
        const showAll = data.period !== 'all';

        tableEl.className = 'tc-table ' + (MODE_CLASS[data.mode] || 'mode-spend');
        allTimeTh.hidden = !showAll;
        allTimeTh.textContent = metric.label;

        countEl.textContent = 'Top ' + list.length + ' customer' + (list.length === 1 ? '' : 's') +
            ' · ' + (PERIOD_LABEL[data.period] || 'All time');
        noteEl.textContent = noteFor(data);

        rowsEl.innerHTML = '';
        if (list.length === 0) {
            const cols = tableEl.querySelectorAll('thead th:not([hidden])').length;
            rowsEl.innerHTML = '<tr><td colspan="' + cols + '" style="text-align:center;color:#aaa;padding:1.5rem;">' +
                'No customers with orders in this timeframe.</td></tr>';
        } else {
            let html = '';
            list.forEach(function (c) {
                html += '<tr>' +
                    '<td class="tc-col-rank">' + c.rank + '</td>' +
                    '<td><div class="tc-cust-name">' + escHtml(c.name || '—') + '</div>' +
                        '<div class="tc-cust-email">' + escHtml(c.email) + '</div></td>' +
                    '<td class="tc-addr">' + addressHtml(c) + '</td>' +
                    '<td class="tc-col-num col-orders">' + fmtInt(c.order_count) + '</td>' +
                    '<td class="tc-col-num col-items">' + fmtInt(c.items) + '</td>' +
                    '<td class="tc-col-num col-spent">' + fmtCurrency(c.spent) + '</td>' +
                    '<td class="tc-col-num col-perorder">' + fmtCurrency(c.per_order) + '</td>' +
                    '<td class="tc-col-num col-peritem">' + fmtCurrency(c.per_item) + '</td>' +
                    (showAll
                        ? '<td class="tc-col-num col-alltime">' +
                              (metric.currency ? fmtCurrency(c.all_time) : fmtInt(c.all_time)) + '</td>'
                        : '') +
                    '</tr>';
            });
            rowsEl.innerHTML = html;
        }
        resultsEl.classList.add('visible');
    }

    function setMode(mode) {
        if (mode === activeMode) return;
        activeMode = mode;
        modesEl.querySelectorAll('.filter-link').forEach(function (b) {
            const on = b.dataset.mode === mode;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    }

    modesEl.addEventListener('click', function (e) {
        const btn = e.target.closest('.filter-link');
        if (!btn) return;
        setMode(btn.dataset.mode);
        load();
    });

    loadBtn.addEventListener('click', load);

    limitInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); load(); }
    });

    // Re-run when the timeframe changes (only if results are already showing).
    periodEl.addEventListener('change', function () {
        if (resultsEl.classList.contains('visible')) load();
    });

    // CSV downloads directly from the current mode + period + limit — no need to load the table first.
    csvBtn.addEventListener('click', function (e) {
        e.preventDefault();
        const n = clampLimit();
        limitInput.value = n;
        window.location.href = apiUrl('top-customers.php?format=csv&mode=' + encodeURIComponent(activeMode) +
            '&period=' + encodeURIComponent(periodEl.value) + '&limit=' + n);
    });
}());
</script>

<script>
(function () {
    'use strict';

    // escHtml, apiUrl and toggleAccordion are provided by app/partials/header.php.

    // ── VIPs ────────────────────────────────────────────────────────────────────

    const cardEl    = document.getElementById('card-vips');
    const asOfEl    = document.getElementById('vip-asof');
    const loadBtn   = document.getElementById('vip-load-btn');
    const csvBtn    = document.getElementById('vip-csv-btn');
    const loadingEl = document.getElementById('vip-loading');
    const errorEl   = document.getElementById('vip-error');
    const emptyEl   = document.getElementById('vip-empty');
    const resultsEl = document.getElementById('vip-results');
    const countEl   = document.getElementById('vip-count');
    const rowsEl    = document.getElementById('vip-rows');

    // The four measures in the order the ranking compares them, with the label
    // each star carries as a tooltip.
    const STARS = [
        ['star_6m_spend', 'Top 50 by spend, last six months'],
        ['star_6m_items', 'Top 50 by items, last six months'],
        ['star_at_spend', 'Top 50 by spend, all time'],
        ['star_at_items', 'Top 50 by items, all time'],
    ];

    const STAR_SVG = '<svg viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 ' +
        '17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';

    let loaded = false;

    function fmtCurrency(n) {
        return '$' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtInt(n) { return Number(n).toLocaleString(); }

    function starsHtml(v) {
        let html = '<span class="vip-stars">';
        STARS.forEach(function (star) {
            const held = v[star[0]] === 1;
            html += '<span class="vip-star ' + (held ? 'on' : 'off') + '" title="' +
                escHtml(star[1] + (held ? '' : ' — not held')) + '">' + STAR_SVG + '</span>';
        });
        return html + '</span>';
    }

    function load() {
        loadBtn.disabled = true;
        errorEl.classList.remove('visible');
        emptyEl.classList.remove('visible');
        resultsEl.classList.remove('visible');
        loadingEl.classList.add('visible');

        fetch(apiUrl('vips.php'))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                render(data);
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to load the VIP list.';
                errorEl.classList.add('visible');
            });
    }

    function render(data) {
        const list = data.vips || [];

        // No run yet is a normal state on a fresh deploy, not an empty table.
        if (list.length === 0) {
            asOfEl.textContent = '';
            csvBtn.hidden = true;
            emptyEl.classList.add('visible');
            return;
        }

        csvBtn.hidden = false;
        asOfEl.textContent = 'As of ' + data.computed_on;
        countEl.textContent = list.length + ' VIP' + (list.length === 1 ? '' : 's');

        let html = '';
        list.forEach(function (v) {
            html += '<tr>' +
                '<td class="tc-col-rank">' + v.rank + '</td>' +
                '<td><div class="tc-cust-name">' + escHtml(v.name || '—') + '</div>' +
                    '<div class="tc-cust-email">' + escHtml(v.email) + '</div></td>' +
                '<td class="vip-col-score"><span class="vip-score">' + v.score + '</span></td>' +
                '<td class="vip-col-stars">' + starsHtml(v) + '</td>' +
                '<td class="tc-col-num">' + fmtCurrency(v.spend_6m) + '</td>' +
                '<td class="tc-col-num">' + fmtInt(v.items_6m) + '</td>' +
                '<td class="tc-col-num">' + fmtCurrency(v.spend_at) + '</td>' +
                '<td class="tc-col-num">' + fmtInt(v.items_at) + '</td>' +
                '</tr>';
        });
        rowsEl.innerHTML = html;
        resultsEl.classList.add('visible');
    }

    // Nothing to configure, so the list loads itself the first time the card is
    // opened rather than making the operator press a button to see it.
    cardEl.querySelector('.accordion-header').addEventListener('click', function () {
        if (!loaded && cardEl.classList.contains('open')) {
            loaded = true;
            load();
        }
    });

    loadBtn.addEventListener('click', load);

    csvBtn.addEventListener('click', function (e) {
        e.preventDefault();
        window.location.href = apiUrl('vips.php?format=csv');
    });
}());
</script>

<script>
(function () {
    'use strict';

    // apiUrl and toggleAccordion are provided by app/partials/header.php.

    // ── Bottles Sold ────────────────────────────────────────────────────────────

    const periodEl    = document.getElementById('bs-period');
    const datesEl     = document.getElementById('bs-dates');
    const fromEl      = document.getElementById('bs-from');
    const toEl        = document.getElementById('bs-to');
    const loadBtn     = document.getElementById('bs-load-btn');
    const loadingEl   = document.getElementById('bs-loading');
    const errorEl     = document.getElementById('bs-error');
    const resultsEl   = document.getElementById('bs-results');
    const timeframeEl = document.getElementById('bs-timeframe');
    const noteEl      = document.getElementById('bs-note');

    const PERIOD_LABEL = {
        all: 'All time', '30d': 'Last 30 days', '90d': 'Last 90 days',
        ytd: 'Year to date', ttm: 'Trailing 12 months',
    };

    function fmtInt(n) { return Number(n).toLocaleString(); }

    function plural(n, one, many) { return n === 1 ? one : many; }

    // new Date('2026-08-01') is midnight UTC, which is still 31 July anywhere
    // west of Greenwich, so the parts go in as local time instead.
    function fmtDate(iso) {
        const p = iso.split('-').map(Number);
        return new Date(p[0], p[1] - 1, p[2])
            .toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
    }

    function noteFor(unexpanded) {
        const notes = [];
        let n = unexpanded.not_set_up;
        if (n > 0) {
            notes.push(fmtInt(n) + plural(n, ' bundle', ' bundles') + ' sold in this timeframe ' +
                plural(n, 'is', 'are') + ' not counted above: ' + plural(n, 'its', 'their') +
                ' contents need setting up on the Bundles page.');
        }
        n = unexpanded.not_on_bundles_page;
        if (n > 0) {
            notes.push(fmtInt(n) + plural(n, ' bundle', ' bundles') + ' sold in this timeframe ' +
                plural(n, 'is', 'are') + ' not counted above: ' + plural(n, 'it is a draft', 'they are drafts') +
                ' or no longer in the product catalog, so ' + plural(n, 'its', 'their') + ' contents are not recorded.');
        }
        return notes.join(' ');
    }

    function load() {
        let query = 'period=' + encodeURIComponent(periodEl.value);
        if (periodEl.value === 'custom') {
            query += '&from=' + encodeURIComponent(fromEl.value) + '&to=' + encodeURIComponent(toEl.value);
        }

        loadBtn.disabled = true;
        errorEl.classList.remove('visible');
        resultsEl.classList.remove('visible');
        loadingEl.classList.add('visible');

        fetch(apiUrl('bottles-sold.php?' + query))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                render(data);
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to count bottles.';
                errorEl.classList.add('visible');
            });
    }

    function render(data) {
        let timeframe = PERIOD_LABEL[data.period];
        if (data.period === 'custom') {
            timeframe = data.from === data.to
                ? fmtDate(data.from)
                : fmtDate(data.from) + ' – ' + fmtDate(data.to);
        }
        timeframeEl.textContent = 'Bottles sold · ' + timeframe;

        data.sizes.forEach(function (s) {
            document.getElementById('bs-ml-' + s.ml).textContent = fmtInt(s.bottles);
        });

        const note = noteFor(data.unexpanded);
        noteEl.textContent = note;
        noteEl.hidden = note === '';

        resultsEl.classList.add('visible');
    }

    periodEl.addEventListener('change', function () {
        const custom = periodEl.value === 'custom';
        datesEl.hidden = !custom;
        // Custom's dates are still empty the moment it is picked, so it waits
        // for Load rather than answering with an error.
        if (!custom && resultsEl.classList.contains('visible')) load();
    });

    loadBtn.addEventListener('click', load);
}());
</script>

<script>
(function () {
    'use strict';

    // escHtml, apiUrl and toggleAccordion are provided by app/partials/header.php.

    // ── Slow Sellers ────────────────────────────────────────────────────────────

    const bundlesEl = document.getElementById('ss-bundles');
    const loadBtn   = document.getElementById('ss-load-btn');
    const loadingEl = document.getElementById('ss-loading');
    const errorEl   = document.getElementById('ss-error');
    const resultsEl = document.getElementById('ss-results');
    const countEl   = document.getElementById('ss-count');
    const rowsEl    = document.getElementById('ss-rows');

    function fmtInt(n) { return Number(n).toLocaleString(); }

    // new Date('2026-08-01') is midnight UTC, which is still 31 July anywhere
    // west of Greenwich, so the parts go in as local time instead.
    function fmtDate(iso) {
        if (!iso) return '';
        const p = iso.split('-').map(Number);
        return new Date(p[0], p[1] - 1, p[2])
            .toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
    }

    function load() {
        loadBtn.disabled = true;
        errorEl.classList.remove('visible');
        resultsEl.classList.remove('visible');
        loadingEl.classList.add('visible');

        fetch(apiUrl('slow-sellers.php?bundles=' + (bundlesEl.checked ? '1' : '0')))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                render(data);
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to load slow sellers.';
                errorEl.classList.add('visible');
            });
    }

    function render(data) {
        const list  = data.products || [];
        const never = list.filter(function (p) { return p.ml === 0; }).length;

        countEl.textContent = fmtInt(list.length) + ' product' + (list.length === 1 ? '' : 's') +
            ' · ' + fmtInt(never) + ' never sold';

        if (list.length === 0) {
            rowsEl.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#aaa;padding:1.5rem;">' +
                'Every active product has sold more than ' + data.max_ml + 'ml.</td></tr>';
        } else {
            let html = '';
            list.forEach(function (p) {
                html += '<tr>' +
                    '<td>' + escHtml(p.title) + '</td>' +
                    '<td class="tc-col-num">' +
                        (p.ml === 0 ? '<span class="ss-never">Never sold</span>' : fmtInt(p.ml) + 'ml') + '</td>' +
                    '<td class="tc-col-num">' + fmtDate(p.last_sold) + '</td>' +
                    '<td class="tc-col-num">' + fmtDate(p.added) + '</td>' +
                    '</tr>';
            });
            rowsEl.innerHTML = html;
        }
        resultsEl.classList.add('visible');
    }

    bundlesEl.addEventListener('change', load);
    loadBtn.addEventListener('click', load);
}());
</script>

<script>
(function () {
    'use strict';

    // escHtml and apiUrl are provided by app/partials/header.php.

    // ── Out of Stock ────────────────────────────────────────────────────────────

    const sizeEl    = document.getElementById('oos-size');
    const soldOutEl = document.getElementById('oos-sold-out');
    const loadBtn   = document.getElementById('oos-load-btn');
    const loadingEl = document.getElementById('oos-loading');
    const errorEl   = document.getElementById('oos-error');
    const resultsEl = document.getElementById('oos-results');
    const countEl   = document.getElementById('oos-count');
    const rowsEl    = document.getElementById('oos-rows');

    const CAN_SET_STOCK = <?= json_encode($canSetStock) ?>;

    // The whole list is fetched once; the size and sold-out filters narrow it here.
    let products = null;

    function sizeKey(v) { return v.size === null ? Infinity : v.size; }

    function fmtInt(n) { return Number(n).toLocaleString(); }

    function load() {
        loadBtn.disabled = true;
        errorEl.classList.remove('visible');
        resultsEl.classList.remove('visible');
        loadingEl.classList.add('visible');

        fetch(apiUrl('out-of-stock.php'))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                products = data.products || [];
                products.forEach(function (p) {
                    // Sets made since this load, shown in the row until the next one.
                    p.set = [];
                    p.out.sort(function (a, b) { return (sizeKey(a) > sizeKey(b)) - (sizeKey(a) < sizeKey(b)); });
                });
                fillSizes();
                render();
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to load out-of-stock products.';
                errorEl.classList.add('visible');
            });
    }

    // Offer only the sizes that are actually out, keeping the choice across reloads.
    function fillSizes() {
        const seen = {};
        products.forEach(function (p) { p.sizes.forEach(function (s) { seen[s] = true; }); });
        const sizes = Object.keys(seen).map(Number).sort(function (a, b) { return a - b; });

        const chosen = sizeEl.value;
        let html = '<option value="">All sizes</option>';
        sizes.forEach(function (s) { html += '<option value="' + s + '">' + s + 'ml</option>'; });
        sizeEl.innerHTML = html;
        sizeEl.value = sizes.indexOf(Number(chosen)) === -1 ? '' : chosen;
    }

    function render() {
        const size = sizeEl.value === '' ? null : Number(sizeEl.value);
        const list = products.filter(function (p) {
            return (!soldOutEl.checked || p.sold_out) && (size === null || p.sizes.indexOf(size) !== -1);
        });
        const soldOut  = list.filter(function (p) { return p.sold_out; }).length;
        const stillOut = list.filter(function (p) { return p.out.length > 0; }).length;

        countEl.textContent = fmtInt(stillOut) + ' product' + (stillOut === 1 ? '' : 's') +
            ' · ' + fmtInt(soldOut) + ' sold out';

        if (list.length === 0) {
            rowsEl.innerHTML = '<tr><td colspan="3" style="text-align:center;color:#aaa;padding:1.5rem;">' +
                (products.length === 0 ? 'Every active product has stock in every size.' : 'Nothing matches these filters.') +
                '</td></tr>';
        } else {
            let html = '';
            list.forEach(function (p) {
                html += '<tr>' +
                    '<td>' + escHtml(p.title) + '</td>' +
                    '<td>' + escHtml(p.brand) + '</td>' +
                    '<td>' + (CAN_SET_STOCK ? outButtons(p) : outText(p)) + '</td>' +
                    '</tr>';
            });
            rowsEl.innerHTML = html;
        }
        resultsEl.classList.add('visible');
    }

    function outText(p) {
        const sizes = p.sizes.map(function (s) { return s + 'ml'; }).join(', ');
        return p.sold_out
            ? '<span class="oos-sold-out">Sold out</span>' + (sizes ? ' · ' + sizes : '')
            : sizes;
    }

    // Each variant at zero is its own button, so a set names exactly one.
    function outButtons(p) {
        const parts = [];
        if (p.sold_out) parts.push('<span class="oos-sold-out">Sold out</span>');
        p.out.forEach(function (v) {
            parts.push('<button type="button" class="oos-set-btn" data-product="' + p.id +
                '" data-variant="' + escHtml(v.variant_id) + '">' +
                (v.size !== null ? v.size + 'ml' : 'Set stock') + '</button>');
        });
        p.set.forEach(function (s) { parts.push('<span class="oos-set-done">' + escHtml(s) + '</span>'); });
        return parts.join(' ');
    }

    function refilter() {
        if (products === null) load(); else render();
    }

    sizeEl.addEventListener('change', refilter);
    soldOutEl.addEventListener('change', refilter);
    loadBtn.addEventListener('click', load);

    if (!CAN_SET_STOCK) return;

    // ── Set stock ───────────────────────────────────────────────────────────

    const setModal   = document.getElementById('oos-set-modal');
    const setForm    = document.getElementById('oos-set-form');
    const setProduct = document.getElementById('oos-set-product');
    const setHint    = document.getElementById('oos-set-hint');
    const setQty     = document.getElementById('oos-set-qty');
    const setError   = document.getElementById('oos-set-error');
    const setSubmit  = document.getElementById('oos-set-submit');

    let setting  = null;    // {product, variant} the modal is open for
    let inFlight = false;   // the modal stays open until Shopify has answered

    function openSet(p, v) {
        setting = { product: p, variant: v };
        setProduct.textContent = p.title + ' · ' + (v.size !== null ? v.size + 'ml' : 'no size');
        setHint.textContent = 'Shopify shows ' + v.quantity + '.  Enter how many you have now.  ' +
            'If Shopify\'s count has changed since this report loaded, it will refuse and nothing changes.';
        setQty.value = '';
        setError.textContent = '';
        setError.classList.remove('visible');
        setSubmit.disabled = false;
        setSubmit.textContent = 'Set in Shopify';
        setModal.hidden = false;
        setQty.focus();
    }

    function closeSet() {
        if (inFlight) return;
        setModal.hidden = true;
        setting = null;
    }

    function showSetError(msg) {
        setError.textContent = msg;
        setError.classList.add('visible');
        setSubmit.disabled = false;
        setSubmit.textContent = 'Set in Shopify';
    }

    rowsEl.addEventListener('click', function (e) {
        const btn = e.target.closest('.oos-set-btn');
        if (!btn) return;
        const p = products.find(function (x) { return String(x.id) === btn.dataset.product; });
        const v = p && p.out.find(function (x) { return x.variant_id === btn.dataset.variant; });
        if (v) openSet(p, v);
    });

    setForm.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!setting || inFlight) return;

        const n = Number(setQty.value);
        if (!Number.isInteger(n) || n < 1 || n > 999) {
            showSetError('Enter a whole number from 1 to 999.');
            return;
        }

        const p  = setting.product;
        const v  = setting.variant;
        const fd = new FormData();
        fd.append('product_id', p.id);
        fd.append('variant_id', v.variant_id);
        fd.append('expected', v.quantity);
        fd.append('quantity', n);

        inFlight = true;
        setSubmit.disabled = true;
        setSubmit.textContent = 'Setting…';
        setError.classList.remove('visible');

        fetch(apiUrl('inventory-set.php'), {
            method: 'POST',
            headers: { 'X-CSRF-Token': CSRF_TOKEN },
            body: fd,
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                inFlight = false;
                if (!d.ok) {
                    showSetError(d.error || 'Shopify did not set the stock.');
                    return;
                }
                p.out = p.out.filter(function (x) { return x !== v; });
                if (v.size !== null && !p.out.some(function (x) { return x.size === v.size; })) {
                    p.sizes = p.sizes.filter(function (s) { return s !== v.size; });
                }
                p.sold_out = false;
                p.set.push((v.size !== null ? v.size + 'ml' : 'Stock') + ' set to ' + d.quantity);
                closeSet();
                render();
            })
            .catch(function () {
                inFlight = false;
                showSetError('The request failed.  Try again — if the first try did land, Shopify will refuse the repeat.');
            });
    });

    document.getElementById('oos-set-close').addEventListener('click', closeSet);
    document.getElementById('oos-set-cancel').addEventListener('click', closeSet);
    setModal.addEventListener('click', function (e) { if (e.target === setModal) closeSet(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !setModal.hidden) closeSet();
    });
}());
</script>

<script>
(function () {
    'use strict';

    // escHtml and apiUrl are provided by app/partials/header.php.

    // ── Stalled Shipments ───────────────────────────────────────────────────────

    const daysEl    = document.getElementById('st-days');
    const loadBtn   = document.getElementById('st-load-btn');
    const loadingEl = document.getElementById('st-loading');
    const errorEl   = document.getElementById('st-error');
    const resultsEl = document.getElementById('st-results');
    const countEl   = document.getElementById('st-count');
    const rowsEl    = document.getElementById('st-rows');

    // A label made but never scanned by the carrier.  These are the packages
    // USPS cannot search for, so they are marked apart from the ones in transit.
    const UNSCANNED = [null, 'label_purchased', 'label_printed', 'confirmed'];

    // The order she works them in.  Nothing enforces it: any can be ticked.
    const STEPS = [
        ['service_request', 'Service request'],
        ['missing_mail',    'Missing mail'],
        ['claim_made',      'Claim made'],
    ];

    const NEW_WINDOW_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true">' +
        '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>' +
        '<polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';

    let lastData = null;

    // Steps being saved, keyed by stepKey(), holding the state asked for: their
    // boxes show it, disabled, until the server answers.
    const saving = {};

    function stepKey(number, step) { return number + '\n' + step; }

    function fmtInt(n) { return Number(n).toLocaleString(); }

    // new Date('2026-08-01') is midnight UTC, which is still 31 July anywhere
    // west of Greenwich, so the parts go in as local time instead.
    function fmtDate(iso, opts) {
        const p = iso.split('-').map(Number);
        return new Date(p[0], p[1] - 1, p[2])
            .toLocaleDateString(undefined, opts || { year: 'numeric', month: 'short', day: 'numeric' });
    }

    function statusHtml(status) {
        const label = status === null ? 'No status'
            : status.charAt(0).toUpperCase() + status.slice(1).replace(/_/g, ' ');
        return UNSCANNED.indexOf(status) === -1 ? escHtml(label)
            : '<span class="st-unscanned" title="No carrier scan yet">' + escHtml(label) + '</span>';
    }

    function sinceHtml(s) {
        const n = s.status_days;
        return '<span class="st-since">since ' + fmtDate(s.status_since) + ' · ' +
            (n === 0 ? 'under a day' : fmtInt(n) + (n === 1 ? ' day' : ' days')) + '</span>';
    }

    function trackingHtml(s) {
        let html = '<span class="st-number">' + escHtml(s.tracking_number) + '</span>';
        if (s.tracking_url) {
            html += '<a class="st-track" href="' + escHtml(s.tracking_url) + '" target="_blank" rel="noopener"' +
                ' title="Open tracking in a new window" aria-label="Open tracking in a new window">' +
                NEW_WINDOW_ICON + '</a>';
        }
        html += '<div class="st-steps">';
        STEPS.forEach(function (st) {
            const key     = stepKey(s.tracking_number, st[0]);
            const pending = Object.prototype.hasOwnProperty.call(saving, key);
            const done    = pending ? null : s.steps[st[0]];
            const checked = pending ? saving[key] : done !== null;
            html += '<label class="st-step"' +
                (done ? ' title="Ticked by ' + escHtml(done.by || 'a removed user') + ' on ' + fmtDate(done.date) + '"' : '') + '>' +
                '<input type="checkbox" class="st-step-box" data-number="' + escHtml(s.tracking_number) + '"' +
                ' data-step="' + st[0] + '" data-label="' + st[1] + '"' +
                (checked ? ' checked' : '') + (pending ? ' disabled' : '') + '>' + st[1] +
                (done ? '<span class="st-step-date"> · ' + fmtDate(done.date, { month: 'short', day: 'numeric' }) + '</span>' : '') +
                '</label>';
        });
        return html + '</div>';
    }

    function load() {
        loadBtn.disabled = true;
        errorEl.classList.remove('visible');
        resultsEl.classList.remove('visible');
        loadingEl.classList.add('visible');

        fetch(apiUrl('stalled-shipments.php?days=' + encodeURIComponent(daysEl.value)))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                lastData = data;
                render();
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                loadBtn.disabled = false;
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to load stalled shipments.';
                errorEl.classList.add('visible');
            });
    }

    function render() {
        const data      = lastData;
        const list      = data.shipments || [];
        // Orders shipped in one box are a row each under one number, so
        // packages are counted by number rather than by row.
        const packages  = new Set(list.map(function (s) { return s.tracking_number; })).size;
        const unscanned = new Set(list
            .filter(function (s) { return UNSCANNED.indexOf(s.status) !== -1; })
            .map(function (s) { return s.tracking_number; })).size;

        countEl.textContent = fmtInt(packages) + ' package' + (packages === 1 ? '' : 's') +
            ' · ' + fmtInt(unscanned) + ' never scanned';

        if (list.length === 0) {
            rowsEl.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#aaa;padding:1.5rem;">' +
                'No package shipped in the last ' + data.lookback_days + ' days has gone ' + data.days +
                ' days without being delivered.</td></tr>';
        } else {
            let html = '';
            list.forEach(function (s) {
                html += '<tr' + (s.steps.claim_made !== null ? ' class="st-claimed"' : '') + '>' +
                    '<td><a class="st-order" href="order.php?id=' + s.order_id + '">#' + escHtml(s.order_number) + '</a></td>' +
                    '<td>' + escHtml(s.customer_name) +
                        (s.customer_email ? '<a class="st-email" href="mailto:' + escHtml(s.customer_email) + '">' +
                            escHtml(s.customer_email) + '</a>' : '') + '</td>' +
                    '<td class="tc-col-num">' + fmtDate(s.shipped) + '</td>' +
                    '<td class="tc-col-num">' + fmtInt(s.days) + '</td>' +
                    '<td>' + statusHtml(s.status) + sinceHtml(s) + '</td>' +
                    '<td>' + trackingHtml(s) + '</td>' +
                    '</tr>';
            });
            rowsEl.innerHTML = html;
        }
        resultsEl.classList.add('visible');
    }

    // A tick saves at once; an untick asks first, since it deletes the date.
    // The answer is written to every row with the number, because two orders
    // shipped in one box are two rows for one package.
    rowsEl.addEventListener('change', function (e) {
        const box = e.target;
        if (!box.classList.contains('st-step-box')) return;

        const number = box.dataset.number;
        const step   = box.dataset.step;
        const label  = box.dataset.label;
        const done   = box.checked;
        if (!done && !window.confirm('Untick ' + label + ' for ' + number + '?  The date it was ticked will be lost.')) {
            box.checked = true;
            return;
        }

        const key = stepKey(number, step);
        saving[key] = done;
        render();

        const fd = new FormData();
        fd.append('tracking_number', number);
        fd.append('step', step);
        fd.append('done', done ? '1' : '0');

        fetch(apiUrl('shipment-step.php'), {
            method: 'POST',
            headers: { 'X-CSRF-Token': CSRF_TOKEN },
            body: fd,
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return Promise.reject(d.error || 'Unknown error');
                lastData.shipments.forEach(function (s) {
                    if (s.tracking_number === number) s.steps[step] = d.done;
                });
            })
            .catch(function (err) {
                alert('Could not save ' + label + ': ' + (typeof err === 'string' ? err : 'network error — please try again.'));
            })
            .then(function () {
                delete saving[key];
                // A Load started meanwhile hides the table, and draws it itself.
                if (!loadBtn.disabled) render();
            });
    });

    daysEl.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') load();
    });
    loadBtn.addEventListener('click', load);
}());
</script>

<?php if ($canSeePayroll): ?>
<script>
(function () {
    'use strict';

    // escHtml, apiUrl and toggleAccordion are provided by app/partials/header.php.

    // ── Payroll ─────────────────────────────────────────────────────────────────

    const yearEl    = document.getElementById('pr-year');
    const loadingEl = document.getElementById('pr-loading');
    const errorEl   = document.getElementById('pr-error');
    const resultsEl = document.getElementById('pr-results');
    const countEl   = document.getElementById('pr-count');
    const hiddenEl  = document.getElementById('pr-hidden');
    const warningEl = document.getElementById('pr-warning');
    const headEl    = document.getElementById('pr-head');
    const rowsEl    = document.getElementById('pr-rows');
    const footEl    = document.getElementById('pr-foot');

    function fmtMoney(n) {
        return '$' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Written as Time cards and the earnings statement write hours.
    function fmtHours(m) {
        return Math.floor(m / 60) + 'h ' + String(m % 60).padStart(2, '0') + 'm';
    }

    // The parts go in as local time: new Date('2026-08-01') is midnight UTC,
    // still 31 July anywhere west of Greenwich.
    function fmtWeek(iso) {
        const p     = iso.split('-').map(Number);
        const start = new Date(p[0], p[1] - 1, p[2]);
        const end   = new Date(p[0], p[1] - 1, p[2] + 6);
        const day   = { month: 'short', day: 'numeric' };
        return start.toLocaleDateString(undefined, day) + ' – ' + end.toLocaleDateString(undefined, day);
    }

    // shown is the figure in the cell, sent back so the server can refuse if it
    // has changed since: minutes to approve, the estimate to mark paid.
    function actionButton(action, label, shown, employee, week) {
        return '<button type="button" class="pr-action-btn" data-action="' + action + '" data-shown="' + shown +
            '" data-user="' + employee.id + '" data-week="' + escHtml(week) +
            '" data-name="' + escHtml(employee.name) + '">' + label + '</button>';
    }

    function cellHtml(c, employee, week) {
        if (!c) return '<td></td>';

        const hours = '<span class="pr-sub">' + fmtHours(c.minutes) + '</span>';
        const flag  = function (text) { return '<span class="pr-flag">' + text + '</span>'; };
        const bare  = '<span class="pr-main">' + fmtHours(c.minutes) + '</span>';
        let html;
        if (c.status === 'paid') {
            html = '<span class="pr-main">' + fmtMoney(c.amount) + '</span>' + hours;
        } else if (c.status === 'unpaid' && c.estimate !== null) {
            html = '<span class="pr-main">' + fmtMoney(c.estimate) + ' est.</span>' + hours + (c.approved ? flag('Not marked paid') : '');
        } else if (c.status === 'unpaid') {
            html = bare + flag(c.approved ? 'Not marked paid, no rate' : 'No rate');
        } else if (c.status === 'open_shift') {
            html = bare + flag('Open shift');
        } else if (c.status === 'not_hourly') {
            html = bare + '<span class="pr-sub">Not paid hourly</span>';
        } else {
            html = '<span class="pr-sub">No hours</span>';
        }

        if (!c.approved) html += flag('Not approved');

        // An open shift gets no button: it has to be closed on Time cards first.
        let button = '';
        if (!c.approved && c.status !== 'open_shift') {
            button = actionButton('approve', 'Approve', c.minutes, employee, week);
        } else if (c.approved && c.status === 'unpaid' && c.estimate !== null) {
            button = actionButton('mark_paid', 'Mark paid', c.estimate, employee, week);
        }

        const flagged = !c.approved || c.status === 'unpaid' || c.status === 'open_shift';
        return '<td class="tc-col-num' + (flagged ? ' pr-unpaid' : '') + '">' +
            '<a href="timecards.php?user_id=' + employee.id + '&amp;week=' + encodeURIComponent(week) + '">' + html + '</a>' +
            button + '</td>';
    }

    function totalHtml(t) {
        return '<td class="tc-col-num pr-total">' +
            '<span class="pr-main">' + fmtMoney(t.paid) + '</span>' +
            '<span class="pr-sub">' + fmtHours(t.paid_minutes) + '</span>' +
            (t.estimate_minutes
                ? '<span class="pr-main pr-est">+ ' + fmtMoney(t.estimate) + ' est.</span>' +
                  '<span class="pr-sub">' + fmtHours(t.estimate_minutes) + '</span>'
                : '') +
            (t.other_minutes ? '<span class="pr-sub">' + fmtHours(t.other_minutes) + ' with no amount</span>' : '') +
            (t.unapproved_minutes
                ? '<span class="pr-main pr-est">+ ' + fmtMoney(t.unapproved) + ' est. not approved</span>' +
                  '<span class="pr-sub">' + fmtHours(t.unapproved_minutes) + '</span>'
                : '') +
            (t.unapproved_other_minutes
                ? '<span class="pr-sub">' + fmtHours(t.unapproved_other_minutes) + ' not approved, with no amount</span>'
                : '') +
            '</td>';
    }

    function render(data) {
        yearEl.innerHTML = data.years.map(function (y) {
            return '<option value="' + escHtml(y) + '"' + (y === data.year ? ' selected' : '') + '>' + escHtml(y) + '</option>';
        }).join('');

        const g = data.grand_total;
        countEl.textContent = fmtMoney(g.paid) + ' paid' +
            (g.estimate_minutes ? ' · about ' + fmtMoney(g.estimate) + ' approved but not marked paid' : '') +
            (g.unapproved_minutes ? ' · about ' + fmtMoney(g.unapproved) + ' not approved' : '');
        hiddenEl.hidden = !data.hidden;

        // Counted per person, since each is approved separately.
        const waiting = data.unapproved.reduce(function (n, u) { return n + u.count; }, 0);
        warningEl.hidden = waiting === 0;
        warningEl.textContent = (waiting === 1
            ? '1 time card for a finished pay week has hours but was never approved: '
            : waiting + ' time cards for finished pay weeks have hours but were never approved: ') +
            data.unapproved.map(function (u) { return u.count + ' in ' + u.year; }).join(', ') + '.';

        if (data.weeks.length === 0) {
            headEl.innerHTML = footEl.innerHTML = '';
            rowsEl.innerHTML = '<tr><td style="text-align:center;color:#aaa;padding:1.5rem;">' +
                'No approved or finished pay weeks with hours start in ' + escHtml(data.year) + '.</td></tr>';
        } else {
            headEl.innerHTML = '<tr><th>Pay week</th>' + data.employees.map(function (e) {
                return '<th class="tc-col-num">' + escHtml(e.name) + '</th>';
            }).join('') + '<th class="tc-col-num">Total</th></tr>';

            rowsEl.innerHTML = data.weeks.map(function (w) {
                return '<tr><td class="pr-week">' + fmtWeek(w.start) + '</td>' +
                    w.cells.map(function (c, i) { return cellHtml(c, data.employees[i], w.start); }).join('') +
                    totalHtml(w.total) + '</tr>';
            }).join('');

            footEl.innerHTML = '<tr><td class="pr-week">Total</td>' +
                data.totals.map(totalHtml).join('') + totalHtml(g) + '</tr>';
        }
        resultsEl.classList.add('visible');
    }

    // keepTable leaves the figures up while they are fetched again, so approving
    // a week or marking it paid does not lose the reader's place.
    function load(keepTable) {
        yearEl.disabled = true;
        errorEl.classList.remove('visible');
        if (!keepTable) {
            resultsEl.classList.remove('visible');
            loadingEl.classList.add('visible');
        }

        fetch(apiUrl('payroll.php' + (yearEl.value ? '?year=' + encodeURIComponent(yearEl.value) : '')))
            .then(function (r) {
                if (!r.ok) return r.json().then(function (d) { return Promise.reject(d.error || 'Server error'); });
                return r.json();
            })
            .then(function (data) {
                loadingEl.classList.remove('visible');
                yearEl.disabled = false;
                render(data);
            })
            .catch(function (msg) {
                loadingEl.classList.remove('visible');
                yearEl.disabled = false;
                // Figures that may be out of date are worse than none.
                resultsEl.classList.remove('visible');
                errorEl.textContent = typeof msg === 'string' ? msg : 'Failed to load payroll.';
                errorEl.classList.add('visible');
            });
    }

    // Loads on opening rather than from a Load button, because the years to
    // choose from come back with the figures.
    document.getElementById('pr-header').addEventListener('click', function () {
        if (document.getElementById('card-payroll').classList.contains('open')) load(false);
    });

    yearEl.addEventListener('change', function () { load(false); });

    rowsEl.addEventListener('click', function (e) {
        const btn = e.target.closest('.pr-action-btn');
        if (!btn) return;
        const d       = btn.dataset;
        const approve = d.action === 'approve';
        if (!window.confirm(approve
            ? 'Approve ' + fmtHours(Number(d.shown)) + ' for ' + d.name + ', ' + fmtWeek(d.week) +
              ', and lock the week from further edits?'
            : 'Mark ' + d.name + ' paid ' + fmtMoney(d.shown) + ' for ' + fmtWeek(d.week) +
              '?  This cannot be undone.')) return;

        yearEl.disabled = true;
        rowsEl.querySelectorAll('.pr-action-btn').forEach(function (b) { b.disabled = true; });

        fetch(apiUrl('payroll.php'), {
            method: 'POST',
            headers: { 'X-CSRF-Token': CSRF_TOKEN },
            body: new URLSearchParams({
                action: d.action, user_id: d.user, week: d.week, [approve ? 'minutes' : 'amount']: d.shown,
            }),
        })
            .then(function (r) { return r.json(); })
            .then(function (res) { if (!res.ok) return Promise.reject(res.error || 'Unknown error'); })
            .catch(function (msg) {
                alert(typeof msg === 'string' ? msg
                    : 'Could not tell whether that week was ' + (approve ? 'approved' : 'marked paid') + '.  The table will reload; check it there.');
            })
            // After a failure too: the week may have changed, or been paid after all.
            .then(function () { load(true); });
    });

    document.getElementById('pr-csv-btn').addEventListener('click', function (e) {
        e.preventDefault();
        window.location.href = apiUrl('payroll.php?format=csv' + (yearEl.value ? '&year=' + encodeURIComponent(yearEl.value) : ''));
    });
}());
</script>
<?php endif; ?>

<?php require __DIR__ . '/../app/partials/footer.php'; ?>
