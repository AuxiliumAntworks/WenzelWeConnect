<?php
declare(strict_types=1);
// Synthetic CLI fixture only; never connect to an application database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require __DIR__.'/../../app/'.str_replace('\\','/',substr($class,4)).'.php';
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }


function page_start(string $title, string $subtitle): void {
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css">';
    echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/responsive-admin.js"></script><body class="wc-design-system"><main class="uk-container w-container">';
}
function csrf_token(): string { return 'synthetic-dashboard-csrf'; }
function page_end(): void {
    if (!in_array('no-pins', $GLOBALS['argv'] ?? [], true)) {
        $tenant = 1; $workspace = 'dashboard-test'; $version = 'test';
        require __DIR__.'/../../app/Views/workspace/shell.php';
    }
    echo '</main></body></html>';
}

$title = 'Dashboard';
$scope = ['mode' => 'contact', 'label' => 'Verkauf'];
$greetingData = ['now' => new DateTimeImmutable('2026-09-28'), 'scopeLabel' => 'Verkauf', 'greeting' => 'Guten Morgen!', 'quoteText' => 'Persönliche Übersicht'];
$ready = true;
$stats = ['my_offers' => 1234, 'open_offers' => 123, 'sent_offers' => 456, 'accepted_offers' => 321, 'my_customers' => 78];
$fuelPriceData = $usdEurRateData = [];
$offers = [['id'=>901, 'offer_number'=>'TEST26-00141', 'title'=>'Regression mit einem besonders langen synthetischen Angebotstitel', 'customer_name'=>'Muster Logistik GmbH', 'main_customer_number'=>'KTEST01', 'status_html'=>'<span class="uk-label w-badge-inactive">Entwurf</span>']];
$customers = [
 ['id'=>902,'name'=>'MUSTER BIKES EUROPE, S.L','main_customer_number'=>'KTEST02','city'=>'Musterstadt','offer_count'=>0],
 ['id'=>903,'name'=>'Synthetische Lackfabrik mit besonders langem Firmennamen GmbH & Co KG','main_customer_number'=>'KTEST03','city'=>'Graz','email'=>'kontakt.mit.langem.namen@beispiel.invalid','offer_count'=>1234],
 ['id'=>904,'name'=>str_repeat('Langname',12),'main_customer_number'=>'KTEST04','city'=>'Wien','phone'=>'+43 000 00 00','offer_count'=>1],
];
if (in_array('empty', $argv ?? [], true)) { $offers = $customers = []; }
if (!in_array('no-news', $argv ?? [], true)) { $newsData = ['canManage'=>false,'rows'=>[],'more'=>false]; }

$holidayRows = [
    ['holiday_date' => '2026-10-03', 'holiday_name' => 'Tag der Deutschen Einheit', 'country_codes' => 'DE'],
    ['holiday_date' => '2026-10-12', 'holiday_name' => 'Nationalfeiertag', 'country_codes' => 'ES'],
    ['holiday_date' => '2026-11-01', 'holiday_name' => 'Allerheiligen', 'country_codes' => 'AT, BE, DE, ES, FR, HR, IT, LU, PL, PT, SI, SK'],
];
$holidaysReady = $isSuperadmin = true;
$metrics = ['addresses', 'subaddresses', 'contacts', 'offers', 'price_requests', 'users', 'wenzel_contacts', 'revenue_records'];
$dataDashboard = ['counts' => array_fill_keys($metrics, 1234567), 'available' => array_fill_keys($metrics, true), 'generated_at' => '2026-09-28 09:00:00'];
$dataDashboard['available']['users'] = false;
$fuelPriceData = ['rows' => [], 'fetched_at' => '2026-09-28 09:00:00', 'is_stale' => true, 'error' => 'Test: Quelle nicht erreichbar'];
foreach (['28.09.2026', '21.09.2026', '14.09.2026', '07.09.2026', '31.08.2026', '24.08.2026'] as $date) {
    $fuelPriceData['rows'][] = ['date' => $date, 'diesel' => 1.567, 'eurosuper' => 1.654, 'super_plus' => 1.876, 'heating_oil_2000' => 1.234, 'heating_oil_station' => 1.345];
}
require __DIR__.'/../../app/Views/dashboard/index.php';
