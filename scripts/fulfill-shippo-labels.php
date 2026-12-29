#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Fulfill Shopify orders from the labels bought for them in Shippo.
 *
 * Shippo's own Shopify sync does not.  This reads the last three days of labels
 * from Shippo, matches each to its order by the 'Order #10097' Shippo keeps on
 * it, and fulfills the order in Shopify with the tracking number.  Shopify then
 * emails the customer, and its orders/fulfilled webhook updates the order here.
 *
 * Without a SHIPPO_API_KEY the labels are the ones Shippo posted to
 * public/webhooks/shippo.php instead.  That is a stand-in until there is a key:
 * a delivery that never arrived is never seen, and nothing here can tell.
 *
 * A label it cannot act on is emailed about once, to every active admin with an
 * email on file, and looked at again on each run in case it clears up.
 *
 * Usage:
 *   php scripts/fulfill-shippo-labels.php [--dry-run]
 *
 * Options:
 *   --dry-run   Say what would be done with each label.  Shippo and Shopify are
 *               read; nothing is written to Shopify or the database, and no
 *               email is sent.
 *
 * Requirements:
 *   - env.ini with SHIPPO_API_KEY or SHIPPO_WEBHOOK_TOKEN, SHOPIFY_SHOP_DOMAIN
 *     and the SMTP_* values.  The key is used when both are set.  A test key
 *     sees only sample labels, and is refused in production.
 *   - shopify.ini written by install.php, holding a token Shopify granted
 *     read_ and write_merchant_managed_fulfillment_orders.  That is two steps:
 *     declare the scopes in the app's configuration in Shopify as a new version
 *     and install that version on the store, then visit /install.php as root.
 *
 * MAIL_BLACKHOLE does not cover the customer's email: Shopify sends that one.
 *
 * Exits 0 on success, 1 on configuration error, 2 when Shippo, Shopify or SMTP
 * refused something.  Every run prints a summary line, so a log that has stopped
 * growing means cron has stopped running this.
 */

// ── Bootstrap ─────────────────────────────────────────────────────────────────

$projectRoot = dirname(__DIR__);

$config = require $projectRoot . '/app/config.php';
require_once $projectRoot . '/app/shippo-fulfillment.php';

$say = static function (string $line): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n";
};

foreach (array_slice($argv, 1) as $arg) {
    if ($arg !== '--dry-run') {
        // Ignoring a mistyped --dry-run would email real customers.
        fwrite(STDERR, "Error: unknown option {$arg}.  The only one is --dry-run.\n");
        exit(1);
    }
}
$dryRun = count($argv) > 1;

// ── Validate configuration ────────────────────────────────────────────────────

$polling = $config['shippo_api_key'] !== '';
if (!$polling && $config['shippo_webhook_token'] === '') {
    fwrite(STDERR, "Error: SHIPPO_API_KEY and SHIPPO_WEBHOOK_TOKEN are both empty, so there is nowhere to get labels from.  Set one in env.ini.\n");
    exit(1);
}
if (isShippoTestKey($config['shippo_api_key']) && !shippoWantsTestLabels($config)) {
    fwrite(STDERR, "Error: SHIPPO_API_KEY is a test key and APP_ENV is production or not set.  A sample label must never fulfill a real order.\n");
    exit(1);
}
if ($config['shopify_shop_domain'] === '' || $config['shopify_access_token'] === '') {
    fwrite(STDERR, "Error: SHOPIFY_SHOP_DOMAIN and SHOPIFY_ACCESS_TOKEN must both be set.\n");
    fwrite(STDERR, "  - Set SHOPIFY_SHOP_DOMAIN in env.ini.\n");
    fwrite(STDERR, "  - Run public/install.php once via a browser to obtain SHOPIFY_ACCESS_TOKEN.\n");
    exit(1);
}

// Two runs at once could each find an order unfulfilled and each fulfill it.
$lock = fopen(__FILE__, 'r');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    $say('Another run is still going, so this one did nothing.');
    exit(0);
}

$db         = getDb($config);
$recipients = scheduleAdminRecipients($db);
$failures   = [];
$labels     = [];

// ── Labels ────────────────────────────────────────────────────────────────────

try {
    requireFulfillmentScope($config);
    $since  = new DateTimeImmutable('-3 days');
    $labels = $polling
        ? shippoRecentLabels($config['shippo_api_key'], $since)
        : shippoStoredLabels($db, $since, shippoWantsTestLabels($config));
} catch (UpstreamFailure $e) {
    $failures[] = $e->getMessage();
    $say($e->getMessage());
}

// ── Fulfill ───────────────────────────────────────────────────────────────────

$outcomes = [];
foreach ($db->query('SELECT transaction_id, outcome FROM shippo_labels')->fetchAll() as $row) {
    $outcomes[$row['transaction_id']] = $row['outcome'];
}
$record = $db->prepare(<<<'SQL'
    INSERT INTO shippo_labels (transaction_id, order_name, tracking_number, outcome)
    VALUES (:id, :order_name, :tracking, :outcome)
    ON CONFLICT(transaction_id) DO UPDATE SET
        outcome    = excluded.outcome,
        outcome_at = datetime('now')
SQL);

$fulfilled   = 0;
$needPerson  = 0;
$emailed     = 0;
$emailFailed = 0;
$countEmail  = static function (?bool $sent) use (&$emailed, &$emailFailed): void {
    $emailed     += (int) ($sent === true);
    $emailFailed += (int) ($sent === false);
};
$dryRunDone = $dryRun ? [] : null;

foreach ($labels as $label) {
    $id = $label['object_id'];
    if (in_array($outcomes[$id] ?? '', SHIPPO_LABEL_DONE, true)) {
        continue;
    }

    try {
        $result = processShippoLabel($config, $db, $label, $dryRunDone);
    } catch (UpstreamFailure $e) {
        $failures[] = $e->getMessage();
        $say(sprintf('%s, tracking %s: left for the next run.  %s', $label['metadata'] ?? '', $label['tracking_number'], $e->getMessage()));
        continue;
    }

    $done        = in_array($result['outcome'], SHIPPO_LABEL_DONE, true);
    $fulfilled  += (int) ($result['outcome'] === 'fulfilled');
    $needPerson += (int) !$done;

    $changed = ($outcomes[$id] ?? null) !== $result['outcome'];
    if ($changed || $dryRun) {
        $say(sprintf('%s: %s  Tracking %s.', $result['outcome'], $result['detail'], $label['tracking_number']));
    }
    if ($dryRun) {
        continue;
    }
    if ($changed) {
        $record->execute([
            ':id'         => $id,
            ':order_name' => shippoLabelOrderName($label),
            ':tracking'   => $label['tracking_number'],
            ':outcome'    => $result['outcome'],
        ]);
    }
    if (!$done) {
        $countEmail(reportShippoLabel($config, $db, $recipients, $label, $result));
    }
}

// ── Health and summary ────────────────────────────────────────────────────────

if (!$dryRun) {
    $countEmail(recordShippoRun($config, $db, $recipients, $failures));
}
if ($recipients === []) {
    $say('No active admin has an email on file, so nobody can be told about a label that needs a person.');
}

$say(sprintf(
    '%s%d labels checked, from %s; orders %s: %d, labels needing a person: %d, emails sent: %d, not sent: %d, failures: %d.',
    $dryRun ? 'Dry run, nothing written.  ' : '',
    count($labels),
    $polling ? 'the Shippo API' : 'the Shippo webhook',
    $dryRun ? 'that would be fulfilled' : 'fulfilled',
    $fulfilled,
    $needPerson,
    $emailed,
    $emailFailed,
    count($failures)
));

exit($failures !== [] || $emailFailed > 0 ? 2 : 0);
