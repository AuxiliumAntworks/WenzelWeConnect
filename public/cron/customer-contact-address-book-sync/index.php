<?php
// Serielle Verarbeitung der Microsoft-Adressbuch-Queue. Aufruf per URL oder CLI.
if (PHP_SAPI === 'cli') {
    global $argv;
    $key = '';
    foreach (($argv ?? []) as $index => $argument) {
        if ($index === 0) {
            continue;
        }
        if (str_starts_with((string)$argument, 'key=')) {
            $key = substr((string)$argument, 4);
            break;
        }
        if (str_starts_with((string)$argument, '--key=')) {
            $key = substr((string)$argument, 6);
            break;
        }
        if ($key === '') {
            $key = (string)$argument;
        }
    }
    $_GET['key'] = $_GET['key'] ?? $key;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/cron/customer-contact-address-book-sync?key='.rawurlencode((string)($_GET['key'] ?? ''));
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
} else {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/cron/customer-contact-address-book-sync'.($query !== '' ? '?'.$query : '');
}
require __DIR__.'/../../../index.php';
