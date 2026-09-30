<?php
declare(strict_types=1);
$scenario = $argv[1] ?? 'standard';
ob_start(); $argv[1]='/system/offers/price-requests/show'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
require __DIR__.'/price_request_summary_data.php';
page_start('Preisanfrage Tagespreis');
echo (new App\Views\ViewRenderer())->render('offers/price-request-detail-summary', priceRequestSummaryData($scenario));
page_end();
