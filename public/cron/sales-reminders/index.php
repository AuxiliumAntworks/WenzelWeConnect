<?php
// Physical cron endpoint for hosting setups where /cron/sales-reminders
// is checked as a real path before the front controller rewrite runs.
// v463: Also support CLI cron calls such as:
// php public/cron/sales-reminders/index.php CRON_KEY
// php public/cron/sales-reminders/index.php key=CRON_KEY
if (PHP_SAPI === 'cli') {
    global $argv;
    $key = '';
    foreach (($argv ?? []) as $i => $arg) {
        if ($i === 0) { continue; }
        if (str_starts_with((string)$arg, 'key=')) { $key = substr((string)$arg, 4); break; }
        if (str_starts_with((string)$arg, '--key=')) { $key = substr((string)$arg, 6); break; }
        if ($key === '') { $key = (string)$arg; }
    }
    $_GET['key'] = $_GET['key'] ?? $key;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/sales-reminders?key=' . rawurlencode((string)($_GET['key'] ?? ''));
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    // Wenn dieser physische Pfad direkt per URL aufgerufen wird, normalisieren wir
    // die Request-URI auf die zentrale Router-Route. Querystring bleibt erhalten.
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/sales-reminders' . ($query !== '' ? ('?' . $query) : '');
}
require __DIR__ . '/../../../index.php';
