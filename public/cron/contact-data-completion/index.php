<?php

$_SERVER['REQUEST_URI'] = '/cron/contact-data-completion'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
$_GET = $_GET ?? [];

require dirname(__DIR__, 3) . '/index.php';
