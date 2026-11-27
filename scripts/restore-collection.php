#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Put a collection's products back as a night's backup had them.
 *
 * Usage:
 *   php scripts/restore-collection.php <collection> <YYYY-MM-DD> [--apply]
 *
 * <collection> is its handle, its numeric id or its gid, as the backup has it.
 * <YYYY-MM-DD> is a night under backups/shopify; a night is dated the morning
 * it was taken, so it holds the catalogue as the day before ended.
 *
 * Without --apply nothing changes: it compares that night's products with the
 * collection's in Shopify now and lists what differs.  With --apply it adds
 * back the missing ones that still exist, in the backup's order, and reads the
 * collection again to report what it now holds.  It never removes a product:
 * one added since the backup is listed and left alone.
 *
 * An automated collection's products follow its rules, so for one of those it
 * prints the rules the backup holds beside the ones Shopify has now, to be put
 * back in Shopify admin, and changes nothing.
 *
 * Exit codes: 0 = done, or nothing to do; 1 = usage or backup problem;
 * 2 = Shopify problem, or products still missing after --apply.
 */

$projectRoot = dirname(__DIR__);
$config      = require $projectRoot . '/app/config.php';
require $projectRoot . '/app/shopify-backup.php';

// Product ids per call to add them and to check they still exist.  Shopify
// states no limit for adding; 250 is the most its connections return at once.
const RESTORE_CHUNK = 250;

$args  = array_values(array_filter(array_slice($argv, 1), fn ($a) => $a !== '--apply'));
$apply = in_array('--apply', $argv, true);
if (count($args) !== 2 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $args[1])) {
    fwrite(STDERR, "Usage: php scripts/restore-collection.php <collection handle or id> <YYYY-MM-DD> [--apply]\n");
    exit(1);
}
[$wanted, $date] = $args;

$night = backupRoot() . '/' . $date;
if (!is_file("{$night}/collections.jsonl.gz") || !is_file("{$night}/products.jsonl.gz")) {
    $nights = array_values(preg_grep('/^\d{4}-\d{2}-\d{2}$/', scandir(backupRoot()) ?: []) ?: []);
    fwrite(STDERR, "No backup for {$date}." . ($nights === [] ? '' : '  Nights on hand: ' . $nights[0] . ' to ' . end($nights) . '.') . "\n");
    exit(1);
}
if ($config['shopify_shop_domain'] === '' || $config['shopify_access_token'] === '') {
    fwrite(STDERR, "Error: SHOPIFY_SHOP_DOMAIN and the token in shopify.ini must both be set.\n");
    exit(1);
}

function rulesText(?array $ruleSet): string
{
    if ($ruleSet === null) {
        return '  (none: a manual collection)';
    }
    $lines = ['  Products must match ' . ($ruleSet['appliedDisjunctively'] ? 'any' : 'all') . ' of:'];
    foreach ($ruleSet['rules'] as $rule) {
        $lines[] = "    {$rule['column']} {$rule['relation']} \"{$rule['condition']}\"";
    }
    return implode("\n", $lines);
}

// ── The backup's collection and its products ────────────────────────────────

$collection = null;
$members    = [];
foreach (backupLines("{$night}/collections.jsonl.gz") as $line) {
    if (isset($line['__parentId'])) {
        $members[$line['__parentId']][] = $line['id'];
    } elseif ($collection === null && in_array($wanted, [$line['handle'], (string) $line['legacyResourceId'], $line['id']], true)) {
        $collection = $line;
    }
}
if ($collection === null) {
    fwrite(STDERR, "The {$date} backup has no collection \"{$wanted}\".\n");
    exit(1);
}
$saved = $members[$collection['id']] ?? [];

$products = [];
foreach (backupLines("{$night}/products.jsonl.gz") as $line) {
    if (!isset($line['__parentId'])) {
        $products[$line['id']] = $line['title'] . ($line['status'] === 'ACTIVE' ? '' : ' (' . strtolower($line['status']) . ')');
    }
}
$name = fn (string $id): string => ($products[$id] ?? 'not in the backup\'s products') . "  [{$id}]";

// ── The collection in Shopify now ───────────────────────────────────────────

/** @return array{0: ?array<string, mixed>, 1: list<string>} the collection, and its product ids */
function currentMembers(array $config, string $id): array
{
    $ids   = [];
    $after = null;
    do {
        $data = backupGql($config, <<<'GRAPHQL'
            query Members($id: ID!, $after: String) {
              collection(id: $id) {
                id
                title
                ruleSet { appliedDisjunctively rules { column relation condition } }
                products(first: 250, after: $after) {
                  edges { node { id } }
                  pageInfo { hasNextPage endCursor }
                }
              }
            }
            GRAPHQL, ['id' => $id, 'after' => $after]);
        $current = $data['collection'] ?? null;
        if ($current === null) {
            return [null, []];
        }
        foreach ($current['products']['edges'] as $edge) {
            $ids[] = $edge['node']['id'];
        }
        $after = $current['products']['pageInfo']['hasNextPage'] ? $current['products']['pageInfo']['endCursor'] : null;
    } while ($after !== null);
    return [$current, $ids];
}

try {
    [$current, $now] = currentMembers($config, $collection['id']);
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Reading the collection from Shopify failed: ' . $e->getMessage() . "\n");
    exit(2);
}

echo "{$collection['title']} ({$collection['handle']}, {$collection['id']})\n";

if ($current === null) {
    echo "It is no longer in Shopify.  Recreate it in Shopify admin, then restore its products\n"
       . "by hand: the {$date} backup lists " . count($saved) . " in collections.jsonl.gz under its id.\n"
       . "Its rules then were:\n" . rulesText($collection['ruleSet']) . "\n";
    exit(2);
}

if ($collection['ruleSet'] !== null || $current['ruleSet'] !== null) {
    echo "An automated collection: its products follow its rules, so put the rules back in Shopify admin.\n"
       . "Rules on {$date}:\n" . rulesText($collection['ruleSet']) . "\n"
       . "Rules now:\n" . rulesText($current['ruleSet']) . "\n"
       . 'Products on ' . $date . ': ' . count($saved) . '.  Products now: ' . count($now) . ".\n";
    exit(0);
}

$missing = array_values(array_diff($saved, $now));
$added   = array_values(array_diff($now, $saved));
echo "On {$date}: " . count($saved) . ' products.  Now: ' . count($now) . ".\n"
   . 'Missing now: ' . count($missing) . '.  Added since: ' . count($added) . ".\n";
if ($missing !== []) {
    echo "\nMissing now:\n";
    foreach ($missing as $id) {
        echo '  ' . $name($id) . "\n";
    }
}
if ($added !== []) {
    echo "\nAdded since, which this never removes:\n";
    foreach ($added as $id) {
        echo '  ' . $name($id) . "\n";
    }
}

if ($missing === []) {
    echo "\nNothing to restore.\n";
    exit(0);
}
if (!$apply) {
    echo "\nNothing was changed.  Run again with --apply to add the " . count($missing) . " missing products back.\n";
    exit(0);
}

// ── Adding them back ────────────────────────────────────────────────────────

try {
    // A product deleted since the backup cannot go back in, and one bad id
    // fails the whole add.
    $exists = [];
    foreach (array_chunk($missing, RESTORE_CHUNK) as $chunk) {
        $data = backupGql($config, <<<'GRAPHQL'
            query Exist($ids: [ID!]!) { nodes(ids: $ids) { ... on Product { id } } }
            GRAPHQL, ['ids' => $chunk]);
        foreach ($data['nodes'] ?? [] as $node) {
            if (isset($node['id'])) {
                $exists[$node['id']] = true;
            }
        }
    }
    $gone    = array_values(array_filter($missing, fn ($id) => !isset($exists[$id])));
    $restore = array_values(array_filter($missing, fn ($id) => isset($exists[$id])));
    if ($gone !== []) {
        echo "\nNo longer in Shopify, so not added:\n";
        foreach ($gone as $id) {
            echo '  ' . $name($id) . "\n";
        }
    }

    foreach (array_chunk($restore, RESTORE_CHUNK) as $i => $chunk) {
        $data = backupGql($config, <<<'GRAPHQL'
            mutation Add($id: ID!, $productIds: [ID!]!) {
              collectionAddProductsV2(id: $id, productIds: $productIds) {
                job { id done }
                userErrors { field message }
              }
            }
            GRAPHQL, ['id' => $collection['id'], 'productIds' => $chunk]);
        $errors = $data['collectionAddProductsV2']['userErrors'] ?? [];
        if ($errors !== []) {
            throw new RuntimeException('Shopify refused the add: ' . implode('; ', array_column($errors, 'message')));
        }
        $job = $data['collectionAddProductsV2']['job'] ?? null;
        for ($wait = 0; is_array($job) && !$job['done']; $wait++) {
            if ($wait === 60) {
                throw new RuntimeException("Shopify had not finished adding after two minutes (job {$job['id']})");
            }
            sleep(2);
            $job = backupGql($config, 'query Job($id: ID!) { job(id: $id) { id done } }', ['id' => $job['id']])['job'] ?? null;
        }
        echo 'Added ' . count($chunk) . ' (batch ' . ($i + 1) . ").\n";
    }

    [, $after] = currentMembers($config, $collection['id']);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\nRun it again without --apply to see where the collection stands.\n");
    exit(2);
}

$still = array_values(array_diff($restore, $after));
echo "\nThe collection now has " . count($after) . ' products.  '
   . ($still === [] ? 'Every missing product that still exists is back.' : count($still) . ' are still missing.') . "\n";
exit($still === [] ? 0 : 2);
