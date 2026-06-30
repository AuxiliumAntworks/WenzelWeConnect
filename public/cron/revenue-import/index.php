<?php
// Automatischer Umsatzimport für Shipping.net und Translogica.
// CLI: php public/cron/revenue-import/index.php CRON_KEY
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
    $_SERVER['REQUEST_URI'] = '/cron/revenue-import?key=' . rawurlencode((string)($_GET['key'] ?? ''));
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/revenue-import' . ($query !== '' ? ('?' . $query) : '');
}
require __DIR__ . '/../../../index.php';
