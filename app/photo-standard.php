<?php
declare(strict_types=1);

/**
 * The product photo standard, shared by /photos.php and its two endpoints.
 *
 * A standard product's first three photos are the bottle with the three
 * sample bottles inset, the one shared samples file, and the bottle alone.
 * Any photos after those stay, and do not affect the status.
 *
 * Every photo is identified by its MediaImage id: what the Admin API's media
 * calls take and return, and what a replaced file in Shopify's Files keeps.
 * raw_data carries it two ways, depending on which path last wrote the row
 * (see photoList()), and never only as a URL, which a replace changes.
 */

// The shared samples file, referenced by every product rather than copied to
// each.  Keith replaced its picture in Files on 2026-11-26.
const PHOTO_SAMPLES_MEDIA_ID = 36114885607640;

// "PHOTO COMING SOON" as photo 1: three files named for it, and a copy named
// for a perfume.  Such a product is not listed until a real photo replaces it.
const PHOTO_PLACEHOLDER_MEDIA_IDS = [37093702009048, 37186874769624, 41094280052952, 40026062913752];

const PHOTO_STATUSES = ['to_do', 'needs_look', 'standard', 'skipped'];

/**
 * Every product the standard applies to, with its photos, its record from
 * product_photo_standards, and the status the two give it.  Placeholder
 * products are left out, as bundles and archived products are.
 *
 * @return list<array<string, mixed>>
 */
function photoProducts(PDO $db, ?int $productId = null): array
{
    $sql = "
        SELECT p.id, p.shopify_product_id, p.title, p.status,
               CASE WHEN json_valid(p.raw_data) THEN strftime('%Y-%m-%d %H:%M:%S', json_extract(p.raw_data, '$.updated_at')) END AS shopify_updated_at,
               CASE WHEN json_valid(p.raw_data) THEN json_extract(p.raw_data, '$.handle') END AS handle,
               CASE WHEN json_valid(p.raw_data) THEN json_extract(p.raw_data, '$.images') END AS images,
               CASE WHEN json_valid(p.raw_data) THEN json_extract(p.raw_data, '$.media')  END AS media,
               s.state, s.photo1_media_id, s.photo3_media_id, s.made_composite, s.skip_reason,
               s.updated_at AS recorded_at
        FROM   products p
        LEFT   JOIN product_photo_standards s ON s.product_id = p.id
        WHERE  p.deleted_at IS NULL AND p.is_bundle = 0
          AND  p.status IN ('active', 'unlisted', 'draft')
    ";
    $params = [];
    if ($productId !== null) {
        $sql     .= ' AND p.id = ?';
        $params[] = $productId;
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    $products = [];
    foreach ($stmt->fetchAll() as $row) {
        $row['photos'] = photoList($row['images'], $row['media']);
        unset($row['images'], $row['media']);
        $row['photo_status'] = photoStatus($row);
        if ($row['photo_status'] !== null) {
            $products[] = $row;
        }
    }
    return $products;
}

/**
 * A product's photos in order.  Rows written with a `media` array carry
 * ProductImage gids on their images, so the MediaImage id is the media entry
 * at the same position; every other row carries it on the image itself.  An
 * image with neither gets 0, which matches nothing.
 *
 * @return list<array{media_id: int, src: string, width: int, height: int}>
 */
function photoList(?string $imagesJson, ?string $mediaJson): array
{
    $images = json_decode((string) $imagesJson, true);
    $media  = json_decode((string) $mediaJson, true);
    $mediaByPosition = [];
    foreach (is_array($media) ? $media : [] as $m) {
        $mediaByPosition[(int) ($m['position'] ?? 0)] = (string) ($m['admin_graphql_api_id'] ?? '');
    }

    $photos = [];
    foreach (is_array($images) ? $images : [] as $image) {
        $gid = (string) ($image['admin_graphql_api_id'] ?? '');
        if (!str_starts_with($gid, 'gid://shopify/MediaImage/')) {
            $gid = $mediaByPosition[(int) ($image['position'] ?? 0)] ?? '';
        }
        $photos[] = [
            'media_id' => str_starts_with($gid, 'gid://shopify/MediaImage/') ? (int) substr($gid, 25) : 0,
            'src'      => (string) ($image['src'] ?? ''),
            'width'    => (int) ($image['width'] ?? 0),
            'height'   => (int) ($image['height'] ?? 0),
        ];
    }
    return $photos;
}

/**
 * One of PHOTO_STATUSES, or null for a product that is not listed.
 *
 * A recorded standard counts while the stored photos meet it, and also while
 * the stored payload describes Shopify as it was before the record: Shopify
 * has the new order, and raw_data catches up when the products webhook or the
 * nightly sync next writes the row.  A payload stamped after the record and not
 * meeting it means the photos were changed in Shopify since, and the product
 * is judged on them again.
 *
 * "Before" is the payload's own updated_at, Shopify's time for the change it
 * describes, not when the row was written: the update for a composite's
 * addition can arrive after the record, with the reorder's own update never
 * coming.  A tie counts as before, since Shopify can stamp the reorder in the
 * same second the record is written.
 */
function photoStatus(array $row): ?string
{
    $ids = array_column($row['photos'], 'media_id');
    if ($ids !== [] && in_array($ids[0], PHOTO_PLACEHOLDER_MEDIA_IDS, true)) {
        return null;
    }
    if ($row['state'] === 'skipped') {
        return 'skipped';
    }
    if ($row['state'] === 'standard' && (photosMeetRecord($ids, $row) || $row['shopify_updated_at'] <= $row['recorded_at'])) {
        return 'standard';
    }
    if (count($ids) === 2 && $ids[0] > 0 && $ids[0] !== PHOTO_SAMPLES_MEDIA_ID && $ids[1] === PHOTO_SAMPLES_MEDIA_ID) {
        return 'to_do';
    }
    return 'needs_look';
}

/** @param list<int> $ids */
function photosMeetRecord(array $ids, array $row): bool
{
    return ($ids[0] ?? null) === (int) $row['photo1_media_id']
        && ($ids[1] ?? null) === PHOTO_SAMPLES_MEDIA_ID
        && ($row['photo3_media_id'] === null || ($ids[2] ?? null) === (int) $row['photo3_media_id']);
}
