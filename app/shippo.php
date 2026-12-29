<?php
declare(strict_types=1);

/**
 * Reading labels from Shippo's API.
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
 * REFUNDED, REFUNDPENDING and REFUNDREJECTED are voided labels or attempts to
 * void one, so only SUCCESS counts.  A test key sees only sample labels and a
 * live key should see none, so `test` has to agree with the key.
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
            if (($label['status'] ?? '') === 'SUCCESS'
                && ($label['test'] ?? null) === $isTestKey
                && (string) ($label['tracking_number'] ?? '') !== ''
            ) {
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
 * @throws UpstreamFailure
 */
function shippoLabelCarrier(string $apiKey, array $label): string
{
    $rate = $label['rate'] ?? '';
    if (!is_array($rate)) {
        $rate = shippoGet($apiKey, '/rates/' . rawurlencode((string) $rate));
    }
    return (string) ($rate['provider'] ?? '');
}
