<?php
declare(strict_types=1);

/**
 * Shippo webhook endpoint: keeps the labels Shippo reports, for
 * scripts/fulfill-shippo-labels.php to act on when there is no SHIPPO_API_KEY.
 *
 * Events: transaction_created and transaction_updated, handled alike.  A label
 * can be created before it is paid for, and voiding one is an update.  Both are
 * added by hand at https://portal.goshippo.com/api-config/webhooks with the URL
 *
 *   https://<this site>/webhooks/shippo.php?token=<SHIPPO_WEBHOOK_TOKEN>
 *
 * The token is a password: whoever holds it can post a label that fulfills a
 * real order.  Nothing here logs it.
 *
 * This stores and answers, and nothing more.  Only the script fulfills, so its
 * lock is all that is needed to keep one order from being fulfilled twice.
 *
 * Shippo retries twice on a 408, 429, 5xx or an answer slower than three
 * seconds, and never on another 4xx.  So a database error is a 500, and
 * anything that would be no better the second time is logged and answered 200.
 */

$config = require __DIR__ . '/../../app/config.php';
require_once __DIR__ . '/../../app/db.php';
require __DIR__ . '/../../app/webhook.php';
require __DIR__ . '/../../app/shippo.php';

// ── Validate HTTP method ──────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

// ── Authenticate via the token in the URL ─────────────────────────────────────

$token = $_GET['token'] ?? '';
if ($config['shippo_webhook_token'] === '' || !is_string($token) || !hash_equals($config['shippo_webhook_token'], $token)) {
    http_response_code(401);
    exit('Unauthorized');
}

// ── Parse payload ─────────────────────────────────────────────────────────────

$payload = json_decode((string) file_get_contents('php://input'), associative: true);
$event   = is_array($payload) ? $payload['event'] ?? null : null;
$label   = is_array($payload) && is_array($payload['data'] ?? null) ? $payload['data'] : [];

$log = static function (string $result) use ($event, $label): void {
    // Encoded, so that no line break in what was sent can fake a second line.
    $show = static fn (mixed $v): string => (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    webhookLog(
        dirname(__DIR__, 2) . '/logs/shippo-webhook.log',
        $show($label['object_id'] ?? null),
        sprintf('%s status=%s metadata=%s: %s', $show($event), $show($label['status'] ?? null), $show($label['metadata'] ?? null), $result)
    );
};

$dropped = match (true) {
    !in_array($event, ['transaction_created', 'transaction_updated'], true) => 'not an event this handles',
    !is_string($label['object_id'] ?? null) || $label['object_id'] === '',
    !is_string($label['status'] ?? null),
    shippoTime($label['object_created'] ?? null) === null,
    shippoTime($label['object_updated'] ?? null) === null                   => 'not a readable label',
    !is_bool($label['test'] ?? null) || ($payload['test'] ?? null) !== $label['test'] => 'does not say clearly whether it is a test',
    $label['test'] !== shippoWantsTestLabels($config)                       => $label['test'] ? 'a test label, and this is production' : 'a live label, and this is not production',
    default                                                                 => null,
};
if ($dropped !== null) {
    $log('dropped, ' . $dropped);
    http_response_code(200);
    exit('OK');
}

// ── Persist to SQLite ─────────────────────────────────────────────────────────

try {
    $stored = storeShippoLabel(getDb($config), $label);
} catch (Throwable $e) {
    error_log(sprintf('[shippo-webhook] %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    $log('not stored, database error');
    http_response_code(500);
    exit('Internal Server Error');
}

$log($stored ? 'stored' : 'dropped, older than what is stored');

http_response_code(200);
echo 'OK';
