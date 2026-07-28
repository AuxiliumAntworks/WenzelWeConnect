<?php
// CLI: php public/cron/monthly-vat-check/index.php --key=CRON_KEY
if (PHP_SAPI === 'cli') {
    $arg = (string)($argv[1] ?? '');
    $key = str_starts_with($arg, '--key=')
        ? substr($arg, 6)
        : (str_starts_with($arg, 'key=') ? substr($arg, 4) : $arg);
    $_GET['key'] = $_GET['key'] ?? $key;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/monthly-vat-check';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/monthly-vat-check'.($query !== '' ? '?'.$query : '');
}
require dirname(__DIR__, 2).'/index.php';
