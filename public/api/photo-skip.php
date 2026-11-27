<?php
declare(strict_types=1);

/**
 * Skip a product on /photos.php, with a reason, or unskip it.
 *
 * POST /api/photo-skip.php
 * Body (form):
 *   product_id — internal products.id
 *   skip       — '1' to skip, '0' to unskip
 *   reason     — why, when skipping; up to 200 characters
 * Header: X-CSRF-Token: <token>
 *
 * Nothing reaches Shopify.  Skipping replaces any record of the product being
 * standard; unskipping removes the row, so its photos decide its status again.
 *
 * Returns {ok:true, status} — the status the product now has — or
 * {ok:false, error}.
 *
 * Requires the 'product_photos' permission (admin+).
 */

$config = require __DIR__ . '/../../app/config.php';
require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/photo-standard.php';

$user = requireApiPermission($config, 'product_photos');

header('Content-Type: application/json');

function fail(int $status, string $error): never
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'Method not allowed.');
}

$providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$sessionToken  = $_SESSION['csrf_token']        ?? '';
if ($sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
    fail(403, 'Invalid or missing CSRF token.');
}

$productId = (int) ($_POST['product_id'] ?? 0);
$skip      = (string) ($_POST['skip'] ?? '');
$reason    = trim((string) ($_POST['reason'] ?? ''));
if ($productId <= 0 || !in_array($skip, ['0', '1'], true)) {
    fail(400, 'Invalid request.');
}
if ($skip === '1' && ($reason === '' || mb_strlen($reason) > 200)) {
    fail(400, 'Give a reason for skipping, up to 200 characters.');
}

$db = getDb($config);
if (photoProducts($db, $productId) === []) {
    fail(404, 'That product is not one the photo standard covers.');
}

if ($skip === '1') {
    $db->prepare("
        INSERT INTO product_photo_standards
            (product_id, state, photo1_media_id, photo3_media_id, made_composite, skip_reason, updated_by, updated_at)
        VALUES (?, 'skipped', NULL, NULL, 0, ?, ?, datetime('now'))
        ON CONFLICT(product_id) DO UPDATE SET
            state           = excluded.state,
            photo1_media_id = NULL,
            photo3_media_id = NULL,
            made_composite  = 0,
            skip_reason     = excluded.skip_reason,
            updated_by      = excluded.updated_by,
            updated_at      = excluded.updated_at
    ")->execute([$productId, $reason, $user['id']]);
} else {
    $db->prepare("DELETE FROM product_photo_standards WHERE product_id = ? AND state = 'skipped'")->execute([$productId]);
}

echo json_encode(['ok' => true, 'status' => photoProducts($db, $productId)[0]['photo_status']]);
