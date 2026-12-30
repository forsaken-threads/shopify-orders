<?php
declare(strict_types=1);

/**
 * Payroll by pay week and employee for one year.
 *
 * GET /api/payroll.php[?year=<YYYY>][&format=csv]
 *
 * Covers every pay week whose start date falls in the year (default: the
 * current one), the same year rule as /earnings-statement.php, that is either
 * approved or finished with hours on it.  An unfinished week appears only once
 * it is approved.  Each (employee, week) pair is in one status:
 *   paid        — amount is the recorded amount_paid, never recomputed.
 *   unpaid      — not marked paid.  estimate is what marking it paid would
 *                 record today, or null when no rate covers the week.
 *   open_shift  — not paid, with a shift nobody clocked out of.  Hours count
 *                 the closed shifts only, and there is no estimate.
 *   no_hours    — nothing worked, so nothing is owed.
 *   not_hourly  — the employee isn't paid hourly.  Hours only.
 * approved is a separate fact: false on a finished week nobody approved, which
 * can be in any status but paid, and can't be marked paid until it is approved.
 *
 * Totals keep paid, estimated and hours-only weeks apart, and unapproved weeks
 * apart from all of those; paid is the only one that is money which left the
 * books.
 *
 * format  'csv' streams one line per employee per week; anything else returns
 *         JSON {year, years, employees, weeks, totals, grand_total,
 *         unapproved, hidden}.  A week's cells line up with employees, null
 *         where that person has nothing to show.  unapproved lists
 *         {year, count} for finished, unapproved weeks in every year, not only
 *         the one asked for.
 *
 * POST /api/payroll.php
 *   Marks one approved week paid, or approves one finished week, exactly as
 *   /timecards.php does.
 *   Body: user_id=<int>&week=<YYYY-MM-DD> and either
 *         action=mark_paid&amount=<the estimate shown>, the default action, or
 *         action=approve&minutes=<the minutes shown>
 *   Header: X-CSRF-Token: <token>
 *   Returns {ok: true}, or {error} — 409 when the week can't be paid or
 *   approved, which includes its figure no longer being the one shown.  Marking
 *   paid can't be undone.
 *
 * Requires manage_timecards, with the hierarchy guard /timecards.php uses:
 * people who outrank the viewer are left out of everything, and hidden is true
 * when that changed the year's figures or the unapproved counts.
 */

$config = require __DIR__ . '/../../app/config.php';
require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/timeclock.php';
require_once __DIR__ . '/../../app/csv.php';

$me = requireApiPermission($config, 'manage_timecards');

$db     = getDb($config);
$tz     = new DateTimeZone((string) $config['display_timezone']);
$utc    = new DateTimeZone('UTC');
$nowUtc = new DateTimeImmutable('now', $utc);
$pws    = (string) $config['pay_week_start'];
// A pay week has finished once its start date is before this one.
$currentWeek = weekStartLocalDate($nowUtc, $tz, $pws);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $fail = function (int $status, string $message): never {
        http_response_code($status);
        echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    };

    if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        $fail(403, 'Your session expired.  Reload the page and try again.');
    }

    // Pages opened before approving was added here send no action, and mean this.
    $action = $_POST['action'] ?? 'mark_paid';
    if ($action !== 'mark_paid' && $action !== 'approve') {
        $fail(400, 'Unknown action.');
    }

    $week = $_POST['week'] ?? null;
    if (!is_string($week) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $week, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        $fail(400, 'Invalid week.');
    }
    $amount  = $_POST['amount']  ?? null;
    $minutes = $_POST['minutes'] ?? null;
    if ($action === 'mark_paid' && !is_numeric($amount)) {
        $fail(400, 'Invalid amount.');
    }
    if ($action === 'approve' && (!is_string($minutes) || !ctype_digit($minutes))) {
        $fail(400, 'Invalid hours.');
    }

    $stmt = $db->prepare("SELECT id, username, name, role, preferences FROM users WHERE id = ?");
    $stmt->execute([(int) ($_POST['user_id'] ?? 0)]);
    $target = $stmt->fetch() ?: null;
    // One answer for both, so it doesn't confirm that somebody out of reach exists.
    if ($target === null || roleRank((string) $target['role']) > userRoleRank($me)) {
        $fail(404, 'Employee not found.');
    }

    if ($action === 'approve') {
        if (snapToPayWeekStart($week, $tz, $pws) !== $week) {
            $fail(409, "Can't approve — {$week} isn't the start of a pay week.");
        }
        if ($week >= $currentWeek) {
            $fail(409, "Can't approve — that pay week isn't over yet.");
        }
        $error = approveWeek($db, $target, $week, (int) $me['id'], $tz, (int) $minutes);
    } else {
        $error = markWeekPaid($db, $target, $week, (int) $me['id'], $tz, (float) $amount);
    }
    if ($error !== null) {
        $fail(409, $error);
    }
    echo json_encode(['ok' => true]);
    exit;
}

$currentYear = $nowUtc->setTimezone($tz)->format('Y');
$year        = $_GET['year'] ?? $currentYear;
if (!is_string($year) || !preg_match('/^2\d{3}$/D', $year)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Invalid year.']);
    exit;
}

/** Totals over a set of cells.  Money is summed in cents so it adds up exactly. */
function payrollTotals(array $cells): array
{
    $t = [
        'paid'       => 0, 'paid_minutes'       => 0,
        'estimate'   => 0, 'estimate_minutes'   => 0, 'other_minutes'            => 0,
        'unapproved' => 0, 'unapproved_minutes' => 0, 'unapproved_other_minutes' => 0,
    ];
    foreach ($cells as $c) {
        if ($c === null) {
            continue;
        }
        if (!$c['approved']) {
            if ($c['estimate'] !== null) {
                $t['unapproved']         += (int) round($c['estimate'] * 100);
                $t['unapproved_minutes'] += $c['minutes'];
            } else {
                $t['unapproved_other_minutes'] += $c['minutes'];
            }
        } elseif ($c['status'] === 'paid') {
            $t['paid']         += (int) round($c['amount'] * 100);
            $t['paid_minutes'] += $c['minutes'];
        } elseif ($c['estimate'] !== null) {
            $t['estimate']         += (int) round($c['estimate'] * 100);
            $t['estimate_minutes'] += $c['minutes'];
        } else {
            $t['other_minutes'] += $c['minutes'];
        }
    }
    $t['paid']       /= 100;
    $t['estimate']   /= 100;
    $t['unapproved'] /= 100;
    return $t;
}

// is_active is deliberately not filtered on: a year's totals must not change
// when somebody leaves.
$approvals = $db->query(
    "SELECT a.user_id, a.week_start_date, a.paid_at, a.amount_paid,
            u.username, u.name, u.role, u.preferences
     FROM   timecard_approvals a
     JOIN   users u ON u.id = a.user_id"
)->fetchAll();

// Finished weeks with hours, or a shift still open, that have no approval row.
$approvedKeys = [];
foreach ($approvals as $a) {
    $approvedKeys[$a['user_id'] . ' ' . $a['week_start_date']] = true;
}
$unapproved = [];
$allPunches = $db->query(
    "SELECT p.user_id, p.clock_in, p.clock_out, u.username, u.name, u.role, u.preferences
     FROM   time_punches p
     JOIN   users u ON u.id = p.user_id"
);
foreach ($allPunches as $p) {
    $weekDate = weekStartDateFor((string) $p['clock_in'], $tz, $pws);
    $key      = $p['user_id'] . ' ' . $weekDate;
    if ($weekDate >= $currentWeek || isset($approvedKeys[$key])) {
        continue;
    }
    if ($p['clock_out'] !== null && totalMinutes([$p], $nowUtc) === 0) {
        continue;
    }
    $unapproved[$key] ??= ['week_start_date' => $weekDate, 'paid_at' => null, 'amount_paid' => null] + $p;
}

$punchStmt = $db->prepare(
    "SELECT clock_in, clock_out
     FROM   time_punches
     WHERE  user_id = ? AND clock_in >= ? AND clock_in < ?"
);

$years     = [$currentYear => true];
$employees = [];
$byWeek    = [];
$hidden    = false;
$unapprovedByYear = [];

foreach (array_merge($approvals, array_values($unapproved)) as $a) {
    $userId   = (int) $a['user_id'];
    $weekDate = (string) $a['week_start_date'];
    $weekYear = substr($weekDate, 0, 4);
    $inYear   = $weekYear === $year;
    $approved = isset($approvedKeys[$userId . ' ' . $weekDate]);

    if (roleRank((string) $a['role']) > userRoleRank($me)) {
        // The unapproved counts cover every year, so leaving one out of them
        // has to show whichever year was picked.
        $hidden = $hidden || $inYear || !$approved;
        continue;
    }
    $years[$weekYear] = true;
    if (!$approved) {
        $unapprovedByYear[$weekYear] = ($unapprovedByYear[$weekYear] ?? 0) + 1;
    }
    if (!$inYear) {
        continue;
    }

    // The same bounds, minutes, rate and rounding as markWeekPaid(), so an
    // estimate is the figure marking it paid will record.
    $startUtc = (new DateTimeImmutable($weekDate . ' 00:00:00', $tz))->setTimezone($utc);
    $punchStmt->execute([
        $userId,
        $startUtc->format('Y-m-d H:i:s'),
        $startUtc->modify('+7 days')->format('Y-m-d H:i:s'),
    ]);
    $punches = $punchStmt->fetchAll();
    $closed  = array_filter($punches, fn(array $p): bool => $p['clock_out'] !== null);
    $minutes = totalMinutes($closed, $nowUtc);
    $paid    = !empty($a['paid_at']);

    $status = match (true) {
        $paid                             => 'paid',
        count($closed) < count($punches) => 'open_shift',
        $minutes === 0                    => 'no_hours',
        !isUserPaidHourly($a)             => 'not_hourly',
        default                           => 'unpaid',
    };

    $rateRow = $status === 'paid' || $status === 'unpaid' ? effectiveRateFor($db, $userId, $weekDate) : null;
    $rate    = $rateRow !== null ? (float) $rateRow['hourly_rate'] : null;

    $employees[$userId] ??= [
        'id'   => $userId,
        'name' => trim((string) $a['name']) !== '' ? (string) $a['name'] : (string) $a['username'],
    ];
    $byWeek[$weekDate][$userId] = [
        'status'   => $status,
        'approved' => $approved,
        'minutes'  => $minutes,
        'rate'     => $rate,
        'amount'   => $paid ? (float) $a['amount_paid'] : null,
        'estimate' => $status === 'unpaid' && $rate !== null ? round($minutes / 60.0 * $rate, 2) : null,
        'paid_on'  => $paid
            ? (new DateTimeImmutable((string) $a['paid_at'], $utc))->setTimezone($tz)->format('Y-m-d')
            : null,
    ];
}

krsort($byWeek);
krsort($unapprovedByYear);
uasort($employees, fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);

// ── CSV download ─────────────────────────────────────────────────────────────
if (($_GET['format'] ?? '') === 'csv') {
    $statusLabel = [
        'paid'       => 'Paid',
        'unpaid'     => 'Not marked paid',
        'open_shift' => 'Open shift',
        'no_hours'   => 'No hours',
        'not_hourly' => 'Not paid hourly',
    ];
    $money = fn(?float $n): string => $n === null ? '' : number_format($n, 2, '.', '');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payroll-' . $year . '.csv"');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM so Excel renders accented names correctly.
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Week Start', 'Employee', 'Status', 'Hours', 'Rate', 'Paid Amount', 'Estimated Amount', 'Paid Date'], ',', '"', '');
    foreach ($byWeek as $weekDate => $cells) {
        foreach ($employees as $id => $e) {
            $c = $cells[$id] ?? null;
            if ($c === null) {
                continue;
            }
            fputcsv($out, [
                $weekDate,
                csvSafe($e['name']),
                match (true) {
                    $c['approved']             => $statusLabel[$c['status']],
                    $c['status'] === 'unpaid' => 'Not approved',
                    default                    => 'Not approved, ' . lcfirst($statusLabel[$c['status']]),
                },
                number_format($c['minutes'] / 60, 2, '.', ''),
                $money($c['rate']),
                $money($c['amount']),
                $money($c['estimate']),
                $c['paid_on'] ?? '',
            ], ',', '"', '');
        }
    }
    fclose($out);
    exit;
}

// ── JSON ─────────────────────────────────────────────────────────────────────
$weeks = [];
foreach ($byWeek as $weekDate => $cells) {
    $weeks[] = [
        'start' => $weekDate,
        'cells' => array_map(fn(int $id): ?array => $cells[$id] ?? null, array_keys($employees)),
        'total' => payrollTotals($cells),
    ];
}

$years = array_map('strval', array_keys($years));
rsort($years);

header('Content-Type: application/json');
echo json_encode([
    'year'        => $year,
    'years'       => $years,
    'employees'   => array_values($employees),
    'weeks'       => $weeks,
    'totals'      => array_map(fn(int $id): array => payrollTotals(array_column($byWeek, $id)), array_keys($employees)),
    'grand_total' => payrollTotals(array_merge(...array_values($byWeek))),
    'unapproved'  => array_map(
        fn(int|string $y, int $n): array => ['year' => (string) $y, 'count' => $n],
        array_keys($unapprovedByYear),
        $unapprovedByYear
    ),
    'hidden'      => $hidden,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
