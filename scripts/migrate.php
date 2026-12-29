#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Database migration script — creates the schema from scratch.
 *
 * Run once before starting the application (or after wiping the database):
 *   php scripts/migrate.php
 *
 * This script is intentionally separate from the web application so that
 * schema creation never happens implicitly on every request.
 */

$projectRoot = dirname(__DIR__);
$config      = require $projectRoot . '/app/config.php';
require $projectRoot . '/app/normalize.php';

$pdo = new PDO(
    dsn: 'sqlite:' . $config['db_path'],
    options: [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$pdo->exec('PRAGMA journal_mode = WAL');
$pdo->exec('PRAGMA foreign_keys = ON');

// ── Orders ────────────────────────────────────────────────────────────────────

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS orders (
        id                 INTEGER PRIMARY KEY AUTOINCREMENT,
        shopify_order_id   TEXT    NOT NULL UNIQUE,
        order_number       TEXT    NOT NULL,
        customer_name      TEXT    NOT NULL DEFAULT '',
        customer_email     TEXT    NOT NULL DEFAULT '',
        total_price        REAL    NOT NULL DEFAULT 0.0,
        currency           TEXT    NOT NULL DEFAULT 'USD',
        status             TEXT    NOT NULL DEFAULT 'pending',
        raw_data           TEXT    NOT NULL,
        shopify_created_at TEXT    NOT NULL,
        received_at        TEXT    NOT NULL DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS order_line_items (
        id                   INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id             INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
        shopify_line_item_id TEXT    NOT NULL,
        shopify_product_id   TEXT,
        title                TEXT    NOT NULL DEFAULT '',
        variant_title        TEXT,
        variant_ml           INTEGER,
        sku                  TEXT,
        vendor               TEXT,
        quantity             INTEGER NOT NULL DEFAULT 1,
        price                REAL    NOT NULL DEFAULT 0.0,
        custom_brand         TEXT
    );

    CREATE INDEX IF NOT EXISTS idx_orders_status    ON orders(status);
    CREATE INDEX IF NOT EXISTS idx_orders_created   ON orders(shopify_created_at);
    CREATE INDEX IF NOT EXISTS idx_line_items_order ON order_line_items(order_id);

    -- Serves the "latest order for this customer" lookups in the VIP and Top
    -- Customers reports, which run once per customer.  Both the lower() and the
    -- strftime() match those queries exactly; without the index each lookup
    -- scans and sorts the whole orders table.
    CREATE INDEX IF NOT EXISTS idx_orders_email_created_utc
        ON orders(lower(customer_email),
                  strftime('%Y-%m-%d %H:%M:%S', shopify_created_at) DESC,
                  id DESC);
SQL);

// ── Products ──────────────────────────────────────────────────────────────────
//
// Local cache of Shopify products.  Populated by scripts/sync-products.php and
// kept up-to-date by the products webhook (public/webhooks/products.php).
//
// is_bundle = 1 when the product title contains the word "bundle"
//             (isBundleTitle()).  Used to identify bundle products that have
//             component relationships tracked in bundle_components.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS products (
        id                 INTEGER PRIMARY KEY AUTOINCREMENT,
        shopify_product_id TEXT    NOT NULL UNIQUE,
        title              TEXT    NOT NULL DEFAULT '',
        vendor             TEXT,
        status             TEXT    NOT NULL DEFAULT 'active',
        custom_brand       TEXT,
        is_bundle          INTEGER NOT NULL DEFAULT 0,
        raw_data           TEXT    NOT NULL DEFAULT '',
        shopify_created_at TEXT,
        synced_at          TEXT    NOT NULL DEFAULT (datetime('now')),
        deleted_at         TEXT
    );

    -- Join table that records which products are components of a bundle product.
    -- Populated separately; the migration creates the structure for future use.
    CREATE TABLE IF NOT EXISTS bundle_components (
        id                   INTEGER PRIMARY KEY AUTOINCREMENT,
        bundle_product_id    INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
        component_product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
        UNIQUE(bundle_product_id, component_product_id)
    );

    CREATE INDEX IF NOT EXISTS idx_products_shopify_id      ON products(shopify_product_id);
    CREATE INDEX IF NOT EXISTS idx_products_is_bundle       ON products(is_bundle);
    CREATE INDEX IF NOT EXISTS idx_bundle_components_bundle ON bundle_components(bundle_product_id);
SQL);

// ── Add deleted_at to existing databases ──────────────────────────────────────
//
// ALTER TABLE ADD COLUMN fails if the column already exists, so we catch and
// ignore the error — idempotent for databases created after the column was added.

try {
    $pdo->exec('ALTER TABLE products ADD COLUMN deleted_at TEXT');
    echo "Added deleted_at column to products table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

// Create the deleted_at index after the column is guaranteed to exist (whether
// the table was just created or the column was just added via ALTER TABLE above).
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_products_deleted_at ON products(deleted_at)');

// ── Add missing indexes ────────────────────────────────────────────────────────
//
// These indexes were absent from the original migration and are added here
// idempotently.  orders.shopify_order_id is looked up on every webhook upsert;
// order_line_items.shopify_product_id is joined in analytics queries.

$pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_shopify_id        ON orders(shopify_order_id)');
$pdo->exec('CREATE INDEX IF NOT EXISTS idx_line_items_product_id    ON order_line_items(shopify_product_id)');

// ── Add normalized_title to products ──────────────────────────────────────────
//
// Pre-computed lowercase, diacritic-stripped title used by product-search.php
// for accent-insensitive matching via a simple SQL LIKE query, without loading
// all product titles into PHP memory.

try {
    $pdo->exec('ALTER TABLE products ADD COLUMN normalized_title TEXT');
    echo "Added normalized_title column to products table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

$pdo->exec('CREATE INDEX IF NOT EXISTS idx_products_normalized_title ON products(normalized_title)');

// ── Add preferred_title and preferred_brand to products ──────────────────────
//
// User-chosen label printing overrides.  When set, the print modal pre-fills
// the editable Title / Brand fields with these values instead of deriving them
// from the Shopify product title.  NULL means "no preference — use defaults".

try {
    $pdo->exec('ALTER TABLE products ADD COLUMN preferred_title TEXT');
    echo "Added preferred_title column to products table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

try {
    $pdo->exec('ALTER TABLE products ADD COLUMN preferred_brand TEXT');
    echo "Added preferred_brand column to products table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

// Backfill normalized_title for any existing rows that don't have it yet.
$toBackfill = $pdo
    ->query("SELECT id, title FROM products WHERE normalized_title IS NULL")
    ->fetchAll();

if (!empty($toBackfill)) {
    $backfillStmt = $pdo->prepare("UPDATE products SET normalized_title = ? WHERE id = ?");
    foreach ($toBackfill as $row) {
        $backfillStmt->execute([normalizeTitle($row['title']), $row['id']]);
    }
    echo "Backfilled normalized_title for " . count($toBackfill) . " product(s).\n";
}

// Re-derive is_bundle wherever it disagrees with isBundleTitle(), so a change to
// the rule reaches products no sync will fetch again.
$toRederive = [];
foreach ($pdo->query("SELECT id, title, is_bundle FROM products")->fetchAll() as $row) {
    $isBundle = (int) isBundleTitle($row['title']);
    if ($isBundle !== (int) $row['is_bundle']) {
        $toRederive[$row['id']] = $isBundle;
    }
}

if (!empty($toRederive)) {
    $bundleStmt = $pdo->prepare("UPDATE products SET is_bundle = ? WHERE id = ?");
    foreach ($toRederive as $id => $isBundle) {
        $bundleStmt->execute([$isBundle, $id]);
    }
    echo "Re-derived is_bundle for " . count($toRederive) . " product(s).\n";
}

// ── Bundle completion state ──────────────────────────────────────────────────
//
// Tracks whether a bundle's component associations have been curated.  A bundle
// (products.is_bundle = 1) is considered "incomplete" when either there is no
// row here for it, or its row has is_complete = 0.  Marking complete moves the
// bundle out of the management list and makes it eligible for the bundle print
// lookup; reopening sets is_complete = 0.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS bundle_states (
        product_id  INTEGER PRIMARY KEY REFERENCES products(id) ON DELETE CASCADE,
        is_complete INTEGER NOT NULL DEFAULT 0,
        updated_at  TEXT    NOT NULL DEFAULT (datetime('now'))
    );
SQL);

// ── Users ────────────────────────────────────────────────────────────────────
//
// Auth is backed by this table.  password_hash holds a password_hash() output
// (verified with password_verify()).  preferences is a JSON blob — currently
// only tracks last_version_seen for the header release modal, but extensible.
//
// On a fresh install the existing env.ini AUTH_USER/AUTH_PASSWORD pair is
// seeded as the first user, named "Anjela Freeman".  After that, env.ini auth
// values are ignored; further accounts are added via scripts/add-user.php.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS users (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        username      TEXT    NOT NULL UNIQUE,
        password_hash TEXT    NOT NULL,
        name          TEXT    NOT NULL DEFAULT '',
        preferences   TEXT    NOT NULL DEFAULT '{}',
        created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
        updated_at    TEXT    NOT NULL DEFAULT (datetime('now'))
    );
SQL);

$existingUsers = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($existingUsers === 0) {
    $seedUser = (string) (getenv('AUTH_USER') ?: '');
    $seedPass = (string) (getenv('AUTH_PASSWORD') ?: '');
    if ($seedUser !== '' && $seedPass !== '') {
        $hash = password_hash($seedPass, PASSWORD_DEFAULT);
        $insert = $pdo->prepare(
            "INSERT INTO users (username, password_hash, name, preferences)
             VALUES (?, ?, ?, ?)"
        );
        $insert->execute([$seedUser, $hash, 'Anjela Freeman', '{}']);
        echo "Seeded user '{$seedUser}' (Anjela Freeman) from env.ini AUTH_USER/AUTH_PASSWORD.\n";
    } else {
        echo "No env.ini AUTH_USER/AUTH_PASSWORD found; skipped seeding users.\n";
        echo "Run scripts/add-user.php to add the first user.\n";
    }
}

// ── Add email + is_active to users ────────────────────────────────────────────
//
// email is used for password-reset delivery and is editable on the profile
// page.  Nullable so existing rows don't need a backfill; users will fill it
// in via profile.php.
//
// is_active gates login: rows with is_active = 0 are rejected by
// findUserByCredentials() and excluded from session lookup.  Existing rows
// default to active (1) so the switchover doesn't lock anyone out.

try {
    $pdo->exec('ALTER TABLE users ADD COLUMN email TEXT');
    echo "Added email column to users table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

try {
    $pdo->exec('ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1');
    echo "Added is_active column to users table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

// ── Add role to users ────────────────────────────────────────────────────────
//
// New rows default to basic_employee.  The seed step below promotes the two
// historic accounts that previously had unrestricted access (username
// 'root' and username 'admin') so the cut-over doesn't lock anyone out.
// See app/permissions.php for the authoritative role → permission map.

try {
    $pdo->exec("ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'basic_employee'");
    echo "Added role column to users table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

// Seed admin/root.  Idempotent — re-running the migration is a no-op
// since the role values already match.
$promotions = [
    'root'  => 'root',
    'admin' => 'admin',
];
$updateRole = $pdo->prepare("UPDATE users SET role = ? WHERE username = ? AND role != ?");
foreach ($promotions as $username => $role) {
    $updateRole->execute([$role, $username, $role]);
    if ($updateRole->rowCount() > 0) {
        echo "Promoted user '{$username}' to role '{$role}'.\n";
    }
}

// ── Password resets ──────────────────────────────────────────────────────────
//
// One row per outstanding reset.  token_hash is SHA-256 of the raw token that
// goes out in the email link — the raw token is never persisted, so a leaked
// database backup can't be used to hijack pending resets.
//
// expires_at is set to one hour after creation; the reset handler rejects
// rows where expires_at < now OR used_at IS NOT NULL.  Once consumed, used_at
// is set rather than deleting the row, so we can detect link replay.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS password_resets (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        token_hash TEXT    NOT NULL UNIQUE,
        expires_at TEXT    NOT NULL,
        used_at    TEXT,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    );

    CREATE INDEX IF NOT EXISTS idx_password_resets_user ON password_resets(user_id);
SQL);

// ── Time clock ───────────────────────────────────────────────────────────────
//
// One row per shift.  clock_out NULL means "still on the clock"; there is at
// most one such row per user at a time, enforced in PHP (not by a unique
// index, because SQLite would consider multiple NULLs as distinct).
//
// Times are stored in UTC ('YYYY-MM-DD HH:MM:SS').  All week / day grouping
// happens in the display timezone in PHP.  edited_by / edited_at record any
// admin correction made via /timecards.php; created_at is the insert time
// (typically equal to clock_in, but kept distinct so manually-added punches
// can be distinguished from organically clocked ones).
//
// timecard_approvals: one row per (user, pay-period week) once an admin has
// approved that week.  Presence of a row locks every punch in that range
// from further edits or new inserts.  week_start_date is 'YYYY-MM-DD' in
// the display timezone, matching the boundary computed by app/timeclock.php.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS time_punches (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        clock_in   TEXT    NOT NULL,
        clock_out  TEXT,
        notes      TEXT,
        edited_by  INTEGER REFERENCES users(id) ON DELETE SET NULL,
        edited_at  TEXT,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    );

    CREATE INDEX IF NOT EXISTS idx_time_punches_user_in ON time_punches(user_id, clock_in);
    CREATE INDEX IF NOT EXISTS idx_time_punches_open    ON time_punches(user_id) WHERE clock_out IS NULL;

    CREATE TABLE IF NOT EXISTS timecard_approvals (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id         INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        week_start_date TEXT    NOT NULL,
        approved_at     TEXT    NOT NULL DEFAULT (datetime('now')),
        approved_by     INTEGER NOT NULL REFERENCES users(id),
        UNIQUE(user_id, week_start_date)
    );

    CREATE INDEX IF NOT EXISTS idx_timecard_approvals_user_week
        ON timecard_approvals(user_id, week_start_date);
SQL);

// ── Hourly pay ───────────────────────────────────────────────────────────────
//
// Tracks a per-user hourly rate over time.  A row records that the given user
// earned $hourly_rate during the inclusive range [effective_from, effective_to],
// where either endpoint may be NULL to mean "no lower bound" / "still in effect".
//
// Date values are 'YYYY-MM-DD' pay-week-start dates in the display timezone —
// the same boundary the rest of the timeclock code computes via
// weekStartLocalDate().  The users page validates and snaps any admin-entered
// date to a pay-week-start before insert / update so this invariant holds.
//
// Overlap is rejected at the application layer (no DB constraint enforces it
// because the open-ended NULLs would make a CHECK constraint awkward).

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS hourly_rates (
        id             INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id        INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        hourly_rate    REAL    NOT NULL,
        effective_from TEXT,
        effective_to   TEXT,
        created_at     TEXT    NOT NULL DEFAULT (datetime('now'))
    );

    CREATE INDEX IF NOT EXISTS idx_hourly_rates_user ON hourly_rates(user_id, effective_from);
SQL);

// ── Add payment-tracking columns to timecard_approvals ───────────────────────
//
// Once an approved week is paid, paid_at / paid_by record when and by whom,
// and amount_paid is the dollar amount that was disbursed (computed from the
// total hours * the rate in effect at that week_start_date).
//
// Approved-and-paid is terminal: timecards.php blocks unapproving a paid week.

try {
    $pdo->exec('ALTER TABLE timecard_approvals ADD COLUMN paid_at TEXT');
    echo "Added paid_at column to timecard_approvals table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

try {
    $pdo->exec('ALTER TABLE timecard_approvals ADD COLUMN paid_by INTEGER REFERENCES users(id)');
    echo "Added paid_by column to timecard_approvals table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

try {
    $pdo->exec('ALTER TABLE timecard_approvals ADD COLUMN amount_paid REAL');
    echo "Added amount_paid column to timecard_approvals table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

// ── VIP scores ───────────────────────────────────────────────────────────────
//
// One row per VIP per run of scripts/score-vips.php, keyed by lowercased email
// like every other customer-level read in this codebase (there is no customer
// table).  computed_on is a 'YYYY-MM-DD' date in the display timezone, matching
// the run's local day rather than the UTC instant it happened to start.
//
// The four star flags are stored separately rather than only their total: the
// tiebreak that produced a customer's rank compares the star vector position by
// position, and that is not reconstructible from a count.  The eight figures
// behind them are stored for the same reason — orders get archived and
// backfilled, so re-deriving why somebody was a VIP in March from today's
// orders table will not always reproduce March's answer.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS vip_scores (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        computed_on   TEXT    NOT NULL,
        email_key     TEXT    NOT NULL,
        vip_rank      INTEGER NOT NULL,
        score         INTEGER NOT NULL,
        star_6m_spend INTEGER NOT NULL DEFAULT 0,
        star_6m_items INTEGER NOT NULL DEFAULT 0,
        star_at_spend INTEGER NOT NULL DEFAULT 0,
        star_at_items INTEGER NOT NULL DEFAULT 0,
        spend_6m      REAL    NOT NULL DEFAULT 0.0,
        items_6m      INTEGER NOT NULL DEFAULT 0,
        spend_at      REAL    NOT NULL DEFAULT 0.0,
        items_at      INTEGER NOT NULL DEFAULT 0,
        created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
        UNIQUE (computed_on, email_key)
    );
SQL);

// ── Add discount_codes to orders ──────────────────────────────────────────────
//
// Discount codes arrive inside raw_data, where no query can filter on them.
// Stored uppercased, comma-joined and comma-wrapped (',VIP10,NEWCUSTOMER5,') so
// LIKE '%,VIP10,%' matches a whole code — a bare '%VIP10%' would also match a
// future VIP100.  Empty string means the order carried no code.

try {
    $pdo->exec("ALTER TABLE orders ADD COLUMN discount_codes TEXT NOT NULL DEFAULT ''");
    echo "Added discount_codes column to orders table.\n";
} catch (\PDOException $e) {
    // Column already exists — nothing to do.
}

// ── Disputes ─────────────────────────────────────────────────────────────────
//
// One row per Shopify Payments dispute, an inquiry or a chargeback, written by
// the disputes webhook and by scripts/sync-disputes.php from the same Dispute
// resource.  initiated_at and evidence_due_by are converted to UTC on the way
// in, unlike the two shopify_created_at columns.
//
// alerted_state is the 'type:status' the last alert email reported, and
// alerted_at is when that email went.  app/disputes.php compares them with the
// row to decide whether another email is owed, so a failed send needs no
// queue: the row still reads as owed.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS disputes (
        id                 INTEGER PRIMARY KEY AUTOINCREMENT,
        shopify_dispute_id TEXT    NOT NULL UNIQUE,
        shopify_order_id   TEXT,
        type               TEXT    NOT NULL,
        status             TEXT    NOT NULL,
        reason             TEXT,
        amount             REAL    NOT NULL DEFAULT 0.0,
        currency           TEXT    NOT NULL DEFAULT 'USD',
        initiated_at       TEXT,
        evidence_due_by    TEXT,
        raw_data           TEXT    NOT NULL,
        alerted_state      TEXT,
        alerted_at         TEXT,
        created_at         TEXT    NOT NULL DEFAULT (datetime('now'))
    );
SQL);

// ── Drop unavailability ──────────────────────────────────────────────────────
//
// 1.32.0's Availability page was replaced by the schedule below before anyone
// used it, so its table goes with it.

$hadUnavailability = (bool) $pdo->query(
    "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'unavailability'"
)->fetchColumn();
if ($hadUnavailability) {
    $pdo->exec('DROP TABLE unavailability');
    echo "Dropped unavailability table.\n";
}

// ── Schedule ─────────────────────────────────────────────────────────────────
//
// schedule_shifts is each person's regular week, managed on /schedule.php: at
// most one shift per weekday, weekday as PHP 'w' (0 is Sunday).
//
// schedule_changes holds the exceptions, one per regular day that was changed,
// keyed by that day's date.  new_date NULL means the day is off; otherwise the
// shift is worked on new_date.  start_time and end_time are NULL to keep the
// regular times, which is how an employee's move keeps the hours, and so a
// later change to the regular times reaches a moved day too.  A change whose
// weekday is no longer in the regular week is ignored rather than deleted.
//
// Dates and times are local wall-clock text in the display timezone rather
// than UTC instants: a 9 o'clock shift has to stay 9 o'clock across a DST
// change, which a stored UTC time would not.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS schedule_shifts (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        weekday    INTEGER NOT NULL,
        start_time TEXT    NOT NULL,
        end_time   TEXT    NOT NULL,
        updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
        updated_at TEXT    NOT NULL DEFAULT (datetime('now')),
        UNIQUE (user_id, weekday)
    );

    CREATE TABLE IF NOT EXISTS schedule_changes (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        shift_date TEXT    NOT NULL,
        new_date   TEXT,
        start_time TEXT,
        end_time   TEXT,
        changed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
        changed_at TEXT    NOT NULL DEFAULT (datetime('now')),
        UNIQUE (user_id, shift_date)
    );

    CREATE INDEX IF NOT EXISTS idx_schedule_changes_new_date ON schedule_changes(user_id, new_date);
SQL);

// ── Product photo standard ───────────────────────────────────────────────────
//
// What /photos.php has done to a product, at most one row each.  A product
// with no row has its status derived from its stored photos alone.
//
// state 'standard' records the photos the page left in Shopify: photo1 is the
// composite it made (made_composite = 1) or the photo the operator accepted,
// photo3 what followed the shared samples file then, NULL when nothing did.
// Both are MediaImage ids, which is what the Admin API's media calls return
// and what every stored image resolves to.  The row is the barrier against a
// second composite while raw_data still shows the photos from before it.
//
// state 'skipped' is the operator's, with her reason, until she unskips.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS product_photo_standards (
        product_id      INTEGER PRIMARY KEY REFERENCES products(id) ON DELETE CASCADE,
        state           TEXT    NOT NULL CHECK (state IN ('standard', 'skipped')),
        photo1_media_id INTEGER,
        photo3_media_id INTEGER,
        made_composite  INTEGER NOT NULL DEFAULT 0,
        skip_reason     TEXT,
        updated_by      INTEGER REFERENCES users(id) ON DELETE SET NULL,
        updated_at      TEXT    NOT NULL DEFAULT (datetime('now'))
    );
SQL);

// ── Stalled shipment steps ───────────────────────────────────────────────────
//
// The steps the operator has taken to chase a stalled package, ticked on the
// Stalled Shipments report: one row per step taken, deleted when she unticks
// it.  Keyed by tracking number rather than fulfillment because two orders
// shipped in one box carry the same number, and a step taken is the package's.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS shipment_steps (
        tracking_number TEXT    NOT NULL,
        step            TEXT    NOT NULL CHECK (step IN ('service_request', 'missing_mail', 'claim_made')),
        done_by         INTEGER REFERENCES users(id) ON DELETE SET NULL,
        done_at         TEXT    NOT NULL DEFAULT (datetime('now')),
        PRIMARY KEY (tracking_number, step)
    );
SQL);

// ── Shippo labels ────────────────────────────────────────────────────────────
//
// What scripts/fulfill-shippo-labels.php made of each label bought in Shippo,
// keyed on Shippo's id for the purchase.  An outcome of 'fulfilled' or
// 'already_fulfilled' is final; any other is looked at again on every run while
// the label is recent.  reported_outcome is the one the last email was about,
// so a label is emailed about again only when its outcome changes.
//
// This is not what prevents a second fulfillment.  The script asks Shopify
// every time, because a request that timed out may still have gone through.
//
// shippo_run_health is one row: the last run in which Shippo and Shopify both
// answered, and when the email about there not being one went out.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS shippo_labels (
        transaction_id   TEXT PRIMARY KEY,
        order_name       TEXT,
        tracking_number  TEXT NOT NULL,
        outcome          TEXT NOT NULL,
        outcome_at       TEXT NOT NULL DEFAULT (datetime('now')),
        reported_outcome TEXT
    );

    CREATE TABLE IF NOT EXISTS shippo_run_health (
        id                 INTEGER PRIMARY KEY CHECK (id = 1),
        last_clean_at      TEXT NOT NULL,
        failure_emailed_at TEXT
    );
SQL);

// ── Shippo webhook labels ────────────────────────────────────────────────────
//
// Labels as public/webhooks/shippo.php was sent them, for the script above to
// read while there is no SHIPPO_API_KEY.  label is the JSON it reads, less the
// fields it does not.
//
// Both times are UTC with milliseconds, 'YYYY-MM-DD HH:MM:SS.mmm', unlike every
// other timestamp here: a label can be queued and paid for inside one second,
// and object_updated is what says which came last.

$pdo->exec(<<<'SQL'
    CREATE TABLE IF NOT EXISTS shippo_webhook_labels (
        transaction_id TEXT PRIMARY KEY,
        object_created TEXT NOT NULL,
        object_updated TEXT NOT NULL,
        label          TEXT NOT NULL
    );
SQL);

echo "Migration complete.\n";
