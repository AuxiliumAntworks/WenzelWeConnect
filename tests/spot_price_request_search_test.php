<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/spot_price_request_search_fixture.php';

use App\Services\SpotPriceRequestSearchService;

function checkSearch(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$pdo = spotSearchFixture();
$service = new SpotPriceRequestSearchService();
$company = $service->load($pdo, 331);
checkSearch($company['scope'] === 'company' && $company['customerId'] === 1, 'Company scope is default');
checkSearch(array_column($company['options'], 'id') === [1,7,2], 'Direct and inherited customer match, direct customer takes precedence, cancelled and unassigned excluded');
checkSearch(count($company['options'][0]['dispatchers']) === 1, 'Price answers loaded for displayed request');
checkSearch(($company['options'][1]['dispatchers'] ?? []) === [], 'Answers remain request-scoped');
$all = $service->load($pdo, 331, 'all');
checkSearch(array_column($all['options'], 'id') === [1,7,6,4,3,2], 'All includes other and unassigned customers, retains ordering and cancellation filter');
checkSearch($service->load($pdo, 331, 'invalid')['scope'] === 'company', 'Unknown scope cannot widen default');
checkSearch($service->load($pdo, 335)['options'] === [], 'No company matches stays empty');
checkSearch($service->load($pdo, 334)['scope'] === 'all', 'Missing customer uses all scope');
try { $service->load($pdo, 999); throw new LogicException('Missing offer accepted'); }
catch (RuntimeException $e) { checkSearch($e->getMessage() === 'Angebot nicht gefunden.', 'Missing offer rejected'); }
for ($id=100; $id<205; $id++) {
    $pdo->exec("INSERT INTO spot_price_requests (id,customer_id,status_code,dispatcher_price) VALUES ($id,2,'submitted','999')");
}
checkSearch(count($service->load($pdo, 331, 'all')['options']) === 111, 'All search includes requests beyond the old 100-row cap');
checkSearch(array_column($service->load($pdo, 331)['options'], 'id') === [1,7,2], 'Other companies cannot displace company matches');
echo "spot price request search tests passed\n";
