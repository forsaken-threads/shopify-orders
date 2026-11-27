<?php
declare(strict_types=1);

/**
 * The nightly catalogue backup, shared by scripts/backup-shopify.php, which
 * writes it, and scripts/restore-collection.php, which reads it.
 *
 * A night is a directory under backups/shopify named for the date it was taken,
 * holding Shopify's bulk-export JSON Lines, gzipped: products.jsonl.gz and
 * collections.jsonl.gz, with a manifest.json.  A nested connection's nodes are
 * lines of their own carrying __parentId, after their parent: a product's
 * variants, media and metafields, and a collection's products, which are its
 * membership.
 */

require_once __DIR__ . '/shopify.php';

// The version these queries' shapes were read from, as for the photo standard
// and the Out of Stock report.  Collection.ruleSet and collectionAddProductsV2
// are deprecated in it, and keep working while it is supported.
const BACKUP_API_VERSION = '2026-07';

function backupRoot(): string
{
    return dirname(__DIR__) . '/backups/shopify';
}

/**
 * One Admin API call, its `data` returned.  A throttled call never ran, so it
 * is repeated after a wait; anything else wrong throws with Shopify's words.
 *
 * @param array<string, mixed> $variables
 */
function backupGql(array $config, string $query, array $variables = []): array
{
    for ($attempt = 1; ; $attempt++) {
        $result = shopifyGraphql($config['shopify_shop_domain'], $config['shopify_access_token'], BACKUP_API_VERSION, $query, $variables);
        $errors = $result['body']['errors'] ?? null;
        $codes  = is_array($errors) ? array_column(array_column($errors, 'extensions'), 'code') : [];
        if (!in_array('THROTTLED', $codes, true) || $attempt === 5) {
            break;
        }
        sleep(2 * $attempt);
    }

    // The status before `errors`, because a 401 carries them as a string.
    if ($result['status'] === 0) {
        throw new RuntimeException('Shopify did not answer');
    }
    if ($result['body'] === null || $result['status'] !== 200) {
        throw new RuntimeException('HTTP ' . $result['status'] . (is_string($errors) ? ': ' . $errors : ''));
    }
    if (!empty($errors)) {
        throw new RuntimeException(implode('; ', array_column($errors, 'message')));
    }
    return $result['body']['data'] ?? [];
}

/**
 * Each line of a gzipped JSON Lines file, decoded.
 *
 * @return Generator<int, array<string, mixed>>
 */
function backupLines(string $path): Generator
{
    $fh = @gzopen($path, 'rb');
    if ($fh === false) {
        throw new RuntimeException("Cannot read {$path}");
    }
    try {
        while (($line = gzgets($fh)) !== false) {
            if (trim($line) !== '') {
                yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            }
        }
    } finally {
        gzclose($fh);
    }
}
