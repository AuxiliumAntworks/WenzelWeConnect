<?php
// CLI: php public/cron/address0-bmd-import/index.php --key=CRON_KEY
if (PHP_SAPI === 'cli') {
    $arg = (string)($argv[1] ?? '');
    $key = str_starts_with($arg, '--key=')
        ? substr($arg, 6)
        : (str_starts_with($arg, 'key=') ? substr($arg, 4) : $arg);
    $_GET['key'] = $_GET['key'] ?? $key;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/address0-bmd-import';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/address0-bmd-import'.($query !== '' ? '?'.$query : '');
}
require dirname(__DIR__, 2).'/index.php';
