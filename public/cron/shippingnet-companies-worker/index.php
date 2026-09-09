<?php
// Shipping.net-Queue-Worker: ein Auftrag pro CLI-Aufruf.
// Direkter CLI-Aufruf: php index.php --key=SYSTEM_CRON_KEY
if (PHP_SAPI === 'cli') {
    global $argv;
    $key = '';
    foreach (($argv ?? []) as $i => $arg) {
        if ($i === 0 || $arg === '--dry-run') { continue; }
        if (str_starts_with((string)$arg, 'key=')) { $key = substr((string)$arg, 4); break; }
        if (str_starts_with((string)$arg, '--key=')) { $key = substr((string)$arg, 6); break; }
        if ($key === '') { $key = (string)$arg; }
    }
    $_GET['key'] = $_GET['key'] ?? $key;
    if (in_array('--dry-run', $argv ?? [], true)) $_GET['dry_run'] = '1';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/shippingnet-companies-worker';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/shippingnet-companies-worker' . ($query !== '' ? ('?' . $query) : '');
}
require __DIR__ . '/../../../index.php';
