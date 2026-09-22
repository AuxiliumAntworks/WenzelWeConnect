<?php
declare(strict_types=1);
require_once __DIR__.'/support/shippingnet_address_bootstrap.php';

use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressMatcher;
use App\Services\ShippingnetAddressRepository;
use App\Services\ShippingnetAddressSettings;

$pdo=shippingnetAddressFixture();
$snapshot=(new ShippingnetAddressRepository($pdo))->snapshot();
$config=ShippingnetAddressSettings::load($pdo);
$record=['line'=>2,'error'=>'','raw'=>'','data'=>array_replace(array_fill_keys(ShippingnetAddressCsv::HEADERS,''),[
    'ID'=>'ADDRESS-OLD','BusinessPartnerNumber'=>'OTHER','AddressName1'=>'Fehlend AG',
    'AddressCountryID'=>'AT','AddressPostalCode'=>'1010','AddressCity'=>'Wien','IsCustomer'=>'true','IsSubCarrier'=>'false',
])];
$plan=ShippingnetAddressMatcher::calculate([$record],$snapshot,$config);
mailSame(3,$plan['missing'][0]['customer_id'],'Missing number belongs to a company already present in WeConnect');
mailSame('MISSING',$plan['missing'][0]['source_customer_number'],'An identical name or address ID under another number does not prove presence of the mapped number');
mailSame('branch',$plan['rows'][0]['status'],'Same company under another number remains an explicit suggestion');
mailSame(null,$plan['rows'][0]['customer_id'],'No automatic merge by name');
foreach ([0,100] as $threshold) {
    $changed=ShippingnetAddressMatcher::calculate([$record],$snapshot,array_replace($config,['name_threshold'=>$threshold,'score_threshold'=>$threshold]));
    mailSame($plan['missing'],$changed['missing'],'Similarity thresholds do not affect source-number absence');
}
$returned=$record;
$returned['data']['BusinessPartnerNumber']='MISSING';
mailSame([],ShippingnetAddressMatcher::calculate([$returned],$snapshot,$config)['missing'],'Exact returning number removes missing result');
$returned['data']['AddressCountryID']='';
mailSame([],ShippingnetAddressMatcher::calculate([$returned],$snapshot,$config)['missing'],'Invalid address with readable exact number still proves presence');
$damaged=['line'=>3,'data'=>[],'error'=>'Malformed CSV','raw'=>''];
$deferred=ShippingnetAddressMatcher::calculate([$record,$damaged],$snapshot,$config);
mailCheck($deferred['missing_deferred'] && !$deferred['missing'],'Unreadable number defers absence detection');

$plan+=['filename'=>'export-<sample>.csv','simulation'=>true];
$plan['missing'][0]['source_customer_name']='<script>bad</script>';
$run=null;
$render=static function(array $plan,?array $run):string {
    ob_start();require dirname(__DIR__).'/app/Views/shippingnet-addresses/missing.php';return ob_get_clean();
};
$html=$render($plan,$run);
mailCheck(str_contains($html,'Kundennummer fehlt in dieser Importdatei.'),'Report identifies the source file as the location of absence');
mailCheck(str_contains($html,'nicht, dass das Unternehmen in WeConnect fehlt'),'Report explains that local company existence is separate');
mailCheck(str_contains($html,'/system/customers/show/?id=3'),'Report links the already mapped company');
mailCheck(str_contains($html,'export-&lt;sample&gt;.csv') && !str_contains($html,'<script>bad'),'Source labels are escaped');
mailCheck(!str_contains($html,'Hinweis quittieren'),'Simulation cannot acknowledge a persisted warning');
mailCheck(!str_contains($html,'Neu erkannt.') && !str_contains($html,date('Y-m-d H:i:s')),'No misleading new-company label or invented report time');
$plan['simulation']=false;$plan['missing'][0]['new_missing']=false;
$html=$render($plan,['id'=>7]);
mailCheck(str_contains($html,'früheren Abgleich bekannt.') && str_contains($html,'Hinweis quittieren'),'Existing persisted warning remains acknowledgeable');
$plan['missing']=[];
mailSame('',$render($plan,null),'No warning section without absent numbers');
echo "shippingnet address missing tests passed\n";
