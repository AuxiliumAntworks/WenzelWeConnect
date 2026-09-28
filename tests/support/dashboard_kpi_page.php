<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';

function page_start(string $title, string $subtitle): void {
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css">';
    echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/responsive-admin.js"></script><body><main class="uk-container w-container">';
}
function page_end(): void { echo '</main></body></html>'; }

$title = 'Dashboard';
$scope = ['mode' => 'contact', 'label' => 'Verkauf'];
$greetingData = ['now' => new DateTimeImmutable('2026-09-28'), 'scopeLabel' => 'Verkauf', 'greeting' => 'Guten Morgen!', 'quoteText' => 'Persönliche Übersicht'];
$ready = true;
$stats = ['my_offers' => 1234, 'open_offers' => 123, 'sent_offers' => 456, 'accepted_offers' => 321, 'my_customers' => 78];
$offers = $customers = $fuelPriceData = $usdEurRateData = [];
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
