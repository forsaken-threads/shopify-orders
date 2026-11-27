<?php
declare(strict_types=1);

/**
 * Bring one product's photos to the standard, from /photos.php.
 *
 * POST /api/photo-standardize.php
 * Body (multipart/form-data):
 *   product_id    — internal products.id
 *   action        — 'standardize' or 'accept'
 *   photos        — the MediaImage ids the page showed, in order, comma-separated
 *   composite     — standardize: the PNG the page made from photo 1
 *   remove_photo2 — accept: '1' when the operator confirmed photo 2 is a copy
 *                   of the samples picture
 * Header: X-CSRF-Token: <token>
 *
 * Standardize adds the composite and moves it first, the shared samples file
 * second, so photo 1 becomes photo 3.  Accept keeps photo 1 and puts the shared
 * file second, taking photo 2 off this product first if asked to.  Either
 * attaches the shared file when the product lacks it.  Nothing else is
 * detached, and no file is deleted except a composite this request made and
 * could not put in place.
 *
 * Shopify's photos must still be the ones the page showed, and the result is
 * read back from Shopify and recorded only once it is the order asked for.
 * The record is what refuses a second composite while raw_data still shows
 * the photos from before the first.
 *
 * Returns {ok:true} or {ok:false, error}.  Every attempt that reaches Shopify
 * is logged to logs/photo-standard.log with who asked.
 *
 * Requires the 'product_photos' permission (admin+).
 */

$config = require __DIR__ . '/../../app/config.php';
require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/shopify.php';
require_once __DIR__ . '/../../app/photo-standard.php';

$user = requireApiPermission($config, 'product_photos');

header('Content-Type: application/json');

// Pinned beside the Out of Stock report's, for the same reason: these calls'
// shapes were read from this version, and SHOPIFY_API_VERSION is the sync
// scripts' pin.
const PHOTO_API_VERSION = '2026-07';

// How long to wait on Shopify's own processing at each step: a new photo
// becoming ready, an attach or detach landing, a reorder job finishing.
const PHOTO_WAIT_SECONDS = 45;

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

// The Shopify calls below take seconds, and PHP holds the session lock for
// the request; without this the operator's other tabs wait on it.
session_write_close();

if ($config['shopify_access_token'] === '' || $config['shopify_shop_domain'] === '') {
    fail(503, 'Changing photos is not configured on this server.');
}

$productId = (int) ($_POST['product_id'] ?? 0);
$action    = (string) ($_POST['action'] ?? '');
$shownRaw  = (string) ($_POST['photos'] ?? '');
if ($productId <= 0 || !in_array($action, ['standardize', 'accept'], true) || !preg_match('/^\d+(,\d+)*$/', $shownRaw)) {
    fail(400, 'Invalid request.');
}
$shown = array_map('intval', explode(',', $shownRaw));

$db      = getDb($config);
$product = photoProducts($db, $productId)[0] ?? null;
if ($product === null) {
    fail(404, 'That product is not one the photo standard covers.');
}
if (!in_array($product['photo_status'], ['to_do', 'needs_look'], true)) {
    fail(409, $product['photo_status'] === 'standard'
        ? 'This product is already standard.  Reload the page.'
        : 'This product is skipped.  Unskip it first.');
}
// Accepting is for a photo 1 somebody already made into a composite, which a
// product on the to-do pattern does not have.
if ($action === 'accept' && $product['photo_status'] !== 'needs_look') {
    fail(409, 'Only a product that needs a look can be accepted as it is.');
}
if ($shown[0] === PHOTO_SAMPLES_MEDIA_ID) {
    fail(400, 'Photo 1 is the samples picture itself.');
}

$composite = null;
if ($action === 'standardize') {
    $upload = $_FILES['composite'] ?? null;
    if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        fail(400, ($upload['error'] ?? null) === UPLOAD_ERR_INI_SIZE
            ? 'The composite is larger than this server accepts.'
            : 'The composite did not arrive.');
    }
    $size = @getimagesize($upload['tmp_name']);
    if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] !== $size[1]) {
        fail(400, 'The composite is not a square PNG.');
    }
    $composite = (string) file_get_contents($upload['tmp_name']);
}

$productGid = 'gid://shopify/Product/' . $product['shopify_product_id'];
$samplesGid = mediaGid(PHOTO_SAMPLES_MEDIA_ID);

function mediaGid(int $id): string
{
    return 'gid://shopify/MediaImage/' . $id;
}

/**
 * One Admin API call, its `data` returned.  A throttled call never ran, so it
 * is repeated after a wait; anything else wrong throws with Shopify's words.
 */
function gql(array $config, string $query, array $variables): array
{
    for ($attempt = 1; ; $attempt++) {
        $result = shopifyGraphql($config['shopify_shop_domain'], $config['shopify_access_token'], PHOTO_API_VERSION, $query, $variables);
        $errors = $result['body']['errors'] ?? null;
        $codes  = is_array($errors) ? array_column(array_column($errors, 'extensions'), 'code') : [];
        if (!in_array('THROTTLED', $codes, true) || $attempt === 4) {
            break;
        }
        sleep(2);
    }

    // The status before `errors`, because a 401 carries them as a string.
    if ($result['status'] === 0) {
        throw new RuntimeException('Shopify did not answer');
    }
    if ($result['body'] === null || $result['status'] !== 200) {
        throw new RuntimeException('HTTP ' . $result['status']);
    }
    if (!empty($errors)) {
        throw new RuntimeException(implode('; ', array_column($errors, 'message')));
    }
    return $result['body']['data'] ?? [];
}

/** @param array<int, array<string, mixed>> $userErrors */
function throwUserErrors(string $step, array $userErrors): void
{
    if ($userErrors !== []) {
        throw new RuntimeException($step . ': ' . implode('; ', array_column($userErrors, 'message')));
    }
}

/**
 * The product's media in Shopify, in order.
 *
 * @return list<array{id: int, status: string, errors: string}>
 */
function readMedia(array $config, string $productGid): array
{
    $data = gql($config, <<<'GRAPHQL'
        query ProductMedia($id: ID!) {
          product(id: $id) {
            media(first: 25) { nodes { id status mediaErrors { message } } }
          }
        }
        GRAPHQL, ['id' => $productGid]);
    if (!isset($data['product'])) {
        throw new RuntimeException('Shopify has no such product');
    }

    $media = [];
    foreach ($data['product']['media']['nodes'] as $node) {
        $media[] = [
            'id'     => (int) substr((string) strrchr((string) $node['id'], '/'), 1),
            'status' => (string) $node['status'],
            'errors' => implode('; ', array_column($node['mediaErrors'] ?? [], 'message')),
        ];
    }
    return $media;
}

/**
 * Read the product's media until $until accepts it, and return that read.
 *
 * @param callable(list<array{id: int, status: string, errors: string}>): bool $until
 */
function waitForMedia(array $config, string $productGid, callable $until, string $timeoutMessage): array
{
    $deadline = microtime(true) + PHOTO_WAIT_SECONDS;
    while (true) {
        $media = readMedia($config, $productGid);
        if ($until($media)) {
            return $media;
        }
        if (microtime(true) >= $deadline) {
            throw new RuntimeException($timeoutMessage);
        }
        usleep(1_500_000);
    }
}

/** @param array<int, int> $moves media id => new zero-based position, applied in order */
function reorderMedia(array $config, string $productGid, array $moves): void
{
    $input = [];
    foreach ($moves as $id => $position) {
        $input[] = ['id' => mediaGid($id), 'newPosition' => (string) $position];
    }
    $data = gql($config, <<<'GRAPHQL'
        mutation Reorder($id: ID!, $moves: [MoveInput!]!) {
          productReorderMedia(id: $id, moves: $moves) {
            job { id }
            mediaUserErrors { code field message }
          }
        }
        GRAPHQL, ['id' => $productGid, 'moves' => $input]);
    throwUserErrors('Reordering', $data['productReorderMedia']['mediaUserErrors'] ?? []);
}

/** @param list<array<string, mixed>> $files FileUpdateInput values */
function updateFiles(array $config, array $files): void
{
    $data = gql($config, <<<'GRAPHQL'
        mutation Files($files: [FileUpdateInput!]!) {
          fileUpdate(files: $files) {
            files { id }
            userErrors { code field message }
          }
        }
        GRAPHQL, ['files' => $files]);
    throwUserErrors('Attaching or detaching', $data['fileUpdate']['userErrors'] ?? []);
}

/**
 * Send the PNG to a staged upload target, as the multipart form a POST
 * target takes: its parameters as fields, then the file.
 *
 * @param array{url: string, parameters: list<array{name: string, value: string}>} $target
 */
function uploadStaged(array $target, string $filename, string $bytes): void
{
    $boundary = 'centnotes' . bin2hex(random_bytes(12));
    $body     = '';
    foreach ($target['parameters'] as $param) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$param['name']}\"\r\n\r\n{$param['value']}\r\n";
    }
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$filename}\"\r\n"
           . "Content-Type: image/png\r\n\r\n{$bytes}\r\n--{$boundary}--\r\n";

    $context = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: multipart/form-data; boundary={$boundary}",
            'content'       => $body,
            'timeout'       => 60,
            'ignore_errors' => true,
        ],
    ]);
    $response = @file_get_contents($target['url'], false, $context);
    preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0] ?? '', $m);
    $status = (int) ($m[1] ?? 0);
    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('Uploading the composite: ' . ($status === 0 ? 'no answer' : 'HTTP ' . $status));
    }
}

$compositeId = null;
$addedUnseen = false;
$remove      = null;
$result      = 'ok';
try {
    $before    = readMedia($config, $productGid);
    $beforeIds = array_column($before, 'id');
    if ($beforeIds !== $shown) {
        throw new DomainException("This product's photos in Shopify are not the ones this page shows.  Reload the page and look again.");
    }
    $hasSamples = in_array(PHOTO_SAMPLES_MEDIA_ID, $beforeIds, true);

    if ($action === 'standardize') {
        $handle   = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $product['handle'])) ?: 'product-' . $product['id'];
        $filename = trim($handle, '-') . '-standard.png';

        $data = gql($config, <<<'GRAPHQL'
            mutation Stage($input: [StagedUploadInput!]!) {
              stagedUploadsCreate(input: $input) {
                stagedTargets { url resourceUrl parameters { name value } }
                userErrors { field message }
              }
            }
            GRAPHQL, ['input' => [[
                'resource'   => 'IMAGE',
                'filename'   => $filename,
                'mimeType'   => 'image/png',
                'httpMethod' => 'POST',
            ]]]);
        throwUserErrors('Preparing the upload', $data['stagedUploadsCreate']['userErrors'] ?? []);
        $target = $data['stagedUploadsCreate']['stagedTargets'][0] ?? null;
        if (!is_array($target)) {
            throw new RuntimeException('Preparing the upload: no target returned');
        }

        uploadStaged($target, $filename, $composite);

        // Until the new photo is seen, a failure cannot remove it: a call that
        // timed out may still have added it.
        $addedUnseen = true;
        $data = gql($config, <<<'GRAPHQL'
            mutation AddComposite($product: ProductUpdateInput!, $media: [CreateMediaInput!]) {
              productUpdate(product: $product, media: $media) {
                product { id }
                userErrors { field message }
              }
            }
            GRAPHQL, [
                'product' => ['id' => $productGid],
                'media'   => [[
                    'originalSource'   => $target['resourceUrl'],
                    'mediaContentType' => 'IMAGE',
                    'alt'              => (string) $product['title'],
                ]],
            ]);
        $addedUnseen = ($data['productUpdate']['userErrors'] ?? []) === [];
        throwUserErrors('Adding the composite', $data['productUpdate']['userErrors'] ?? []);

        // The new photo is whichever was not there before.  Shopify processes it
        // after answering, and refuses nothing on the way, so wait to see it
        // ready rather than record a photo that failed.
        waitForMedia($config, $productGid, function (array $media) use ($beforeIds, &$compositeId): bool {
            $new = array_values(array_filter($media, fn ($m) => !in_array($m['id'], $beforeIds, true)));
            if (count($new) !== 1) {
                return false;
            }
            $compositeId = $new[0]['id'];
            if ($new[0]['status'] === 'FAILED') {
                throw new RuntimeException('Shopify could not process the composite: ' . ($new[0]['errors'] ?: 'no reason given'));
            }
            return $new[0]['status'] === 'READY';
        }, 'Shopify had not finished processing the composite');

        $expected = array_merge([$compositeId, PHOTO_SAMPLES_MEDIA_ID], array_values(array_diff($beforeIds, [PHOTO_SAMPLES_MEDIA_ID])));
        $photo1   = $compositeId;
        $photo3   = $shown[0];
    } else {
        $remove = ($_POST['remove_photo2'] ?? '') === '1' && isset($shown[1]) && $shown[1] !== PHOTO_SAMPLES_MEDIA_ID
            ? $shown[1]
            : null;

        $expected = array_merge([$shown[0], PHOTO_SAMPLES_MEDIA_ID], array_values(array_diff($beforeIds, [$shown[0], PHOTO_SAMPLES_MEDIA_ID, $remove])));
        $photo1   = $shown[0];
        $photo3   = $expected[2] ?? null;
    }

    // referencesToRemove takes a file off this product's gallery and leaves it
    // in Files and on every other product, where fileDelete would remove it
    // from all of them.
    $files = [];
    if ($remove !== null) {
        $files[] = ['id' => mediaGid($remove), 'referencesToRemove' => [$productGid]];
    }
    if (!$hasSamples) {
        $files[] = ['id' => $samplesGid, 'referencesToAdd' => [$productGid]];
    }
    if ($files !== []) {
        updateFiles($config, $files);
    }

    // Wait for the attach and detach to show before moving anything, so the
    // moves are made against the photos the product now has.
    $settled = array_merge(array_values(array_diff($beforeIds, [$remove])), $compositeId === null ? [] : [$compositeId], $hasSamples ? [] : [PHOTO_SAMPLES_MEDIA_ID]);
    $current = waitForMedia($config, $productGid, function (array $media) use ($settled): bool {
        $ids = array_column($media, 'id');
        sort($ids);
        sort($settled);
        return $ids === $settled;
    }, 'Shopify had not finished attaching or detaching photos');

    if (array_column($current, 'id') !== $expected) {
        $moves = [PHOTO_SAMPLES_MEDIA_ID => 1];
        if ($compositeId !== null) {
            $moves = [$compositeId => 0] + $moves;
        }
        reorderMedia($config, $productGid, $moves);
        waitForMedia($config, $productGid, fn (array $media): bool => array_column($media, 'id') === $expected,
            'Shopify had not finished reordering the photos');
    }

    $db->prepare("
        INSERT INTO product_photo_standards
            (product_id, state, photo1_media_id, photo3_media_id, made_composite, skip_reason, updated_by, updated_at)
        VALUES (?, 'standard', ?, ?, ?, NULL, ?, datetime('now'))
        ON CONFLICT(product_id) DO UPDATE SET
            state           = excluded.state,
            photo1_media_id = excluded.photo1_media_id,
            photo3_media_id = excluded.photo3_media_id,
            made_composite  = excluded.made_composite,
            skip_reason     = NULL,
            updated_by      = excluded.updated_by,
            updated_at      = excluded.updated_at
    ")->execute([$product['id'], $photo1, $photo3, (int) ($action === 'standardize'), $user['id']]);
} catch (DomainException $e) {
    $result = 'refused: ' . $e->getMessage();
    $error  = $e->getMessage();
    $status = 409;
} catch (RuntimeException $e) {
    $result = 'failed: ' . $e->getMessage();
    $error  = 'Shopify did not take the change.  ' . $e->getMessage() . '.';
    $status = 502;

    // A composite left where it is would be photo 1 of nothing, at the end of
    // the gallery.  It is this request's own file and on this product alone, so
    // deleting it is safe where deleting any other file is not.
    if ($compositeId !== null && $compositeId !== PHOTO_SAMPLES_MEDIA_ID && !in_array($compositeId, $shown, true)) {
        try {
            $data = gql($config, <<<'GRAPHQL'
                mutation Remove($ids: [ID!]!) {
                  fileDelete(fileIds: $ids) { deletedFileIds userErrors { message } }
                }
                GRAPHQL, ['ids' => [mediaGid($compositeId)]]);
            throwUserErrors('Removing the composite', $data['fileDelete']['userErrors'] ?? []);
            $result .= ' | composite removed';
        } catch (RuntimeException $cleanup) {
            $result .= ' | composite NOT removed: ' . $cleanup->getMessage();
            $error  .= '  The composite it added could not be removed, and is still on the product in Shopify.';
        }
    } elseif ($addedUnseen) {
        $result .= ' | composite may have been added, unseen';
        $error  .= '  The composite may still appear at the end of the product\'s photos in Shopify.';
    }
}

$actor = $user['username'];
if (originalUsername() !== '') {
    $actor .= ' (masquerade by ' . originalUsername() . ')';
}
file_put_contents(
    dirname(__DIR__, 2) . '/logs/photo-standard.log',
    '[' . date('Y-m-d H:i:s') . "] {$actor} | product:{$product['shopify_product_id']} ({$product['title']}) | {$action}"
        . ($remove !== null ? " removing:{$remove}" : '')
        . ($compositeId !== null ? " composite:{$compositeId}" : '')
        . " | {$result}\n",
    FILE_APPEND | LOCK_EX
);

if ($result !== 'ok') {
    fail($status, $error);
}
echo json_encode(['ok' => true]);
