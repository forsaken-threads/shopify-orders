<?php
declare(strict_types=1);

/**
 * Read-only access to the uncompressed logs in logs/.
 *
 * GET /api/logs.php
 *   Lists them, most recently changed first:
 *   {logs: [{name, size, modified, readable}]}.  modified is ISO 8601 UTC.
 *   A log is a regular file, not a link, named *.log or *.log-YYYYMMDD, the
 *   form logrotate leaves uncompressed for a day.
 *
 * GET /api/logs.php?file=<name>[&before=<byte> | &after=<byte>]
 *   One page of that log: {name, size, start, end, text, past_end}.
 *   start and end are byte positions.  before=<start> gives the page before
 *   this one, after=<end> the page after it, after=0 the oldest page, and
 *   neither the newest.  Positions rather than page numbers, because logs grow
 *   while they are read.  A position beyond the end of the file means the log
 *   was rotated since: the newest page comes back, with past_end true.
 *
 * Requires the 'tools' permission (root).
 */

$config = require __DIR__ . '/../../app/config.php';
require_once __DIR__ . '/../../app/permissions.php';

requireApiPermission($config, 'tools');

header('Content-Type: application/json');

const LOG_PAGE_BYTES = 65536;

function logsFail(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['error' => $message]);
    exit;
}

/** @return array<string, array{name: string, size: int, modified: string, readable: bool}> */
function listLogs(string $dir): array
{
    $names = @scandir($dir);
    if ($names === false) {
        logsFail(500, 'The logs directory cannot be read.');
    }

    $logs = [];
    foreach ($names as $name) {
        $path = $dir . '/' . $name;
        if (!preg_match('/^.+\.log(-\d{8})?$/D', $name) || is_link($path) || !is_file($path)) {
            continue;
        }
        // logrotate can rename the file between the listing and here.
        $stat = @stat($path);
        if ($stat === false) {
            continue;
        }
        $logs[$name] = [
            'name'     => $name,
            'size'     => $stat['size'],
            'modified' => gmdate('Y-m-d\TH:i:s\Z', $stat['mtime']),
            'readable' => is_readable($path),
        ];
    }

    uasort($logs, fn(array $a, array $b): int =>
        [$b['modified'], $a['name']] <=> [$a['modified'], $b['name']]);

    return $logs;
}

/** @param resource $fh */
function readRange($fh, int $from, int $to): string
{
    return $to > $from ? (string) stream_get_contents($fh, $to - $from, $from) : '';
}

/** How many UTF-8 continuation bytes $bytes opens with, at most the 3 a character can have. */
function leadingContinuationBytes(string $bytes): int
{
    preg_match('/^[\x80-\xBF]{0,3}/', $bytes, $match);
    return strlen($match[0]);
}

/**
 * The page ending at $end, cut to start on a line.  A line too long for one
 * page is shown in pieces, or Older would stop moving when it reached one.
 *
 * @param resource $fh
 * @return array{int, string}  start position and text
 */
function pageBefore($fh, int $end): array
{
    $start = max(0, $end - LOG_PAGE_BYTES);
    if ($start === 0) {
        return [0, readRange($fh, 0, $end)];
    }

    // One byte early, so a page that already starts on a line keeps that line.
    $bytes   = readRange($fh, $start - 1, $end);
    $newline = strpos($bytes, "\n");
    $skip    = $newline !== false && $newline + 1 < strlen($bytes)
        ? $newline + 1
        : 1 + leadingContinuationBytes(substr($bytes, 1, 3));

    return [$start - 1 + $skip, substr($bytes, $skip)];
}

/**
 * The page starting at $start, cut to end on a line, as pageBefore() does.
 *
 * @param resource $fh
 * @return array{int, string}  end position and text
 */
function pageAfter($fh, int $start, int $size): array
{
    $end   = min($size, $start + LOG_PAGE_BYTES);
    $bytes = readRange($fh, $start, $end);
    if ($end < $size) {
        $newline = strrpos($bytes, "\n");
        if ($newline !== false) {
            $bytes = substr($bytes, 0, $newline + 1);
        } elseif (leadingContinuationBytes(readRange($fh, $end, $end + 1)) > 0) {
            // The cut fell inside a character: leave the whole of it to the next page.
            $bytes = (string) preg_replace('/[\xC0-\xFF][\x80-\xBF]{0,2}$/D', '', $bytes);
        }
    }

    return [$start + strlen($bytes), $bytes];
}

function positionParam(string $key): ?int
{
    $value = $_GET[$key] ?? null;
    if ($value === null) {
        return null;
    }
    if (!is_string($value) || !preg_match('/^\d{1,15}$/D', $value)) {
        logsFail(400, 'Invalid position.');
    }
    return (int) $value;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    logsFail(405, 'Method not allowed.');
}

$dir  = dirname(__DIR__, 2) . '/logs';
$logs = listLogs($dir);

// Log lines can hold any bytes, and json_encode() returns false on invalid UTF-8.
$jsonFlags = JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

if (!isset($_GET['file'])) {
    echo json_encode(['logs' => array_values($logs)], $jsonFlags);
    exit;
}

// The name is the browser's, so it only ever selects from the listing.
$log = is_string($_GET['file']) ? ($logs[$_GET['file']] ?? null) : null;
if ($log === null) {
    logsFail(404, 'That log is not there any more.  It may have been rotated.');
}

$before = positionParam('before');
$after  = positionParam('after');

$fh = @fopen($dir . '/' . $log['name'], 'rb');
if ($fh === false) {
    logsFail(500, 'Cent Notes does not have permission to read that log.');
}

// From the open file, which a rotation since the listing cannot swap.
$size    = fstat($fh)['size'];
$pastEnd = max($before ?? 0, $after ?? 0) > $size;

if ($after !== null && !$pastEnd && $after < $size) {
    $start        = $after;
    [$end, $text] = pageAfter($fh, $start, $size);
} else {
    $end            = $before !== null && !$pastEnd ? $before : $size;
    [$start, $text] = pageBefore($fh, $end);
}

echo json_encode([
    'name'     => $log['name'],
    'size'     => $size,
    'start'    => $start,
    'end'      => $end,
    'text'     => $text,
    'past_end' => $pastEnd,
], $jsonFlags);
