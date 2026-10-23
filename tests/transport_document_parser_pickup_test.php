<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Services/TransportDocumentParser.php';

use App\Services\TransportDocumentParser;

$row=static fn(array $values): string=>implode('',array_map(static fn(string $value): string=>str_pad($value,40),$values));
$table=implode("\n",[
    'Belegnummer/Datum: DEMO-2 / 22.10.2026',
    $row(['Lieferantenadresse:','Lieferadresse:','Rechnungsadresse:']),
    $row(['Lieferant GmbH','Empfaenger GmbH','Invoice GmbH']),
    $row(['Testweg 1','Abteilung Bau','Rechnungsweg 3']),
    $row(['AT 8010 Graz','Testweg 2','AT 1010 Wien']),
    $row(['','DE 20095 Hamburg','']),
]);
$assert=static function (array $fields,string $company,string $street,string $zip,string $city,string $country): void {
    if ($fields['pickup_company']!==$company || $fields['pickup_street']!==$street || $fields['pickup_zip']!==$zip || $fields['pickup_city']!==$city || $fields['pickup_country']!==$country
        || $fields['delivery_company']!=='Empfaenger GmbH Abteilung Bau' || $fields['delivery_street']!=='Testweg 2' || $fields['delivery_zip']!=='20095' || $fields['delivery_city']!=='Hamburg' || $fields['delivery_country']!=='DE'
        || $fields['reference']!=='DEMO-2' || $fields['delivery_date']!=='2026-10-28') throw new RuntimeException('Adresszuordnung fehlgeschlagen: '.json_encode($fields,JSON_UNESCAPED_UNICODE));
};
$assert(TransportDocumentParser::parse($table."\n\nLiefertermin: 28.10.2026")['fields'],'Lieferant GmbH','Testweg 1','8010','Graz','AT');
$pickup="Abholadresse:\nLager GmbH\nDepot Nord\nAbholweg 50\nIT - 25028 Verolanuova";
$assert(TransportDocumentParser::parse($table."\n\n".$pickup."\n\nLiefertermin: 28.10.2026")['fields'],'Lager GmbH Depot Nord','Abholweg 50','25028','Verolanuova','IT');
$assert(TransportDocumentParser::parse($table."\n".$pickup."\n\nLiefertermin: 28.10.2026")['fields'],'Lager GmbH Depot Nord','Abholweg 50','25028','Verolanuova','IT');
$invalid=TransportDocumentParser::parse($table."\n\nAbholadresse:\nLager GmbH\nAbholweg 50\nohne Postleitzahl")['fields'];
if ($invalid['pickup_company']!=='') throw new RuntimeException('Ungültige explizite Abholadresse durch Lieferantenadresse ersetzt.');
$duplicate=TransportDocumentParser::parse($table."\n\n".$pickup."\n\n".$pickup)['fields'];
if ($duplicate['pickup_company']!=='') throw new RuntimeException('Mehrdeutige Abholadressen wurden übernommen.');
echo "Explizite Abholadresse und Bestandsadressierung geprüft.\n";
