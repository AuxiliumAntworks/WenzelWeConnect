<?php
declare(strict_types=1);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$methods = [
    '/system/offers/statistik'=>'index', '/system/offers/statistik/angebote'=>'offers',
    '/system/offers/statistik/kunden.xlsx'=>'exportCustomers', '/system/offers/statistik/angebote.xlsx'=>'exportOffers',
];
if (!isset($methods[$path])) {
    if (str_starts_with((string)$path, '/assets/') || str_starts_with((string)$path, '/vendor/')) { return false; }
    http_response_code(404); exit;
}
require __DIR__.'/offer_type_statistics_bootstrap.php';
$pdo->exec('PRAGMA query_only=OFF');
$insert=$pdo->prepare("INSERT INTO offers(id,customer_id,created_by,status,offer_date,offer_number,title) VALUES(?,1,1,'draft','2026-02-01',?,'Testangebot')");
for ($i=400;$i<455;++$i) { $insert->execute([$i,'TEST-'.$i]); }
$pdo->exec('PRAGMA query_only=ON');
if (isset($_GET['_deny'])) { App\Auth\Auth::$allowed=['offers.view']; }
try { echo (new App\Http\Controller\OfferTypeStatisticsController())->{$methods[$path]}(); }
catch (RuntimeException $error) { if ($error->getCode()!==403) { throw $error; } http_response_code(403);echo 'Forbidden'; }
