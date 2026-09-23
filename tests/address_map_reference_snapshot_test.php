<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\AddressMapSnapshotService as Snapshot;
$rows=[['line'=>1,'label'=>'Gespeicherter Standort','street'=>'Testweg 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2085,'lng'=>16.3721]];
$expected=Snapshot::normalize($rows);
$input=$rows;$input[0]+=['customer_address_id'=>99999,'address_id'=>88888,'customer_id'=>77777];
$captured=Snapshot::normalize($input);
portalCheck($captured===$expected,'Map snapshot unexpectedly retained or resolved injected live address IDs');
$stored=json_decode(json_encode(['version'=>2,'rows'=>$captured],JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
portalCheck(Snapshot::normalize($stored['rows'])===$expected,'Stored map coordinates/text changed on JSON roundtrip');
$source=Snapshot::sourceTable($stored['rows']);
portalCheck(str_contains($source['text'],'Testweg 1')&&!str_contains($source['text'],'99999'),'Source reconstruction uses live identity instead of saved text');
echo "Map address JSON: text/coordinate snapshot, no live address IDs, stable JSON roundtrip and source reconstruction passed.\n";
