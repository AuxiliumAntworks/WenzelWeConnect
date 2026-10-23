<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Services/TransportDocumentParser.php';

use App\Services\TransportDocumentParser;

$row=static fn(array $values): string=>implode('',array_map(static fn(string $value): string=>str_pad($value,40),$values));
$sample=static function (array $supplier,array $recipient) use ($row): string {
    $rows=[$row(['Lieferantenadresse:','Lieferadresse:','Rechnungsadresse:'])];
    $max=max(count($supplier),count($recipient));
    for ($i=0;$i<$max;$i++) $rows[]=$row([$supplier[$i]??'',$recipient[$i]??'','Invoice GmbH']);
    return "Belegnummer/Datum: DEMO-1 / 22.10.2026\n".implode("\n",$rows)."\n\nLiefertermin: 28.10.2026";
};
$baseSupplier=['Lieferant GmbH','Testweg 1','AT 8010 Graz'];
$baseRecipient=['Empfaenger GmbH','Testweg 2','DE 20095 Hamburg'];
$cases=[
    [$baseSupplier,$baseRecipient,'Lieferant GmbH','Empfaenger GmbH'],
    [['Lieferant GmbH','Division Nord','Testweg 1','AT 8010 Graz'],$baseRecipient,'Lieferant GmbH Division Nord','Empfaenger GmbH'],
    [$baseSupplier,['Empfaenger GmbH','Lager Ost','Testweg 2','DE 20095 Hamburg'],'Lieferant GmbH','Empfaenger GmbH Lager Ost'],
    [['Lieferant GmbH','Division Nord','Testweg 1','AT 8010 Graz'],['Empfaenger GmbH','Lager Ost','Testweg 2','DE 20095 Hamburg'],'Lieferant GmbH Division Nord','Empfaenger GmbH Lager Ost'],
];
foreach ($cases as $index=>[$supplier,$recipient,$expectedSupplier,$expectedRecipient]) {
    $result=TransportDocumentParser::parse($sample($supplier,$recipient));
    $fields=$result['fields'];
    if ($fields['pickup_company']!==$expectedSupplier || $fields['delivery_company']!==$expectedRecipient || $fields['pickup_street']!=='Testweg 1' || $fields['delivery_street']!=='Testweg 2' || $fields['pickup_country']!=='AT' || $fields['delivery_country']!=='DE' || $fields['reference']!=='DEMO-1' || $fields['delivery_date']!=='2026-10-28') {
        throw new RuntimeException('Adressauslesung Fall '.$index.' fehlgeschlagen: '.json_encode($fields,JSON_UNESCAPED_UNICODE));
    }
}
$malformed=TransportDocumentParser::parse($sample(
    ['Lieferant GmbH','Division Nord','Testweg 1','ohne Postleitzahl'],
    $baseRecipient
));
if ($malformed['fields']['pickup_company']!=='' || $malformed['fields']['delivery_company']!=='Empfaenger GmbH') {
    throw new RuntimeException('Uneindeutige Zusatzzeile wurde als Adresse übernommen.');
}
echo "Drei- und vierzeilige Adressen erkannt.\n";
