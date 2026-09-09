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
        $row=array_replace(array_fill_keys($headers,''),['ID'=>'A'.$i,'BusinessPartnerNumber'=>'000'.$i,'VATID'=>$vat,'UID'=>$alias,'AddressName1'=>'Müller; "West" GmbH','AddressLine1'=>'Äußere Straße 1','AddressCountryID'=>$i===1?'AT':'CH','AddressPostalCode'=>'8000','AddressCity'=>'Zürich','IsCustomer'=>'false','IsSubCarrier'=>'true']);
        fputcsv($stream,array_values($row),';','"','');
    }
    fclose($stream);
    $records=iterator_to_array(ShippingnetAddressCsv::rows($file));
    mailSame('0000',$records[0]['data']['BusinessPartnerNumber'],'Leading zeros retained with inserted VATID column');
    mailSame('Müller; "West" GmbH',$records[0]['data']['AddressName1'],'Quoted semicolons, quotes and umlauts preserved');
    mailSame('CHE-123.456.789',$records[0]['data']['VATID'],'Original VATID retained in source report');
    mailSame('CHE123456789',$records[0]['data']['_uid'],'Swiss display format normalized');
    mailSame('',$records[0]['error'],'Equivalent UID aliases do not conflict');
    mailSame('ATU12345678',$records[1]['data']['_uid'],'Austrian UID column correctly mapped');
    $plan=ShippingnetAddressMatcher::calculate($records,['customers'=>[],'addresses'=>[],'mappings'=>[]],['excluded_prefixes'=>[],'name_threshold'=>82,'score_threshold'=>80]);
    mailSame(['manual','manual','error','error','error'],array_column($plan['rows'],'status'),'Damaged values and conflicting aliases remain errors');
    echo "shippingnet address CSV format tests passed\n";
} finally { unlink($file); }
