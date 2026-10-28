<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) return false;
$argv[1] = $_GET['state'] ?? 'loading';
require __DIR__.'/offer_freight_loading_units_page.php';
