<?php
declare(strict_types=1);

/**
 * Tick or untick one step of chasing a stalled package, from a Stalled
 * Shipments row.
 *
 * POST /api/shipment-step.php
 * Body (form):
 *   tracking_number — the package's tracking number
 *   step            — 'service_request', 'missing_mail' or 'claim_made'
 *   done            — '1' to tick, '0' to untick
 * Header: X-CSRF-Token: <token>
 *
 * Ticking a step already ticked keeps who ticked it first, and when, so a
 * second tab cannot restamp it.  Unticking deletes the record.
 *
 * The number is not looked up among the orders: that costs a scan of every
 * order's raw_data on each click, and a row for a number no fulfillment
 * carries is never read.
 *
 * Returns {ok:true, done} — {date, by} for a ticked step, null for an
 * unticked one — or {ok:false, error}.
 *
 * Requires the 'reports' permission (admin+), as the report does.
 */

$config = require __DIR__ . '/../../app/config.php';
require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/permissions.php';

$user = requireApiPermission($config, 'reports');

header('Content-Type: application/json');

const SHIPMENT_STEPS = ['service_request', 'missing_mail', 'claim_made'];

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

$number = trim((string) ($_POST['tracking_number'] ?? ''));
$step   = (string) ($_POST['step'] ?? '');
$done   = (string) ($_POST['done'] ?? '');
if ($number === '' || strlen($number) > 64 || !in_array($step, SHIPMENT_STEPS, true) || !in_array($done, ['0', '1'], true)) {
    fail(400, 'Invalid request.');
}

$db = getDb($config);

if ($done === '0') {
    $db->prepare("DELETE FROM shipment_steps WHERE tracking_number = ? AND step = ?")->execute([$number, $step]);
    echo json_encode(['ok' => true, 'done' => null]);
    exit;
}

$db->prepare("
    INSERT INTO shipment_steps (tracking_number, step, done_by, done_at)
    VALUES (?, ?, ?, datetime('now'))
    ON CONFLICT(tracking_number, step) DO NOTHING
")->execute([$number, $step, $user['id']]);

$stmt = $db->prepare("
    SELECT s.done_at, u.name, u.username
    FROM   shipment_steps s
    LEFT   JOIN users u ON u.id = s.done_by
    WHERE  s.tracking_number = ? AND s.step = ?
");
$stmt->execute([$number, $step]);
$row = $stmt->fetch();

$at = new DateTimeImmutable($row['done_at'], new DateTimeZone('UTC'));
echo json_encode(['ok' => true, 'done' => [
    'date' => $at->setTimezone(new DateTimeZone($config['display_timezone']))->format('Y-m-d'),
    'by'   => ($row['name'] ?? '') !== '' ? $row['name'] : $row['username'],
]], JSON_UNESCAPED_UNICODE);
