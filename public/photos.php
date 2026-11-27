<?php
declare(strict_types=1);

$config = require __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/permissions.php';
require_once __DIR__ . '/../app/photo-standard.php';

requirePermission($config, 'product_photos');

$db       = getDb($config);
$products = photoProducts($db);

$statusLabels = [
    'to_do'      => 'To do',
    'needs_look' => 'Needs a look',
    'standard'   => 'Standard',
    'skipped'    => 'Skipped',
];
$filter = in_array($_GET['status'] ?? '', PHOTO_STATUSES, true) ? (string) $_GET['status'] : 'to_do';

$counts = array_fill_keys(PHOTO_STATUSES, 0);
foreach ($products as $p) {
    $counts[$p['photo_status']]++;
}

// Live products first, then unlisted ones, then drafts, each by title.
$listed     = array_values(array_filter($products, fn ($p) => $p['photo_status'] === $filter));
$statusRank = ['active' => 0, 'unlisted' => 1, 'draft' => 2];
usort($listed, fn ($a, $b) => [$statusRank[$a['status']], mb_strtolower($a['title'])]
                          <=> [$statusRank[$b['status']], mb_strtolower($b['title'])]);

$perPage     = 48;
$totalCount  = count($listed);
$totalPages  = max(1, (int) ceil($totalCount / $perPage));
$currentPage = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);
$offset      = ($currentPage - 1) * $perPage;
$pageItems   = array_slice($listed, $offset, $perPage);

function pageUrl(int $page, string $status): string
{
    return '?status=' . urlencode($status) . '&page=' . $page;
}

// Shopify's CDN scales an image to the width asked for.
function sizedSrc(string $src, int $width): string
{
    return $src . (str_contains($src, '?') ? '&' : '?') . 'width=' . $width;
}

$adminBase = 'https://' . $config['shopify_shop_domain'] . '/admin/products/';

$pageTitle  = 'Product photos - Cent Notes';
$activePage = 'photos';
require __DIR__ . '/../app/partials/header.php';
?>
<style>
    .intro { font-size: .85rem; color: #555; line-height: 1.5; max-width: 52rem; margin-bottom: 1.25rem; }

    .ph-toolbar {
        position: sticky;
        top: 0;
        z-index: 10;
        display: flex;
        align-items: center;
        gap: .6rem;
        flex-wrap: wrap;
        padding: .75rem 0;
        margin-bottom: .75rem;
        background: #f0f2f5;
    }

    .ph-btn {
        padding: .5rem 1.1rem;
        background: #1a1a2e;
        color: #fff;
        border: none;
        border-radius: 7px;
        font-size: .82rem;
        font-weight: 600;
        font-family: inherit;
        cursor: pointer;
    }

    .ph-btn:hover { background: #2d2d5e; }
    .ph-btn:disabled { opacity: .45; cursor: default; }
    .ph-btn.secondary { background: #fff; color: #1a1a2e; border: 1px solid #d1d5db; }
    .ph-btn.secondary:hover { background: #f5f5f5; }
    .ph-btn.small { padding: .3rem .7rem; font-size: .75rem; }

    .ph-progress { font-size: .82rem; color: #444; }

    .ph-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr));
        gap: 1rem;
    }

    .ph-tile {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: .6rem;
        padding: .8rem;
        background: #fff;
        border: 2px solid transparent;
        border-radius: 10px;
        box-shadow: 0 1px 4px rgba(0,0,0,.08);
    }

    .ph-tile.is-selected { border-color: #1a1a2e; }
    .ph-tile.is-done     { border-color: #86efac; }
    .ph-tile.is-failed   { border-color: #fca5a5; }

    .ph-head { display: flex; align-items: flex-start; gap: .5rem; font-size: .85rem; font-weight: 600; line-height: 1.3; }
    .ph-head input { margin-top: .15rem; flex-shrink: 0; }
    .ph-head label { flex: 1; cursor: pointer; }
    .ph-head .ph-name { flex: 1; }

    .ph-state {
        flex-shrink: 0;
        padding: .1rem .45rem;
        border-radius: 999px;
        font-size: .68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        background: #f1f5f9;
        color: #64748b;
    }

    .ph-state.active { background: #dcfce7; color: #166534; }

    .ph-pair { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
    .ph-pair.single { grid-template-columns: 1fr; max-width: 60%; }

    .ph-figure { display: flex; flex-direction: column; gap: .25rem; }

    .ph-figure img {
        width: 100%;
        aspect-ratio: 1;
        object-fit: contain;
        border-radius: 6px;
        border: 1px solid #e5e7eb;
        /* A checkerboard, so a transparent photo reads as one. */
        background: #fff linear-gradient(45deg, #f1f1f1 25%, transparent 25%, transparent 75%, #f1f1f1 75%) 0 0 / 16px 16px,
                    linear-gradient(45deg, #f1f1f1 25%, #fff 25%, #fff 75%, #f1f1f1 75%) 8px 8px / 16px 16px;
    }

    .ph-figure figcaption { font-size: .7rem; color: #888; text-align: center; }

    .ph-strip { display: flex; gap: .3rem; flex-wrap: wrap; }

    .ph-thumb { position: relative; width: 3.4rem; }

    .ph-thumb img {
        width: 100%;
        aspect-ratio: 1;
        object-fit: contain;
        border: 1px solid #e5e7eb;
        border-radius: 4px;
        background: #fff;
    }

    .ph-thumb span {
        position: absolute;
        top: 2px;
        left: 2px;
        padding: 0 .25rem;
        border-radius: 3px;
        font-size: .62rem;
        font-weight: 700;
        background: rgba(26,26,46,.75);
        color: #fff;
    }

    .ph-thumb.samples img { border-color: #93c5fd; }

    .ph-copy { display: flex; gap: .4rem; align-items: flex-start; font-size: .78rem; color: #444; line-height: 1.35; cursor: pointer; }
    .ph-copy input { margin-top: .12rem; flex-shrink: 0; }
    .ph-copy em { color: #166534; font-style: normal; }

    .ph-foot { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .78rem; }
    .ph-foot a { color: #3730a3; }

    .ph-msg { font-size: .78rem; line-height: 1.4; color: #555; }
    .ph-msg:empty { display: none; }
    .ph-tile.is-done .ph-msg   { color: #166534; font-weight: 600; }
    .ph-tile.is-failed .ph-msg { color: #b91c1c; }

    .ph-working {
        position: absolute;
        inset: 0;
        display: none;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        border-radius: 10px;
        background: rgba(255,255,255,.75);
        font-size: .82rem;
        color: #444;
    }

    .ph-tile.is-working .ph-working { display: flex; }

    .ph-empty { padding: 3rem 1rem; text-align: center; color: #888; }

    .ph-pages { margin-top: 1.25rem; }
    .ph-pages > .pagination { border-top: none; }

    /* ── Skip modal ── */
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
        width: min(460px, 100%);
        overflow: hidden;
    }

    .modal-header { padding: 1rem 1.25rem; border-bottom: 1px solid #e5e7eb; }
    .modal-header h2 { font-size: 1rem; font-weight: 700; }
    .modal-body { padding: 1.1rem 1.25rem; display: flex; flex-direction: column; gap: .4rem; }
    .modal-body label { font-size: .78rem; font-weight: 600; color: #555; }

    .modal-body input {
        padding: .55rem .7rem;
        border: 1px solid #d1d5db;
        border-radius: 7px;
        font-size: .88rem;
        font-family: inherit;
    }

    .modal-error { font-size: .8rem; color: #b91c1c; }
    .modal-error:empty { display: none; }

    .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: .5rem;
        padding: 1rem 1.25rem;
        border-top: 1px solid #f0f0f0;
        background: #fafbfc;
    }

    @media (max-width: 700px) {
        .main { padding: 1rem; max-width: 100%; }
    }
</style>

<div class="main">
    <div class="page-header">
        <h1>Product photos</h1>
        <span class="subtitle">Bottle with samples inset, then the samples picture, then the bottle</span>
    </div>

    <div class="filter-bar">
        <?php foreach ($statusLabels as $s => $label): ?>
            <a href="<?= h(pageUrl(1, $s)) ?>" data-status="<?= h($s) ?>"
               class="filter-link<?= $filter === $s ? ' active' : '' ?>">
                <?= h($label) ?>
                <span class="filter-count"><?= $counts[$s] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <p class="intro">
        <?php if ($filter === 'to_do'): ?>
            Each product shows its photo now and the composite this page would make from it.  Select the ones that
            look right and press <strong>Standardize selected</strong>: in Shopify the composite becomes photo 1, the
            samples picture photo 2, and the photo it was made from photo 3.  Skip any that look wrong.
        <?php elseif ($filter === 'needs_look'): ?>
            These do not have the usual two photos: the bottle, then the samples picture.
            <strong>Standardize</strong> makes a composite from photo 1, as on To do, and keeps every photo after it.
            <strong>Accept as is</strong> keeps photo 1, for a composite made by hand, and puts the samples picture
            second.  Tick the box under one whose photo 2 is its own copy of the samples picture, and accepting takes
            that copy off the product.
        <?php elseif ($filter === 'standard'): ?>
            Products whose first three photos are the standard.  One changed in Shopify since moves to Needs a look
            once Cent Notes next hears about it.
        <?php else: ?>
            Skipped products stay here, with the reason given, until they are unskipped.
        <?php endif; ?>
    </p>

    <?php if (in_array($filter, ['to_do', 'needs_look'], true) && $pageItems !== []): ?>
    <div class="ph-toolbar">
        <button type="button" class="ph-btn secondary" id="select-all">Select all on this page</button>
        <button type="button" class="ph-btn" id="run-standardize" disabled>Standardize selected</button>
        <?php if ($filter === 'needs_look'): ?>
            <button type="button" class="ph-btn" id="run-accept" disabled>Accept selected as is</button>
        <?php endif; ?>
        <span class="ph-progress" id="progress"></span>
    </div>
    <?php endif; ?>

    <?php if ($pageItems === []): ?>
        <div class="card"><div class="ph-empty">Nothing here.</div></div>
    <?php else: ?>
    <div class="ph-grid">
        <?php foreach ($pageItems as $p):
            $photos   = $p['photos'];
            $ids      = array_column($photos, 'media_id');
            $first    = $photos[0] ?? null;
            $second   = $photos[1] ?? null;
            $actionable  = in_array($filter, ['to_do', 'needs_look'], true);
            // Photo 1 is what a composite is made from, so the samples picture
            // there, or no photo at all, leaves nothing to standardize.
            $canComposite = $first !== null && $first['media_id'] > 0 && $first['media_id'] !== PHOTO_SAMPLES_MEDIA_ID;
            $askCopy      = $filter === 'needs_look' && $canComposite && $second !== null && $second['media_id'] !== PHOTO_SAMPLES_MEDIA_ID;
            $pending      = $filter === 'standard' && !photosMeetRecord($ids, $p);
        ?>
        <div class="ph-tile" data-id="<?= (int) $p['id'] ?>"
             data-photos="<?= h(implode(',', $ids)) ?>"
             data-title="<?= h($p['title']) ?>"
             <?php if ($canComposite): ?>data-src="<?= h($first['src']) ?>"<?php endif; ?>
             <?php if ($askCopy): ?>data-photo2="<?= h($second['src']) ?>"<?php endif; ?>>
            <div class="ph-head">
                <?php if ($actionable): ?>
                    <input type="checkbox" class="ph-select" id="sel-<?= (int) $p['id'] ?>" disabled>
                    <label for="sel-<?= (int) $p['id'] ?>"><?= h($p['title']) ?></label>
                <?php else: ?>
                    <span class="ph-name"><?= h($p['title']) ?></span>
                <?php endif; ?>
                <span class="ph-state <?= h($p['status']) ?>"><?= h($p['status']) ?></span>
            </div>

            <?php if ($filter === 'needs_look'): ?>
                <div class="ph-strip">
                    <?php foreach (array_slice($photos, 0, 6) as $i => $photo):
                        $isSamples = $photo['media_id'] === PHOTO_SAMPLES_MEDIA_ID; ?>
                        <div class="ph-thumb<?= $isSamples ? ' samples' : '' ?>"
                             title="<?= $isSamples ? 'The shared samples picture' : 'Photo ' . ($i + 1) ?>">
                            <img src="<?= h(sizedSrc($photo['src'], 120)) ?>" alt="" loading="lazy">
                            <span><?= $i + 1 ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (count($photos) > 6): ?><span class="ph-msg">+<?= count($photos) - 6 ?> more</span><?php endif; ?>
                    <?php if ($photos === []): ?><span class="ph-msg">No photos.</span><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($actionable && $canComposite): ?>
                <div class="ph-pair">
                    <figure class="ph-figure">
                        <img class="ph-now" src="<?= h(sizedSrc($first['src'], 480)) ?>" alt="">
                        <figcaption>Photo 1 now</figcaption>
                    </figure>
                    <figure class="ph-figure">
                        <img class="ph-proposed" alt="">
                        <figcaption>Composite</figcaption>
                    </figure>
                </div>
            <?php elseif ($first !== null && !$actionable): ?>
                <div class="ph-pair single">
                    <figure class="ph-figure">
                        <img src="<?= h(sizedSrc($first['src'], 480)) ?>" alt="" loading="lazy">
                        <figcaption>Photo 1</figcaption>
                    </figure>
                </div>
            <?php endif; ?>

            <?php if ($askCopy): ?>
                <label class="ph-copy">
                    <input type="checkbox" class="ph-copy-box">
                    <span>Photo 2 is a copy of the samples picture: take it off this product when accepting.
                        <em class="ph-copy-match" hidden>It matches the samples picture.</em></span>
                </label>
            <?php endif; ?>

            <div class="ph-msg"><?php
                if ($filter === 'needs_look' && !$canComposite) {
                    echo $first === null ? 'Nothing to standardize: it has no photos.' : 'Photo 1 is the samples picture, so there is nothing to make a composite from.';
                } elseif ($filter === 'skipped') {
                    echo 'Skipped: ' . h($p['skip_reason']);
                } elseif ($filter === 'standard') {
                    echo $p['made_composite'] ? 'Composite made by this page.' : 'Accepted as it was.';
                    if ($pending) {
                        echo '  Shopify has the new photos; this one shows them after Cent Notes next hears from Shopify.';
                    }
                }
            ?></div>

            <div class="ph-foot">
                <a href="<?= h($adminBase . $p['shopify_product_id']) ?>" target="_blank" rel="noopener">Open in Shopify</a>
                <?php if ($actionable): ?>
                    <button type="button" class="ph-btn secondary small ph-skip">Skip</button>
                <?php elseif ($filter === 'skipped'): ?>
                    <button type="button" class="ph-btn secondary small ph-unskip">Unskip</button>
                <?php endif; ?>
            </div>

            <div class="ph-working"><div class="spinner"></div><span>Working…</span></div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="card ph-pages">
        <div class="pagination">
            <div class="pagination-info">
                Showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalCount) ?> of <?= $totalCount ?>
            </div>
            <div class="pagination-controls">
                <a class="page-link<?= $currentPage <= 1 ? ' disabled' : '' ?>"
                   href="<?= h(pageUrl($currentPage - 1, $filter)) ?>">&#8592; Prev</a>
                <?php
                $window = range(max(1, $currentPage - 2), min($totalPages, $currentPage + 2));
                if (!in_array(1, $window, true)) {
                    echo '<a class="page-link" href="' . h(pageUrl(1, $filter)) . '">1</a>';
                    if (!in_array(2, $window, true)) {
                        echo '<span class="page-ellipsis">&hellip;</span>';
                    }
                }
                foreach ($window as $pg) {
                    echo '<a class="page-link' . ($pg === $currentPage ? ' active' : '') . '" href="' . h(pageUrl($pg, $filter)) . '">' . $pg . '</a>';
                }
                if (!in_array($totalPages, $window, true)) {
                    if (!in_array($totalPages - 1, $window, true)) {
                        echo '<span class="page-ellipsis">&hellip;</span>';
                    }
                    echo '<a class="page-link" href="' . h(pageUrl($totalPages, $filter)) . '">' . $totalPages . '</a>';
                }
                ?>
                <a class="page-link<?= $currentPage >= $totalPages ? ' disabled' : '' ?>"
                   href="<?= h(pageUrl($currentPage + 1, $filter)) ?>">Next &#8594;</a>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<div class="modal-overlay" id="skip-modal" hidden>
    <div class="modal-box" role="dialog" aria-labelledby="skip-heading">
        <div class="modal-header"><h2 id="skip-heading">Skip</h2></div>
        <div class="modal-body">
            <label for="skip-reason">Why?</label>
            <input type="text" id="skip-reason" list="skip-reasons" maxlength="200" autocomplete="off">
            <datalist id="skip-reasons">
                <option value="The background looks wrong with the inset">
                <option value="Photo 1 needs replacing first">
                <option value="Not a decant">
            </datalist>
            <div class="modal-error" id="skip-error"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="ph-btn secondary" id="skip-cancel">Cancel</button>
            <button type="button" class="ph-btn" id="skip-save">Skip</button>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // escHtml, apiUrl and CSRF_TOKEN are provided by app/partials/header.php.

    const STATUS   = <?= json_encode($filter) ?>;
    const INSET    = '/img/three-bottle-sizes-transparent.png';
    // Two at a time: production's php-fpm runs five workers, and the products
    // webhooks each change sets off need some of them too.
    const PARALLEL = 2;

    // Measured from the operator's own Rafeef edit, as fractions of the side
    // of a square canvas: where the inset sits, top right, and the column the
    // bottle is fitted into on the left.
    const INSET_BOX     = { x0: .623, x1: .948, y0: .049, y1: .443 };
    const BOTTLE_COLUMN = { x0: .04, x1: .57, maxHeight: .90 };

    const tiles = Array.from(document.querySelectorAll('.ph-tile'));
    const selectAllBtn   = document.getElementById('select-all');
    const standardizeBtn = document.getElementById('run-standardize');
    const acceptBtn      = document.getElementById('run-accept');
    const progressEl     = document.getElementById('progress');
    let running = false;

    function withWidth(src, width) {
        const url = new URL(src);
        url.searchParams.set('width', String(width));
        return url.toString();
    }

    // Fetched, not loaded straight into an <img>: Shopify's CDN answers a
    // browser's image request with a lossy WebP of the photo, and fetch()'s
    // Accept of */* gets the file itself.  The CDN allows any origin, and a
    // blob URL keeps the canvas readable.
    function loadImage(url) {
        const failed = new Error('Photo 1 did not load.');
        return fetch(url)
            .then(function (r) {
                if (!r.ok) throw failed;
                return r.blob();
            }, function () { throw failed; })
            .then(function (blob) {
                return new Promise(function (resolve, reject) {
                    const img = new Image();
                    img.onload  = function () { URL.revokeObjectURL(img.src); resolve(img); };
                    img.onerror = function () { URL.revokeObjectURL(img.src); reject(failed); };
                    img.src = URL.createObjectURL(blob);
                });
            });
    }

    function imageData(img, width, height) {
        const canvas = document.createElement('canvas');
        canvas.width  = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(img, 0, 0, width, height);
        return ctx.getImageData(0, 0, width, height).data;
    }

    // The box around what is not background: the opaque pixels of a
    // transparent photo, or, where the corner is opaque, the pixels unlike the
    // corner, whose colour then fills the composite.  Without the second rule a
    // solid photo's bottle is the whole canvas, and shrinks to a stamp.
    function findSubject(img) {
        const w = img.naturalWidth, h = img.naturalHeight;
        const d = imageData(img, w, h);
        const solid = d[3] > 250;
        const r0 = d[0], g0 = d[1], b0 = d[2];
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
                const i = (y * w + x) * 4;
                if (d[i + 3] <= 16) continue;
                if (solid && Math.max(Math.abs(d[i] - r0), Math.abs(d[i + 1] - g0), Math.abs(d[i + 2] - b0)) <= 32) continue;
                if (x < x0) x0 = x;
                if (x > x1) x1 = x;
                if (y < y0) y0 = y;
                if (y > y1) y1 = y;
            }
        }
        if (x1 < 0) return null;
        return { x: x0, y: y0, w: x1 - x0 + 1, h: y1 - y0 + 1, fill: solid ? 'rgb(' + r0 + ',' + g0 + ',' + b0 + ')' : null };
    }

    const insetReady = loadImage(INSET).then(function (img) {
        return { img: img, box: findSubject(img) };
    });

    // A square canvas the size of the photo's longer side.  The bottle is
    // fitted to the left column, never enlarged, and centred in it; the inset
    // is fitted to its box and centred in that.
    function composite(img, bottle, inset) {
        const side   = Math.max(img.naturalWidth, img.naturalHeight);
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = side;
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        if (bottle.fill) {
            ctx.fillStyle = bottle.fill;
            ctx.fillRect(0, 0, side, side);
        }

        const colW  = (BOTTLE_COLUMN.x1 - BOTTLE_COLUMN.x0) * side;
        const scale = Math.min(1, colW / bottle.w, BOTTLE_COLUMN.maxHeight * side / bottle.h);
        const bw = bottle.w * scale, bh = bottle.h * scale;
        // On whole pixels, and unsmoothed at its own size, so a bottle that is
        // not shrunk is copied exactly rather than resampled half a pixel over.
        ctx.imageSmoothingEnabled = scale < 1;
        ctx.drawImage(img, bottle.x, bottle.y, bottle.w, bottle.h,
            Math.round(BOTTLE_COLUMN.x0 * side + (colW - bw) / 2), Math.round((side - bh) / 2), bw, bh);
        ctx.imageSmoothingEnabled = true;

        const boxW = (INSET_BOX.x1 - INSET_BOX.x0) * side;
        const boxH = (INSET_BOX.y1 - INSET_BOX.y0) * side;
        const s  = Math.min(boxW / inset.box.w, boxH / inset.box.h);
        const iw = inset.box.w * s, ih = inset.box.h * s;
        ctx.drawImage(inset.img, inset.box.x, inset.box.y, inset.box.w, inset.box.h,
            INSET_BOX.x0 * side + (boxW - iw) / 2, INSET_BOX.y0 * side + (boxH - ih) / 2, iw, ih);
        return canvas;
    }

    function makeComposite(src) {
        return Promise.all([loadImage(src), insetReady]).then(function (loaded) {
            const bottle = findSubject(loaded[0]);
            if (!bottle) throw new Error('No bottle found in photo 1.');
            return composite(loaded[0], bottle, loaded[1]);
        });
    }

    function toPng(canvas) {
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) { blob ? resolve(blob) : reject(new Error('The composite could not be made.')); }, 'image/png');
        });
    }

    // Mean difference per colour channel, out of 255, with both pictures
    // flattened onto white at 16 pixels square.
    function difference(a, b) {
        function flat(img) {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 16;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, 16, 16);
            ctx.drawImage(img, 0, 0, 16, 16);
            return ctx.getImageData(0, 0, 16, 16).data;
        }
        const da = flat(a), db = flat(b);
        let sum = 0;
        for (let i = 0; i < da.length; i += 4) {
            sum += Math.abs(da[i] - db[i]) + Math.abs(da[i + 1] - db[i + 1]) + Math.abs(da[i + 2] - db[i + 2]);
        }
        return sum / (16 * 16 * 3);
    }

    // ── Each tile's preview ────────────────────────────────────────────────────

    tiles.forEach(function (tile) {
        const box = tile.querySelector('.ph-select');
        if (!box) return;

        // Shown as an image, not as the canvas itself: browsers shrink a canvas
        // to fit with a cheaper filter than an image, which left the composite's
        // edges jagged beside photo 1.
        const proposed = tile.querySelector('.ph-proposed');
        if (proposed) {
            makeComposite(withWidth(tile.dataset.src, 480))
                .then(toPng)
                .then(function (blob) {
                    proposed.src = URL.createObjectURL(blob);
                    tile.dataset.canStandardize = '1';
                })
                .catch(function (err) { setMessage(tile, err.message); })
                .then(refreshSelectable);
        }

        if (tile.dataset.photo2) {
            Promise.all([loadImage(withWidth(tile.dataset.photo2, 64)), insetReady]).then(function (loaded) {
                if (difference(loaded[0], loaded[1].img) < 12) {
                    tile.querySelector('.ph-copy-box').checked = true;
                    tile.querySelector('.ph-copy-match').hidden = false;
                }
            }).catch(function () {});
        }

        // Accepting keeps photo 1, so it needs one that is not the samples
        // picture, and a composite made from it does not have to have worked.
        if (STATUS === 'needs_look' && tile.dataset.src) tile.dataset.canAccept = '1';
    });

    function setMessage(tile, text) {
        tile.querySelector('.ph-msg').textContent = text;
    }

    function selectable(tile) {
        return !tile.classList.contains('is-done') && (tile.dataset.canStandardize === '1' || tile.dataset.canAccept === '1');
    }

    function refreshSelectable() {
        tiles.forEach(function (tile) {
            const box = tile.querySelector('.ph-select');
            if (!box) return;
            box.disabled = running || !selectable(tile);
            if (box.disabled && !running) box.checked = false;
            tile.classList.toggle('is-selected', box.checked);
        });
        updateButtons();
    }

    function selectedTiles() {
        return tiles.filter(function (tile) {
            const box = tile.querySelector('.ph-select');
            return box && box.checked;
        });
    }

    function updateButtons() {
        if (!standardizeBtn) return;
        const chosen = selectedTiles();
        const nStd = chosen.filter(function (t) { return t.dataset.canStandardize === '1'; }).length;
        const nAcc = chosen.filter(function (t) { return t.dataset.canAccept === '1'; }).length;
        standardizeBtn.textContent = 'Standardize selected' + (nStd ? ' (' + nStd + ')' : '');
        standardizeBtn.disabled = running || nStd === 0;
        if (acceptBtn) {
            acceptBtn.textContent = 'Accept selected as is' + (nAcc ? ' (' + nAcc + ')' : '');
            acceptBtn.disabled = running || nAcc === 0;
        }
        const open = tiles.filter(function (t) { return selectable(t); });
        selectAllBtn.disabled = running || open.length === 0;
        selectAllBtn.textContent = open.length && open.every(function (t) { return t.querySelector('.ph-select').checked; })
            ? 'Clear selection' : 'Select all on this page';
    }

    document.addEventListener('change', function (e) {
        if (e.target.classList.contains('ph-select')) refreshSelectable();
    });

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function () {
            const open  = tiles.filter(selectable);
            const check = !open.every(function (t) { return t.querySelector('.ph-select').checked; });
            open.forEach(function (t) { t.querySelector('.ph-select').checked = check; });
            refreshSelectable();
        });
    }

    function bumpCount(status, delta) {
        const el = document.querySelector('.filter-link[data-status="' + status + '"] .filter-count');
        if (el) el.textContent = String(Number(el.textContent) + delta);
    }

    // ── Sending ───────────────────────────────────────────────────────────────

    function post(endpoint, body) {
        return fetch(apiUrl(endpoint), { method: 'POST', headers: { 'X-CSRF-Token': CSRF_TOKEN }, body: body })
            .then(function (r) {
                return r.json().catch(function () {
                    return { ok: false, error: r.status === 413 ? 'The composite is larger than the server accepts.' : 'Server error ' + r.status + '.' };
                });
            })
            .then(function (data) {
                if (!data.ok) throw new Error(data.error || 'Server error.');
                return data;
            });
    }

    function send(tile, action) {
        const form = new FormData();
        form.append('product_id', tile.dataset.id);
        form.append('action', action);
        form.append('photos', tile.dataset.photos);
        if (action === 'accept') {
            const copy = tile.querySelector('.ph-copy-box');
            form.append('remove_photo2', copy && copy.checked ? '1' : '0');
            return post('photo-standardize.php', form);
        }
        // Made again at full size: the preview was made from a small copy.
        return makeComposite(tile.dataset.src)
            .then(toPng)
            .then(function (blob) {
                form.append('composite', blob, 'composite.png');
                return post('photo-standardize.php', form);
            });
    }

    function runBatch(action) {
        const key   = action === 'standardize' ? 'canStandardize' : 'canAccept';
        const queue = selectedTiles().filter(function (t) { return t.dataset[key] === '1'; });
        if (queue.length === 0) return;
        const total = queue.length;
        let done = 0, failed = 0;

        running = true;
        refreshSelectable();
        function progress() {
            progressEl.textContent = (running ? 'Working: ' : 'Finished: ') + done + ' of ' + total + ' done'
                + (failed ? ', ' + failed + ' failed' : '') + (running ? '.  Keep this page open.' : '.');
        }
        progress();

        function worker() {
            const tile = queue.shift();
            if (!tile) return Promise.resolve();
            tile.classList.remove('is-failed');
            tile.classList.add('is-working');
            setMessage(tile, '');
            return send(tile, action)
                .then(function () {
                    done++;
                    tile.classList.add('is-done');
                    tile.querySelector('.ph-select').checked = false;
                    setMessage(tile, action === 'standardize' ? 'Standardized.' : 'Accepted.');
                    bumpCount(STATUS, -1);
                    bumpCount('standard', 1);
                })
                .catch(function (err) {
                    failed++;
                    tile.classList.add('is-failed');
                    setMessage(tile, err.message);
                })
                .then(function () {
                    tile.classList.remove('is-working');
                    progress();
                    return worker();
                });
        }

        const workers = [];
        for (let i = 0; i < PARALLEL; i++) workers.push(worker());
        Promise.all(workers).then(function () {
            running = false;
            progress();
            refreshSelectable();
        });
    }

    if (standardizeBtn) standardizeBtn.addEventListener('click', function () { runBatch('standardize'); });
    if (acceptBtn) acceptBtn.addEventListener('click', function () { runBatch('accept'); });

    window.addEventListener('beforeunload', function (e) {
        if (running) e.preventDefault();
    });

    // ── Skip and unskip ───────────────────────────────────────────────────────

    const modal     = document.getElementById('skip-modal');
    const reasonEl  = document.getElementById('skip-reason');
    const skipError = document.getElementById('skip-error');
    let skipping = null;

    function closeModal() {
        modal.hidden = true;
        skipping = null;
    }

    function skipForm(tile, skip, reason) {
        const form = new FormData();
        form.append('product_id', tile.dataset.id);
        form.append('skip', skip);
        form.append('reason', reason);
        return post('photo-skip.php', form);
    }

    document.addEventListener('click', function (e) {
        const tile = e.target.closest('.ph-tile');
        if (!tile || running) return;

        if (e.target.classList.contains('ph-skip')) {
            skipping = tile;
            document.getElementById('skip-heading').textContent = 'Skip ' + tile.dataset.title;
            reasonEl.value = '';
            skipError.textContent = '';
            modal.hidden = false;
            reasonEl.focus();
        } else if (e.target.classList.contains('ph-unskip')) {
            e.target.disabled = true;
            skipForm(tile, '0', '')
                .then(function (data) {
                    tile.classList.add('is-done');
                    setMessage(tile, 'Unskipped.');
                    bumpCount('skipped', -1);
                    bumpCount(data.status, 1);
                })
                .catch(function (err) {
                    e.target.disabled = false;
                    setMessage(tile, err.message);
                });
        }
    });

    document.getElementById('skip-cancel').addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
    reasonEl.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') document.getElementById('skip-save').click();
        if (e.key === 'Escape') closeModal();
    });

    document.getElementById('skip-save').addEventListener('click', function () {
        const tile = skipping;
        if (!tile) return;
        const reason = reasonEl.value.trim();
        if (reason === '') {
            skipError.textContent = 'Give a reason.';
            return;
        }
        skipForm(tile, '1', reason)
            .then(function () {
                closeModal();
                const box = tile.querySelector('.ph-select');
                box.checked = false;
                tile.classList.add('is-done');
                tile.dataset.canStandardize = '';
                tile.dataset.canAccept = '';
                tile.querySelector('.ph-skip').disabled = true;
                setMessage(tile, 'Skipped: ' + reason);
                bumpCount(STATUS, -1);
                bumpCount('skipped', 1);
                refreshSelectable();
            })
            .catch(function (err) { skipError.textContent = err.message; });
    });

    refreshSelectable();
}());
</script>

<?php require __DIR__ . '/../app/partials/footer.php'; ?>
