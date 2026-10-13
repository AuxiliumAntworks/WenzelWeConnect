<?php
declare(strict_types=1);
spl_autoload_register(static function($class){if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
function destinationCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$source=file_get_contents(__DIR__.'/fixtures/freight_matrix_ibc_destinations.tsv');
$expected=[[495,585,695,785,875,965,1085,1145,1225,1285],[522.5,621.5,742.5,841.5,940.5,1039.5,1160.5,1237.5,1314.5,1369.5],[148.7,275.09,401.48,434.96,468.44,515.82,563.18,657.92,681.12,710.55],[181.74,336.23,490.70,531.62,572.54,630.44,688.34,804.12,832.48,868.45]];
$lines=explode("\n",trim($source));$flat=[];foreach($lines as $line)foreach(explode("\t",$line)as$cell)$flat[]=$cell;
$chat=implode("\n\n| &#x20;&#x20;&#x20; |\n| ------------------ |\n\n",array_map(static fn($s)=>'**'.preg_replace('/^(\d+) IBC$/','$1   IBC',$s).'**',$flat));
$markdown=implode("\n",array_map(static fn($l)=>'| **'.str_replace("\t",'** | **',$l).'** |',$lines));
$variants=[$source,str_replace("\t",';',$source),"\xEF\xBB\xBF".str_replace("\n","\r\n",$source),iconv('UTF-8','Windows-1252',$source),str_replace(' ',"\xc2\xa0",$source),$markdown,$chat,implode("\n",$flat),implode("\n",array_map(static fn($l)=>'"'.str_replace("\t",'";"',$l).'"',$lines))];
foreach($variants as $input)foreach(['VP',null] as $basis){
 $r=App\Services\FreightMatrixImportSelection::validate($input,$basis);
 destinationCheck($r['ok'],implode('; ',$r['errors']));
 destinationCheck($r['row_count']===10&&$r['price_count']===40,'Wrong dimensions.');
 destinationCheck(array_column($r['metadata']['destinations'],'label')===['CH-6030','CH-8953','AT-5020','SI-4273'],'Wrong destinations/order.');
 foreach($r['rows'] as $i=>$row){destinationCheck($row['pallet_count']===$i+1&&$row['label']===($i+1).' IBC','Quantity/label changed.');foreach($expected as $j=>$prices)destinationCheck((float)$row['prices'][$j+1]===(float)$prices[$i],'Shipment total altered or transposition wrong.');}
 destinationCheck(App\Services\FreightMatrixImportSelection::validate($r['raw'],$basis)===$r,'Repeat differs.');
}
foreach(['FP','PP','GW'] as $basis)destinationCheck(!App\Services\FreightMatrixImportSelection::validate($source,$basis)['ok'],'Wrong price basis accepted.');
foreach(['CH-8953'=>'CH-6030','2 IBC'=>'1 IBC','10 IBC'=>'0 IBC','€ 495,00'=>'bad','€ 585,00'=>'','€ 695,00'=>'€ -1,00'] as $from=>$to)destinationCheck(!App\Services\FreightMatrixImportSelection::validate(str_replace($from,$to,$source),'VP')['ok'],'Malformed source accepted: '.$from);
destinationCheck(!App\Services\FreightMatrixImportSelection::validate($source."SI-4273\t1",'VP')['ok'],'Extra partial row accepted.');
destinationCheck(!App\Services\FreightMatrixImportSelection::validate(implode("\n",array_slice($flat,0,-1)),'VP')['ok'],'Truncated flattened table accepted.');
$zero=App\Services\FreightMatrixImportSelection::validate(str_replace('€ 495,00','€ 0,00',$source),'VP');destinationCheck($zero['ok']&&$zero['rows'][0]['prices'][1]===0.0,'Zero lost.');
echo "IBC destinations: 40 exact shipment totals, 10 quantity rows/4 destination columns, TSV/CSV/Markdown/chat, repeated parsing and malformed input passed\n";
