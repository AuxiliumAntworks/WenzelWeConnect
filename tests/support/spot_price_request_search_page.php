<?php
declare(strict_types=1);
parse_str($argv[1] ?? '', $params);
ob_start(); $argv[1] = '/system/settings/ai'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
require __DIR__.'/spot_price_request_search_fixture.php';
$pdo = spotSearchFixture();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$offerId = (int)($params['offer_id'] ?? 331);
$data = (new App\Services\SpotPriceRequestSearchService())->load($pdo, $offerId, (string)($params['scope'] ?? 'company'));
echo (new App\Views\ViewRenderer())->render('offers/price-request-search', $data + [
    'offerId' => $offerId, 'blockInstanceId' => 4850, 'popup' => 1, 'query' => (string)($params['q'] ?? ''),
]);
page_end();
