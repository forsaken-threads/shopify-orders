#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Back up the Shopify catalogue: every product, with its variants, media and
 * metafields, and every collection, with its rules and its products.
 *
 * Usage:
 *   php scripts/backup-shopify.php
 *
 * Runs from artifacts/cron.tab at 00:30, ahead of carmarthen's 01:15 mirror of
 * the environments directory to percival, so each night reaches percival the
 * night it is taken.  The mirror deletes what is deleted here, so the nights
 * kept here are the nights percival has.  backups/ sits beside logs/ rather
 * than in it because the mirror leaves logs/ out.
 *
 * Writes backups/shopify/YYYY-MM-DD/, dated in the display timezone on the day
 * it runs, so it holds the catalogue as the day before ended:
 * products.jsonl.gz, collections.jsonl.gz and manifest.json.  The night is
 * built in a hidden .partial directory and renamed into place only once both
 * exports are whole, so a failed run never leaves a night that looks complete.
 * A second run on one day replaces that day's.  Older nights are pruned only
 * after a run succeeds, so a job that keeps failing never eats the history.
 *
 * Exit codes: 0 = written, 1 = configuration error, 2 = Shopify or file error.
 */

$projectRoot = dirname(__DIR__);
$config      = require $projectRoot . '/app/config.php';
require $projectRoot . '/app/shopify-backup.php';

const KEEP_NIGHTS = 30;

// A bulk export of a few thousand products takes minutes; this is the point at
// which a stuck one is given up on.
const BULK_WAIT_SECONDS = 2700;

// Four connections, two deep: within Shopify's bulk limits of five and two.
// media comes in gallery order, which is the order its lines follow.
const PRODUCTS_QUERY = <<<'GRAPHQL'
{
  products {
    edges {
      node {
        id
        legacyResourceId
        handle
        title
        status
        vendor
        productType
        tags
        descriptionHtml
        templateSuffix
        createdAt
        updatedAt
        publishedAt
        seo { title description }
        options { name position values }
        variants {
          edges {
            node {
              id
              legacyResourceId
              title
              sku
              barcode
              price
              compareAtPrice
              position
              inventoryPolicy
              taxable
              selectedOptions { name value }
              inventoryItem { id }
            }
          }
        }
        media {
          edges {
            node {
              id
              mediaContentType
              alt
              ... on MediaImage { image { url width height } }
            }
          }
        }
        metafields {
          edges {
            node { namespace key type value }
          }
        }
      }
    }
  }
}
GRAPHQL;

// A manual collection's products come in its own order.
const COLLECTIONS_QUERY = <<<'GRAPHQL'
{
  collections {
    edges {
      node {
        id
        legacyResourceId
        handle
        title
        descriptionHtml
        sortOrder
        templateSuffix
        updatedAt
        seo { title description }
        image { url altText }
        ruleSet { appliedDisjunctively rules { column relation condition } }
        products {
          edges {
            node { id }
          }
        }
      }
    }
  }
}
GRAPHQL;

function say(string $line): void
{
    echo '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $line . "\n";
}

/**
 * Start a bulk export and wait for it to finish.
 *
 * @return array<string, mixed> the finished BulkOperation
 */
function runBulk(array $config, string $query, string $label): array
{
    $data = backupGql($config, <<<'GRAPHQL'
        mutation Export($query: String!) {
          bulkOperationRunQuery(query: $query, groupObjects: false) {
            bulkOperation { id status }
            userErrors { field message }
          }
        }
        GRAPHQL, ['query' => $query]);
    $errors = $data['bulkOperationRunQuery']['userErrors'] ?? [];
    if ($errors !== []) {
        throw new RuntimeException("{$label}: Shopify refused the export: " . implode('; ', array_column($errors, 'message')));
    }
    $id = $data['bulkOperationRunQuery']['bulkOperation']['id'] ?? null;
    if (!is_string($id)) {
        throw new RuntimeException("{$label}: Shopify started no export");
    }
    say("{$label}: started {$id}");

    $deadline = time() + BULK_WAIT_SECONDS;
    while (true) {
        sleep(5);
        $op = backupGql($config, <<<'GRAPHQL'
            query Op($id: ID!) {
              bulkOperation(id: $id) { id status errorCode objectCount rootObjectCount url }
            }
            GRAPHQL, ['id' => $id])['bulkOperation'] ?? null;
        if (!is_array($op)) {
            throw new RuntimeException("{$label}: Shopify has no export {$id}");
        }
        if ($op['status'] === 'COMPLETED') {
            return $op;
        }
        if (in_array($op['status'], ['FAILED', 'CANCELED', 'EXPIRED'], true)) {
            throw new RuntimeException("{$label}: the export ended {$op['status']}" . ($op['errorCode'] ? " ({$op['errorCode']})" : ''));
        }
        if (time() >= $deadline) {
            throw new RuntimeException("{$label}: the export was still {$op['status']} after " . BULK_WAIT_SECONDS . ' seconds');
        }
    }
}

/**
 * Download an export's JSON Lines into a gzipped file, and check it holds as
 * many objects as Shopify counted.  An export of nothing has no URL.
 */
function download(?string $url, string $dest, int $expected, string $label): int
{
    $out = gzopen($dest, 'wb6');
    if ($out === false) {
        throw new RuntimeException("{$label}: cannot write {$dest}");
    }
    $lines = 0;
    if ($url !== null) {
        $in = @fopen($url, 'rb', false, stream_context_create(['http' => ['timeout' => 120]]));
        if ($in === false) {
            gzclose($out);
            throw new RuntimeException("{$label}: the export could not be downloaded");
        }
        while (($line = fgets($in)) !== false) {
            if (gzwrite($out, $line) === false) {
                throw new RuntimeException("{$label}: writing {$dest} failed");
            }
            if (trim($line) !== '') {
                $lines++;
            }
        }
        fclose($in);
    }
    if (!gzclose($out)) {
        throw new RuntimeException("{$label}: writing {$dest} failed");
    }
    if ($lines !== $expected) {
        throw new RuntimeException("{$label}: the download has {$lines} objects where Shopify counted {$expected}");
    }
    return $lines;
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

if ($config['shopify_shop_domain'] === '' || $config['shopify_access_token'] === '') {
    fwrite(STDERR, "Error: SHOPIFY_SHOP_DOMAIN and the token in shopify.ini must both be set.\n");
    exit(1);
}

$today    = new DateTimeImmutable('now', new DateTimeZone($config['display_timezone']));
$date     = $today->format('Y-m-d');
$root     = backupRoot();
$partial  = "{$root}/.{$date}.partial";
$replaced = "{$root}/.{$date}.replaced";
$final    = "{$root}/{$date}";

say("Backing up the catalogue of {$config['shopify_shop_domain']} to {$final}");
try {
    if (!is_dir($root) && !mkdir($root, 0755, true)) {
        throw new RuntimeException("cannot create {$root}");
    }
    removeTree($partial);
    if (!mkdir($partial, 0755)) {
        throw new RuntimeException("cannot create {$partial}");
    }

    $manifest = ['taken_at' => gmdate('c'), 'shop' => $config['shopify_shop_domain'], 'api_version' => BACKUP_API_VERSION];
    foreach (['products' => PRODUCTS_QUERY, 'collections' => COLLECTIONS_QUERY] as $name => $query) {
        $op    = runBulk($config, $query, $name);
        $lines = download($op['url'] ?? null, "{$partial}/{$name}.jsonl.gz", (int) $op['objectCount'], $name);
        $manifest[$name] = ['operation' => $op['id'], 'top_level' => (int) $op['rootObjectCount'], 'objects' => $lines];
        say("{$name}: {$op['rootObjectCount']} {$name}, {$lines} objects in all");
    }
    if (file_put_contents("{$partial}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false) {
        throw new RuntimeException('cannot write the manifest');
    }

    removeTree($replaced);
    if (is_dir($final) && !rename($final, $replaced)) {
        throw new RuntimeException("cannot move aside today's earlier {$final}");
    }
    if (!rename($partial, $final)) {
        throw new RuntimeException("cannot move {$partial} into place");
    }
    removeTree($replaced);
} catch (Throwable $e) {
    say('FAILED: ' . $e->getMessage());
    removeTree($partial);
    // Failing between the two renames must not lose today's earlier night.
    if (!is_dir($final) && is_dir($replaced)) {
        rename($replaced, $final);
    }
    exit(2);
}

// Nights are named for their dates, so the oldest to keep is a string compare.
// Only names of exactly that shape, and leftovers of an interrupted run, are
// ever removed.
$cutoff = $today->modify('-' . KEEP_NIGHTS . ' days')->format('Y-m-d');
foreach (scandir($root) ?: [] as $name) {
    $stale = preg_match('/^\d{4}-\d{2}-\d{2}$/', $name) === 1 && $name <= $cutoff
          || preg_match('/^\.\d{4}-\d{2}-\d{2}\.(partial|replaced)$/', $name) === 1;
    if ($stale) {
        removeTree("{$root}/{$name}");
        say("Removed {$name}");
    }
}

say("Done: {$final}");
