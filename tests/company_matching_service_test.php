<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Services\CompanyMatchingService;

$service = new CompanyMatchingService();
$customers = [
    ['id'=>1,'main_customer_number'=>'K1001','name'=>'Müller Holz GmbH','legal_name'=>null,'uid_number'=>'ATU12345678','zip'=>'9020','city'=>'Klagenfurt','country_code'=>'AT','email'=>'office@mueller-holz.at','website'=>'https://mueller-holz.at'],
    ['id'=>2,'main_customer_number'=>'K2002','name'=>'Müller Holzhandel GmbH','legal_name'=>null,'uid_number'=>'ATU87654321','zip'=>'1010','city'=>'Wien','country_code'=>'AT','email'=>'','website'=>''],
];

$exactNumber = $service->match(['name'=>'Unbekannt','customer_number'=>'K1001'], $customers);
if ($exactNumber['status'] !== 'matched' || $exactNumber['customer_id'] !== 1 || $exactNumber['score'] !== 100) {
    throw new RuntimeException('Exakte Kundennummer wurde nicht sicher erkannt.');
}

$normalizedName = $service->match(['name'=>'Mueller Holz AG','zip'=>'9020','city'=>'Klagenfurt'], $customers);
if ($normalizedName['status'] !== 'matched' || $normalizedName['customer_id'] !== 1) {
    throw new RuntimeException('Normalisierter Firmenname mit Ortsdaten wurde nicht erkannt.');
}

$unknown = $service->match(['name'=>'Völlig anderes Unternehmen'], $customers);
if ($unknown['status'] !== 'unmatched' || $unknown['customer_id'] !== null) {
    throw new RuntimeException('Unbekanntes Unternehmen wurde fälschlich zugeordnet.');
}

echo "company matching service test passed\n";
