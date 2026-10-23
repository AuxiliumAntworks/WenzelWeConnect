<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (in_array($path, ['/preview','/system/offers/block-edit/'], true)) { require __DIR__.'/offer_additional_service_filter_page.php';return true; }
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) return false;
http_response_code(404); echo 'Not found';
