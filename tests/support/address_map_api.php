<?php
declare(strict_types=1);
require __DIR__.'/tender_portal_bootstrap.php';
use App\Services\AddressMapService;
use App\Services\PostalMapService;
$input=json_decode(stream_get_contents(STDIN),true);$service=new AddressMapService();
if($argv[1]==='prepare'){
 $rows=$input['source']==='customer'?[$service->row(['label'=>'Kunde · Hauptadresse','zip'=>'1010','city'=>'Wien','country_code'=>'AT'],1,'')]:$service->parse($input['list'],$input['country']);
 echo json_encode(['rows'=>$rows,'source'=>$input['source']==='customer'?\App\Services\AddressMapSnapshotService::sourceTable($rows):['text'=>$input['list'],'default_country'=>$input['country']]]);exit;
}
$dir=sys_get_temp_dir().'/map-browser-'.bin2hex(random_bytes(6));mkdir($dir);
file_put_contents($dir.'/AT.txt',"AT\t1010\tWien\t\t\t\t\t\t\t48.2085\t16.3721\t1\n");
file_put_contents($dir.'/DE.txt',"DE\t80331\tMünchen\t\t\t\t\t\t\t48.137\t11.575\t4\n");
try{echo json_encode(['rows'=>(new PostalMapService($dir))->locate($input['country'],json_decode($input['rows'],true))]);}
finally{unlink($dir.'/AT.txt');unlink($dir.'/DE.txt');rmdir($dir);}
