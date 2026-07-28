<?php
// Verarbeitet serialisiert einen MSSQL-Adressjob beziehungsweise einen kleinen Batch.
// CLI: php public/cron/mssql-address-jobs/index.php --key=CRON_KEY
if (PHP_SAPI === 'cli') {
    $arg = (string)($argv[1] ?? '');
    $key = str_starts_with($arg, '--key=')
        ? substr($arg, 6)
        : (str_starts_with($arg, 'key=') ? substr($arg, 4) : $arg);
    $_GET['key'] = $_GET['key'] ?? $key;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/mssql-address-jobs';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/mssql-address-jobs'.($query !== '' ? '?'.$query : '');
}
require dirname(__DIR__, 2).'/index.php';
