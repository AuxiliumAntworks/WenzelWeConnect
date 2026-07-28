<?php

// Direkter Plesk-/CLI-Aufruf:
// php public/cron/contact-data-completion/index.php --key=CRON_KEY
if (PHP_SAPI === 'cli') {
    global $argv;
    $key = '';
    foreach (($argv ?? []) as $index => $argument) {
        if ($index === 0) {
            continue;
        }
        if (str_starts_with((string)$argument, '--key=')) {
            $key = substr((string)$argument, 6);
            break;
        }
        if (str_starts_with((string)$argument, 'key=')) {
            $key = substr((string)$argument, 4);
            break;
        }
        if ($key === '') {
            $key = (string)$argument;
        }
    }
    $_GET['key'] = $_GET['key'] ?? $key;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/contact-data-completion';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $_SERVER['REQUEST_URI'] = '/cron/contact-data-completion'
        . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
}
$_GET = $_GET ?? [];

require dirname(__DIR__, 3) . '/index.php';
