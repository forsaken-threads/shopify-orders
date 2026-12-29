<?php
declare(strict_types=1);

/**
 * Labels bought in Shippo, from either of two sources: its API, with a
 * SHIPPO_API_KEY, or what it posted to public/webhooks/shippo.php, without one.
 *
 * Nothing here buys, changes or voids a label, though a live SHIPPO_API_KEY
 * could: it is a secret, and no message built here carries it.
 */

const SHIPPO_API_BASE = 'https://api.goshippo.com';

/**
 * A service this app depends on did not answer, or answered with an error.
 *
 * Not a RuntimeException: PDOException is one, and a caller that carries on
 * past an outage must not carry on past a broken database.
 */
class UpstreamFailure extends Exception
{
}

/**
 * GET one Shippo resource and decode it.
 *
 * @throws UpstreamFailure
 */
function shippoGet(string $apiKey, string $path): array
{
    $body = @file_get_contents(SHIPPO_API_BASE . $path, false, stream_context_create([
        'http' => [
            'method'          => 'GET',
            'header'          => 'Authorization: ShippoToken ' . $apiKey . "\r\nAccept: application/json",
            'timeout'         => 30,
            'ignore_errors'   => true,
            // PHP repeats the Authorization header to wherever it is redirected.
            'follow_location' => 0,
        ],
    ]));
    if ($body === false) {
        throw new UpstreamFailure('Shippo did not answer.');
    }

    preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0] ?? '', $m);
    $status = (int) ($m[1] ?? 0);
    $data   = json_decode($body, associative: true);
    if ($status !== 200 || !is_array($data)) {
        $detail = is_array($data) && is_string($data['detail'] ?? null) ? ': ' . $data['detail'] : '';
        throw new UpstreamFailure(sprintf('Shippo answered HTTP %d%s.', $status, $detail));
    }
    return $data;
}

/**
 * Every label bought since $since that is paid for, not voided and trackable,
 * oldest first, so that of two labels for one order the first one bought is the
 * one that fulfills it.
 *
 * A test key sees only sample labels and a live key should see none, so `test`
 * has to agree with the key.
 *
 * @return list<array>
 * @throws UpstreamFailure
 */
function shippoRecentLabels(string $apiKey, DateTimeImmutable $since): array
{
    $isTestKey = isShippoTestKey($apiKey);
    $labels    = [];
    $page      = 1;

    do {
        $data = shippoGet($apiKey, '/transactions?' . http_build_query([
            'object_created_gte' => $since->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'results'            => 100,
            'page'               => $page++,
        ]));
        if (!is_array($data['results'] ?? null)) {
            throw new UpstreamFailure('Shippo answered without a list of labels.');
        }
        foreach ($data['results'] as $label) {
            if (shippoLabelCounts($label, $isTestKey)) {
                // Keyed, because a label bought between two pages pushes one
                // already read onto the next.
                $labels[$label['object_id']] = $label;
            }
        }
        // Not a short page: a full last page has no page after it, and asking
        // for one is a 404.
    } while (($data['next'] ?? null) !== null);

    usort($labels, static fn (array $a, array $b): int => $a['object_created'] <=> $b['object_created']);
    return $labels;
}

/**
 * Whether a label is one to fulfill from.  REFUNDED, REFUNDPENDING and
 * REFUNDREJECTED are voided labels or attempts to void one, so only SUCCESS is.
 */
function shippoLabelCounts(array $label, bool $wantTest): bool
{
    return ($label['status'] ?? '') === 'SUCCESS'
        && ($label['test'] ?? null) === $wantTest
        && (string) ($label['tracking_number'] ?? '') !== '';
}

/**
 * shippoRecentLabels() from what the webhook stored.
 *
 * `test` is checked here as well as on the way in, because a local database is
 * a copy of production's and holds live labels for real orders.
 *
 * @return list<array>
 */
function shippoStoredLabels(PDO $db, DateTimeImmutable $since, bool $wantTest): array
{
    $stmt = $db->prepare('SELECT label FROM shippo_webhook_labels WHERE object_created >= ? ORDER BY object_created');
    $stmt->execute([shippoTime($since->format('c'))]);

    $labels = array_map(
        static fn (string $json): array => json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR),
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );
    return array_values(array_filter($labels, static fn (array $l): bool => shippoLabelCounts($l, $wantTest)));
}

/**
 * Insert or update one label the webhook was sent, unless a newer state of it
 * is already stored: Shippo's retries and its two events can arrive in any
 * order.  Two states can share a millisecond, and then one not yet paid for
 * never replaces what came of it.
 *
 * The caller has checked object_id, status and both times.
 *
 * @return bool false when what is stored is newer
 */
function storeShippoLabel(PDO $db, array $label): bool
{
    // What the job reads.  The rest includes a link to the label itself, which
    // shows the customer's address.
    $kept = array_intersect_key($label, array_flip([
        'object_id', 'object_created', 'object_updated', 'status', 'test',
        'tracking_number', 'metadata', 'rate', 'tracking_url_provider',
    ]));

    $stmt = $db->prepare(<<<'SQL'
        INSERT INTO shippo_webhook_labels (transaction_id, object_created, object_updated, label)
        VALUES (:id, :created, :updated, :label)
        ON CONFLICT(transaction_id) DO UPDATE SET
            object_created = excluded.object_created,
            object_updated = excluded.object_updated,
            label          = excluded.label
        WHERE excluded.object_updated > shippo_webhook_labels.object_updated
           OR (excluded.object_updated = shippo_webhook_labels.object_updated
               AND json_extract(excluded.label, '$.status') NOT IN ('QUEUED', 'WAITING'))
    SQL);
    $stmt->execute([
        ':id'      => $label['object_id'],
        ':created' => shippoTime($label['object_created']),
        ':updated' => shippoTime($label['object_updated']),
        ':label'   => json_encode($kept, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
    ]);
    return $stmt->rowCount() === 1;
}

/**
 * One of Shippo's times as UTC text to the millisecond, or null when it is not
 * one.  Shippo writes them with and without milliseconds, which do not compare
 * as text.
 */
function shippoTime(mixed $iso): ?string
{
    if (!is_string($iso) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:\d\d)$/D', $iso)) {
        return null;
    }
    try {
        return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    } catch (Exception) {
        return null;
    }
}

/**
 * Sample labels are for everywhere but production, and real ones for production
 * alone.  app_env is 'production' when APP_ENV is not set.
 */
function shippoWantsTestLabels(array $config): bool
{
    return strtolower($config['app_env']) !== 'production';
}

function isShippoTestKey(string $apiKey): bool
{
    return str_starts_with($apiKey, 'shippo_test_');
}

/**
 * The Shopify order name a label was bought for, like '#10097', or null when
 * the label does not say exactly that.
 */
function shippoLabelOrderName(array $label): ?string
{
    return preg_match('/^Order (#\d+)$/D', (string) ($label['metadata'] ?? ''), $m) ? $m[1] : null;
}

/**
 * The carrier as Shippo names it.  A label carries its rate, and only the rate
 * names the carrier; Shippo's spec lets the rate be an id or the object.
 *
 * An id cannot be looked up without a key.  The label's tracking link then says
 * whose it is, and a link that is neither carrier's comes back as its host.
 *
 * @throws UpstreamFailure
 */
function shippoLabelCarrier(string $apiKey, array $label): string
{
    $rate = $label['rate'] ?? '';
    if (!is_array($rate) && $apiKey === '') {
        $host = strtolower((string) parse_url((string) ($label['tracking_url_provider'] ?? ''), PHP_URL_HOST));
        return match (true) {
            str_ends_with('.' . $host, '.ups.com')  => 'UPS',
            str_ends_with('.' . $host, '.usps.com') => 'USPS',
            default                                 => $host,
        };
    }
    if (!is_array($rate)) {
        $rate = shippoGet($apiKey, '/rates/' . rawurlencode((string) $rate));
    }
    return (string) ($rate['provider'] ?? '');
}
