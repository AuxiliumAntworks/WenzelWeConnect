<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
use App\Services\ShippingnetViesService;
$row=['line'=>2,'status'=>'manual','data'=>['_uid'=>'ATU12345678','AddressCountryID'=>'AT']];
$calls=0;
$http=static function($method,$url,$headers,$body,$timeout)use(&$calls):array {
    ++$calls;
    mailCheck(str_contains($body,'<urn:vatNumber>U12345678</urn:vatNumber>'),'Checks import UID');
    return ['ok'=>true,'http_code'=>200,'body'=>'<checkVatResponse><valid>true</valid><name>Registry &amp; Co</name><address>Street 1</address></checkVatResponse>'];
};
$result=ShippingnetViesService::checkRow($row,$http);
mailSame(true,$result['valid'],'Valid registry result');mailSame('Registry & Co',$result['name'],'Registry company available');
mailCheck(!empty($result['checked_at']),'Check time present');
foreach ([''=>'Keine UID','CH123'=>'keine VIES'] as $uid=>$message) {
    $other=$row;$other['data']['_uid']=$uid;
    mailCheck(str_contains(ShippingnetViesService::checkRow($other,$http)['message'],$message),'Empty/unsupported UID explicit');
}
mailSame(1,$calls,'Unavailable UIDs never call VIES');
mailThrows(fn()=>ShippingnetViesService::checkRow(array_replace($row,['status'=>'excluded']),$http),'nur für zuordenbare');
mailSame(true,ShippingnetViesService::checkRow(array_replace($row,['status'=>'error']),static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<valid>true</valid><name>X</name>'])['ok'],'Faulty rows can be checked read-only');
mailThrows(fn()=>ShippingnetViesService::checkRow(['line'=>2,'status'=>'error','data'=>[]],$http),'mit Daten');
$failed=ShippingnetViesService::checkRow($row,static fn()=>['ok'=>false,'http_code'=>503]);
mailSame(false,$failed['ok'],'Outage is not invalid UID');
$invalid=ShippingnetViesService::checkRow($row,static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<valid>false</valid>']);
mailSame(true,$invalid['ok'],'Invalid UID is completed check');mailSame(false,$invalid['valid'],'Invalid UID explicit');
$pdo=shippingnetAddressFixture();
$pdo->prepare('INSERT INTO shippingnet_address_runs(id,result_json) VALUES(?,?)')->execute([1,json_encode(['rows'=>[$row]])]);
$pdo->exec('PRAGMA query_only=ON');
$service=new ShippingnetViesService($pdo);
mailSame(true,$service->check(['run_id'=>1,'line'=>2,'uid'=>'DE999'],$http)['valid'],'Server-owned UID used, read-only');
mailThrows(fn()=>$service->check(['run_id'=>1,'line'=>3],$http),'nicht gefunden');
mailThrows(fn()=>$service->check(['run_id'=>1,'job_id'=>'fake','line'=>2],$http),'Eindeutiger');
$formatted=ShippingnetViesService::checkRow(array_replace($row,['status'=>'matched']),static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<valid>true</valid><address>Auer-Welsbach-Gasse 36 AT-8055 Graz</address>']);
mailSame("Auer-Welsbach-Gasse 36\n8055 Graz,\nÖsterreich",$formatted['address_display'],'Live registry address formatted');
mailSame('AT',$formatted['address_fields']['country_code'],'Detected country available as a table field');
$romanian='MUN. CRAIOVA 200010 Straße MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8';
$ro=ShippingnetViesService::checkRow(['status'=>'manual','data'=>['_uid'=>'RO31306604','AddressCountryID'=>'RO']],static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<valid>true</valid><name>OSVAR ALIMENT SRL</name><address>'.$romanian.'</address>']);
mailSame('OSVAR ALIMENT SRL',$ro['name'],'Registry legal name preserved');
mailSame($romanian,$ro['address'],'Original registry response preserved');
mailSame('',$ro['address_format_error'],'RO UID supplies country for address parsing');
mailSame('Craiova',$ro['address_fields']['city'],'Live registry returns structured Romanian city');
mailSame('200010',$ro['address_fields']['zip'],'Live registry returns Romanian postcode');
mailSame('MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8'."\n200010 Craiova,\nRumänien",$ro['address_display'],'Live registry formats full Romanian address');
echo "shippingnet VIES tests passed\n";
