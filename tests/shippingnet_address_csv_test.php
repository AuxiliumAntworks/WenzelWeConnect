<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressMatcher;

$file=tempnam(sys_get_temp_dir(),'sn-csv-format-');
try {
    // September export inserts VATID in position 3, ahead of all address fields.
    $headers=ShippingnetAddressCsv::HEADERS;array_splice($headers,2,0,['VATID']);$headers[]='UID';
    $stream=fopen($file,'wb');fputcsv($stream,$headers,';','"','');
    $uids=[['CHE-123.456.789','CHE123456789'],['ATU12345678',''],['"ATU12345678',''],['ATU123456789.',''],['CHE-123.456.789','CHE987654321']];
    foreach ($uids as $i=>[$vat,$alias]) {
        $row=array_replace(array_fill_keys($headers,''),['ID'=>'A'.$i,'BusinessPartnerNumber'=>'000'.$i,'VATID'=>$vat,'UID'=>$alias,'AddressName1'=>'Müller; "West" GmbH','AddressLine1'=>'  Äußere Straße 1  ','AddressCountryID'=>$i===1?'AT':'Schweiz','AddressPostalCode'=>$i===1?'AT-8000':'CH-8000','AddressCity'=>'ZÜRICH','IsCustomer'=>'false','IsSubCarrier'=>'true']);
        fputcsv($stream,array_values($row),';','"','');
    }
    fwrite($stream, "broken;row\n");
    fclose($stream);
    $records=iterator_to_array(ShippingnetAddressCsv::rows($file));
    mailSame('8000',$records[0]['data']['AddressPostalCode'],'Country prefix removed from imported postcode');
    mailSame('CH',$records[0]['data']['AddressCountryID'],'Country name normalized');
    mailSame('Zürich',$records[0]['data']['AddressCity'],'Uppercase city formatted');
    mailSame('CH-8000',$records[0]['csv_data']['AddressPostalCode'],'Original prefixed postcode preserved');
    mailSame('0000',$records[0]['data']['BusinessPartnerNumber'],'Leading zeros retained with inserted VATID column');
    mailSame('Müller; "West" GmbH',$records[0]['data']['AddressName1'],'Quoted semicolons, quotes and umlauts preserved');
    mailSame('CHE-123.456.789',$records[0]['data']['VATID'],'Original VATID retained in source report');
    mailSame('CHE123456789',$records[0]['data']['_uid'],'Swiss display format normalized');
    mailSame('',$records[0]['error'],'Equivalent UID aliases do not conflict');
    mailSame('ATU12345678',$records[1]['data']['_uid'],'Austrian UID column correctly mapped');
    mailSame('  Äußere Straße 1  ',$records[0]['csv_data']['AddressLine1'],'Original whitespace retained');
    mailSame('Äußere Straße 1',$records[0]['data']['AddressLine1'],'Import still trims values');
    mailSame(null,$records[5]['csv_data'],'Malformed columns never assigned to original fields');
    $csv=App\Services\ShippingnetAddressComparisonService::csvSource($records[0]);
    mailSame('CHE-123.456.789 · CHE123456789',$csv['uid_number'],'Original UID aliases remain visible');
    mailSame(null,App\Services\ShippingnetAddressComparisonService::csvSource(['data'=>$records[0]['data']]),'Legacy reports never fake original values');
    $plan=ShippingnetAddressMatcher::calculate($records,['customers'=>[],'addresses'=>[],'mappings'=>[]],['excluded_prefixes'=>[],'name_threshold'=>82,'score_threshold'=>80]);
    mailSame(['manual','manual','error','error','error','error'],array_column($plan['rows'],'status'),'Damaged values and conflicting aliases remain errors');
    mailSame($records[0]['csv_data'],$plan['rows'][0]['csv_data'],'Comparison source survives matching and report serialization');
    echo "shippingnet address CSV format tests passed\n";
} finally { unlink($file); }
