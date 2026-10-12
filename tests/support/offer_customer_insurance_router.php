<?php
declare(strict_types=1);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($path) && is_file(dirname(__DIR__, 2).'/public'.$path)) { return false; }
if ($path === '/preview') { require __DIR__.'/offer_customer_insurance_page.php'; return; }
if ($path === '/customer') { require __DIR__.'/customer_form_sections_page.php'; return; }
http_response_code(404);
