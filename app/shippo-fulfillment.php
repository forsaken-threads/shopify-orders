<?php
declare(strict_types=1);

/**
 * Fulfilling Shopify orders from labels bought in Shippo, and emailing about
 * the labels that need a person.
 *
 * scripts/fulfill-shippo-labels.php is the only caller.  The two tables are
 * described in scripts/migrate.php.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/schedule.php';
require_once __DIR__ . '/shippo.php';
require_once __DIR__ . '/shopify.php';

// The version these documents were checked against.  SHOPIFY_API_VERSION is
// the sync scripts' pin, still 2025-01, and moving it is a change of its own.
const FULFILLMENT_API_VERSION = '2026-07';

// Outcomes a label is finished with.  Any other is looked at again next run.
const SHIPPO_LABEL_DONE = ['fulfilled', 'already_fulfilled'];

// Shippo's spellings that are also Shopify's.  Shopify builds the customer's
// tracking link only from a company name it knows, spelled exactly.
const SHIPPO_CARRIERS = ['UPS', 'USPS'];

// How long the job may go without a clean run before it emails about itself.
const SHIPPO_FAILURE_AFTER = '-1 hour';

/**
 * One Admin API call, returning `data`.
 *
 * @throws UpstreamFailure
 */
function fulfillmentGraphql(array $config, string $query, array $variables = []): array
{
    $result = shopifyGraphql(
        $config['shopify_shop_domain'],
        $config['shopify_access_token'],
        FULFILLMENT_API_VERSION,
        $query,
        $variables
    );
    if ($result['status'] === 0) {
        throw new UpstreamFailure('Shopify did not answer.');
    }
    // The status first, because a 401 carries `errors` as a string.
    if ($result['status'] !== 200 || $result['body'] === null) {
        throw new UpstreamFailure(sprintf('Shopify answered HTTP %d.', $result['status']));
    }
    if (!empty($result['body']['errors'])) {
        throw new UpstreamFailure('Shopify answered with an error: ' . implode('; ', array_column($result['body']['errors'], 'message')));
    }
    return $result['body']['data'] ?? [];
}

/**
 * Check that Shopify answers and that the token may fulfill.
 *
 * Without the scope Shopify does not refuse to list an order's fulfillment
 * orders, it leaves them out, and every order would read as having nothing
 * left to fulfill.
 *
 * @throws UpstreamFailure
 */
function requireFulfillmentScope(array $config): void
{
    $data    = fulfillmentGraphql($config, '{ currentAppInstallation { accessScopes { handle } } }');
    $granted = array_column($data['currentAppInstallation']['accessScopes'] ?? [], 'handle');
    if (!in_array('write_merchant_managed_fulfillment_orders', $granted, true)) {
        throw new UpstreamFailure(
            'The Shopify token lacks write_merchant_managed_fulfillment_orders: declare it in the app\'s configuration in Shopify as a new version, install that version, then visit /install.php as root.'
        );
    }
}

/**
 * Do whatever one label calls for, and say what came of it.
 *
 * $dryRunDone holds the orders a dry run has already said it would fulfill, so
 * that a second label for one reads as it would in a real run.  Null is a real
 * run.
 *
 * @return array{outcome: string, detail: string, order: ?array}  detail is a
 *         sentence for the log and the email; order is the orders row, if any
 * @throws UpstreamFailure when Shippo or Shopify did not answer, which leaves
 *         the label for the next run
 */
function processShippoLabel(array $config, PDO $db, array $label, ?array &$dryRunDone): array
{
    $tracking = (string) $label['tracking_number'];
    $name     = shippoLabelOrderName($label);
    if ($name === null) {
        return [
            'outcome' => 'no_order',
            'detail'  => 'The label does not say which order it is for.  Shippo has "' . (string) ($label['metadata'] ?? '') . '" where the order number should be.  Fulfill its order in Shopify by hand.',
            'order'   => null,
        ];
    }

    // order_number is only there for speed: it spares reading every order's
    // raw_data to find one name.
    $find = $db->prepare(
        "SELECT id, shopify_order_id, raw_data FROM orders
          WHERE order_number = ? AND json_extract(raw_data, '$.name') = ?"
    );
    $find->execute([substr($name, 1), $name]);
    $order = $find->fetchAll()[0] ?? null;
    if ($order === null) {
        return [
            'outcome' => 'order_missing',
            'detail'  => "Order {$name} is not in Cent Notes.  The 2:00 AM sync usually brings in a missing order, and this one is then fulfilled by itself.  If it is still unfulfilled after that, fulfill it in Shopify by hand.",
            'order'   => null,
        ];
    }

    $answer = static fn (string $outcome, string $detail): array => ['outcome' => $outcome, 'detail' => $detail, 'order' => $order];

    foreach (json_decode($order['raw_data'], associative: true)['fulfillments'] ?? [] as $f) {
        if (fulfillmentIsLive((string) ($f['status'] ?? '')) && in_array($tracking, $f['tracking_numbers'] ?? [], true)) {
            return $answer('already_fulfilled', "Order {$name} already has this tracking number.");
        }
    }

    // Asked every time, whatever Cent Notes holds: a create that timed out last
    // run may still have gone through, and only Shopify knows.
    $gid  = 'gid://shopify/Order/' . $order['shopify_order_id'];
    $live = fulfillmentGraphql($config, <<<'GRAPHQL'
        query OrderToFulfill($id: ID!) {
          order(id: $id) {
            cancelledAt
            fulfillments(first: 50) { status trackingInfo { number } }
            fulfillmentOrders(first: 50) { nodes { id status } }
          }
        }
        GRAPHQL, ['id' => $gid])['order'] ?? null;
    if ($live === null) {
        return $answer('not_in_shopify', "Shopify no longer has order {$name}, so there was nothing to fulfill.");
    }

    $otherNumbers = [];
    foreach ($live['fulfillments'] as $f) {
        if (!fulfillmentIsLive($f['status'])) {
            continue;
        }
        $numbers = array_filter(array_column($f['trackingInfo'], 'number'));
        if (in_array($tracking, $numbers, true)) {
            return $answer('already_fulfilled', "Order {$name} already has this tracking number.");
        }
        array_push($otherNumbers, ...$numbers);
    }

    if ($live['cancelledAt'] !== null) {
        return $answer('cancelled', "Order {$name} is cancelled in Shopify, so it was not fulfilled.  If the box has not gone out, void the label in Shippo.");
    }

    $statuses = array_column($live['fulfillmentOrders']['nodes'], 'status');
    if (in_array('ON_HOLD', $statuses, true)) {
        return $answer('on_hold', "Order {$name} is on hold in Shopify, so it was not fulfilled.  Release the hold within three days of buying the label and it is fulfilled by itself.  After that, fulfill it by hand.");
    }

    $ready = array_values(array_filter(
        $live['fulfillmentOrders']['nodes'],
        static fn (array $fo): bool => in_array($fo['status'], ['OPEN', 'IN_PROGRESS'], true)
    ));
    if ($ready === [] && in_array('SCHEDULED', $statuses, true)) {
        return $answer('scheduled', "Order {$name} is scheduled in Shopify for a later date, so it was not fulfilled.  Fulfill it by hand if it is shipping now.");
    }
    if ($dryRunDone !== null && isset($dryRunDone[$name])) {
        $ready          = [];
        $otherNumbers[] = $dryRunDone[$name];
    }
    if ($ready === []) {
        return $answer('nothing_left', $otherNumbers === []
            ? "Shopify has nothing left to fulfill on order {$name}, and no tracking number on it.  Add this one there, so the customer can follow the box."
            : "Order {$name} was already fulfilled with a different tracking number, " . implode(', ', array_unique($otherNumbers)) . '.  If this label replaces that one, change the tracking number in Shopify, or the customer is left with a dead one.  If this is a second box, add its number there.');
    }

    $carrier = shippoLabelCarrier($config['shippo_api_key'], $label);
    if (!in_array($carrier, SHIPPO_CARRIERS, true)) {
        return $answer('unknown_carrier', "The label for order {$name} is from \"{$carrier}\", which Cent Notes does not know how to name to Shopify.  Fulfill the order by hand.");
    }

    if ($dryRunDone !== null) {
        $dryRunDone[$name] = $tracking;
        return $answer('fulfilled', "Would fulfill order {$name} with {$carrier} {$tracking} and email the customer.");
    }

    $created = fulfillmentGraphql($config, <<<'GRAPHQL'
        mutation FulfillFromLabel($fulfillment: FulfillmentInput!) {
          fulfillmentCreate(fulfillment: $fulfillment) {
            fulfillment { id }
            userErrors { field message }
          }
        }
        GRAPHQL, ['fulfillment' => [
            // No line items, which means everything still unfulfilled.
            'lineItemsByFulfillmentOrder' => array_map(static fn (array $fo): array => ['fulfillmentOrderId' => $fo['id']], $ready),
            'trackingInfo'                => ['company' => $carrier, 'number' => $tracking],
            'notifyCustomer'              => true,
        ]])['fulfillmentCreate'] ?? null;

    if (!empty($created['userErrors'])) {
        return $answer('refused', "Shopify refused to fulfill order {$name}: " . implode('; ', array_column($created['userErrors'], 'message')) . '  Fulfill it by hand.');
    }
    if (!isset($created['fulfillment']['id'])) {
        throw new UpstreamFailure("Shopify did not say whether it fulfilled order {$name}.");
    }
    return $answer('fulfilled', "Fulfilled order {$name} with {$carrier} {$tracking}, and Shopify is emailing the customer.");
}

/**
 * Whether a fulfillment still stands, by its status in either API's case.  One
 * cancelled and redone leaves the cancelled one behind on the order.
 */
function fulfillmentIsLive(string $status): bool
{
    return !in_array(strtoupper($status), ['CANCELLED', 'ERROR', 'FAILURE'], true);
}

/**
 * Email the admins about one label, unless they were already told of this
 * outcome.  $result is processShippoLabel()'s, already recorded.
 *
 * Marked before the send and put back if it fails, so a crash between the two
 * costs one email rather than sending one every five minutes.
 *
 * @return ?bool null when no email was owed
 */
function reportShippoLabel(array $config, PDO $db, array $recipients, array $label, array $result): ?bool
{
    $stmt = $db->prepare('SELECT reported_outcome FROM shippo_labels WHERE transaction_id = ?');
    $stmt->execute([$label['object_id']]);
    // fetchAll() finishes the read.  One left open would hold its snapshot
    // through the send, and the write after it could fail as "database is
    // locked"; see sendDueDisputeAlerts().
    $before = $stmt->fetchAll()[0]['reported_outcome'];
    if ($before === $result['outcome']) {
        return null;
    }
    if ($recipients === []) {
        return false;
    }

    $name  = shippoLabelOrderName($label);
    $links = [];
    if ($result['order'] !== null) {
        $links['Open the order in Shopify'] = sprintf(
            'https://%s/admin/orders/%s',
            $config['shopify_shop_domain'],
            rawurlencode((string) $result['order']['shopify_order_id'])
        );
        if ($config['app_base_url'] !== '') {
            $links['Open the order in Cent Notes'] = $config['app_base_url'] . '/order.php?id=' . $result['order']['id'];
        }
    }

    $mark = $db->prepare('UPDATE shippo_labels SET reported_outcome = ? WHERE transaction_id = ?');
    $mark->execute([$result['outcome'], $label['object_id']]);
    $sent = mailShippoNotice(
        $config,
        $recipients,
        'Shippo label needs attention: ' . ($name !== null ? 'order ' . $name : $label['tracking_number']),
        [$result['detail'], 'Tracking number: ' . $label['tracking_number']],
        $links
    );
    if (!$sent) {
        $mark->execute([$before, $label['object_id']]);
    }
    return $sent;
}

/**
 * Note a run in which Shippo and Shopify both answered, or email the admins
 * once when there has not been one for an hour.  $failures is what went wrong
 * this run, empty for a clean one.
 *
 * @return ?bool null when no email was owed
 */
function recordShippoRun(array $config, PDO $db, array $recipients, array $failures): ?bool
{
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('now', $utc);

    if ($failures === []) {
        $db->prepare(
            'INSERT INTO shippo_run_health (id, last_clean_at) VALUES (1, :now)
             ON CONFLICT(id) DO UPDATE SET last_clean_at = excluded.last_clean_at, failure_emailed_at = NULL'
        )->execute([':now' => $now->format('Y-m-d H:i:s')]);
        return null;
    }

    // A job that has never had a clean run gets its hour from its first try.
    $db->prepare('INSERT INTO shippo_run_health (id, last_clean_at) VALUES (1, ?) ON CONFLICT(id) DO NOTHING')
        ->execute([$now->format('Y-m-d H:i:s')]);

    $health = $db->query('SELECT last_clean_at, failure_emailed_at FROM shippo_run_health WHERE id = 1')->fetchAll()[0];
    if ($health['failure_emailed_at'] !== null
        || $health['last_clean_at'] >= $now->modify(SHIPPO_FAILURE_AFTER)->format('Y-m-d H:i:s')
    ) {
        return null;
    }
    if ($recipients === []) {
        return false;
    }

    $since = (new DateTimeImmutable($health['last_clean_at'], $utc))
        ->setTimezone(new DateTimeZone($config['display_timezone']))
        ->format('D M j, g:i A');

    $mark = $db->prepare('UPDATE shippo_run_health SET failure_emailed_at = ? WHERE id = 1');
    $mark->execute([$now->format('Y-m-d H:i:s')]);
    $sent = mailShippoNotice(
        $config,
        $recipients,
        'Shippo labels are not fulfilling orders',
        [
            "Cent Notes has not been able to finish checking Shippo labels against Shopify since {$since}.  Until it can, some orders may stay unfulfilled and their customers may get no shipping email.",
            'It keeps trying every few minutes and catches up on labels up to three days old, so there is nothing to redo if this clears soon.  If it does not, fulfill new orders in Shopify by hand.',
            'What went wrong: ' . implode(' ', array_unique($failures)),
        ],
        []
    );
    if (!$sent) {
        $mark->execute([null]);
    }
    return $sent;
}

/**
 * True when at least one address accepted it.  Requiring all of them would let
 * one mistyped address keep the email owed, and every run would send it to the
 * good ones again.
 *
 * @param list<string>          $paragraphs
 * @param array<string, string> $links  label => URL
 */
function mailShippoNotice(array $config, array $recipients, string $subject, array $paragraphs, array $links): bool
{
    $e    = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = implode("\n\n", $paragraphs) . "\n";
    $html = '';
    foreach ($paragraphs as $paragraph) {
        $html .= '<p style="font-family:sans-serif;font-size:15px">' . $e($paragraph) . '</p>';
    }
    foreach ($links as $label => $url) {
        $text .= "\n{$label}:\n{$url}\n";
        $html .= '<p style="font-family:sans-serif;font-size:14px"><a href="' . $e($url) . '">' . $e($label) . '</a></p>';
    }

    $sentAny = false;
    foreach ($recipients as $r) {
        $name    = trim((string) $r['name']) !== '' ? (string) $r['name'] : (string) $r['username'];
        $sentAny = sendMail($config, (string) $r['email'], $name, $subject, $html, $text) || $sentAny;
    }
    return $sentAny;
}
