<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixAiGrid as Grid,FreightMatrixAiValidation as Validation,FreightMatrixAiService as AI,AiRequestLogService as Log};
function flexibleCheck(bool $ok,string $why):void{if(!$ok)throw new LogicException($why);}
$table=[['Synthetische Palettenmatrix','','','','','',''],['Europalette','','','','','',''],['','Zone 1','Zone 2','Zone 3','Zone 4','Zone 5','Zone 6'],['120x80x200 cm','','','','','',''],['600 kg','74-75','23-28','10-15','38-39','60-64','65-69'],['','80-85','70-73','20-22','41-42','99',''],['','','86-87','30-37','54-57','',''],['','','90-94','40','','',''],['','','','43-53','','',''],['','','','88-89','','',''],['','','','95-98','','','']];
for($t=1;$t<=10;$t++){$row=[$t.' Euro Pal.'];for($z=1;$z<=6;$z++)$row[]='€ '.number_format(30+$t*12+$z+0.37,2,',','');$table[]=$row;}
$source=implode("\n",array_map(static fn($r)=>implode("\t",$r),$table));
$c=static fn($r,$col)=>['r'=>$r,'c'=>$col,'t'=>$table[$r-1][$col-1]];
$d=['status'=>'ok','abort_reasons'=>[],'orientation'=>'zones_as_columns','matrix_type'=>'pallet_quantity','source_price_meaning'=>'unclear','price_unit'=>'absolute','currency'=>'EUR','table_range'=>['first_row'=>1,'last_row'=>21,'first_col'=>1,'last_col'=>7],'zones'=>[],'tiers'=>[],'prices'=>[],'unassigned_numeric_cells'=>[],'notes'=>[]];
for($z=1;$z<=6;$z++){$geo=[];for($r=5;$r<=11;$r++)if($table[$r-1][$z]!=='')$geo[]=$c($r,$z+1);$d['zones'][]=['zone_number'=>$z,'zone_number_source'=>'source','header_cell'=>$c(3,$z+1),'geography'=>'postal','geo_cells'=>$geo,'special'=>null];}
for($t=1;$t<=10;$t++){$d['tiers'][]=['tier_index'=>$t,'kind'=>'quantity','label_cell'=>$c(11+$t,1),'quantity'=>$t,'weight_from_kg'=>null,'weight_to_kg'=>null,'loading_meter'=>null];for($z=1;$z<=6;$z++)$d['prices'][]=['tier_index'=>$t,'zone_number'=>$z,'cell'=>$c(11+$t,$z+1),'state'=>'price','value'=>30+$t*12+$z+0.37,'ambiguous_number'=>false];}
foreach([4,5] as $r)$d['notes'][]=['kind'=>'dimension','cell'=>$c($r,1),'text'=>$c($r,1)['t']];
foreach(['FP','VP'] as $basis){$v=(new Validation(new Grid($source)))->validate($d,$basis);flexibleCheck(count($v['preview']['rows'])===10&&count($v['preview']['zone_numbers'])===6,'Missing tiers/zones');foreach($v['preview']['rows'] as $i=>$r)foreach($r['prices'] as $z=>$p)flexibleCheck($p===round((30+($i+1)*12+$z+0.37),2),'Wrong tariff');flexibleCheck(!str_contains($v['canonical'],'600')&&!str_contains($v['canonical'],'120x80'),'Colli metadata imported');}
foreach(['Zuschlag 600 kg','600','600 EUR','600 kg + 5 %'] as $badText){$s=str_replace('600 kg',$badText,$source);$bad=$d;$bad['notes'][1]['cell']['t']=$badText;try{(new Validation(new Grid($s)))->validate($bad,'FP');throw new LogicException('Numeric note bypass');}catch(RuntimeException){}}
$bad=$d;$bad['zones'][0]['geo_cells'][]=$bad['zones'][1]['geo_cells'][0];
try{(new Validation(new Grid($source)))->validate($bad,'FP');throw new LogicException('Cross-zone geography accepted');}catch(RuntimeException){}
// Correct the model's own invalid mapping once, while retaining the same immutable source/settings.
$calls=0;$logs=[];
$transport=static function($payload)use(&$calls,$bad,$d,$source){$calls++;if($calls===2){flexibleCheck(count($payload['input'])===2,'Missing correction context');$correction=json_decode($payload['input'][1]['content'],true);flexibleCheck(str_contains($correction['validation_error'],'Achse'),'Missing validation reason');flexibleCheck(json_decode($payload['input'][0]['content'],true)['grid']===(new Grid($source))->grid,'Source changed');}return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($calls===1?$bad:$d)]]]]];};
$log=new Log(static function($r)use(&$logs){$logs[]=$r;});$settings=['enabled'=>true,'api_key'=>'test','model'=>'synthetic'];
$result=(new AI($transport,$settings,$log))->extract($source,'FP');
flexibleCheck($calls===2&&count($logs)===2&&count($result['preview']['rows'])===10,'Correction failed');
$calls=0;$alwaysBad=static function()use(&$calls,$bad){$calls++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($bad)]]]]];};
try{(new AI($alwaysBad,$settings,$log))->extract($source,'FP');throw new LogicException('Repeated invalid answer accepted');}catch(RuntimeException){}
flexibleCheck($calls===2,'Unbounded retry');
$calls=0;$aborted=$d;$aborted['status']='abort';$aborted['abort_reasons']=['Unlesbar'];
$abort=static function()use(&$calls,$aborted){$calls++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($aborted)]]]]];};
try{(new AI($abort,$settings,$log))->extract($source,'FP');throw new LogicException('Abort accepted');}catch(RuntimeException){}
flexibleCheck($calls===2,'Semantic review exceeded bounded correction');
// A mistaken semantic abort can be corrected without changing the original source.
$calls=0;$review=static function()use(&$calls,$aborted,$d){$calls++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($calls===1?$aborted:$d)]]]]];};
$result=(new AI($review,$settings,$log))->extract($source,'FP');
flexibleCheck($calls===2&&count($result['preview']['rows'])===10,'Valid semantic reconsideration failed');
if(($argv[1]??'')==='fixtures'){
 file_put_contents(__DIR__.'/fixtures/freight_matrix_ai_multiline.json',json_encode([$source,$d,'FP'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
 $im=imagecreatetruecolor(1120,24*22);$green=imagecolorallocate($im,145,205,75);$black=imagecolorallocate($im,0,0,0);imagefill($im,0,0,$green);
 foreach($table as $ri=>$row){foreach($row as $ci=>$txt){$x=$ci===0?0:220+($ci-1)*150;$width=$ci===0?220:150;imagerectangle($im,$x,$ri*24,$x+$width,($ri+1)*24,$black);imagestring($im,5,$x+5,$ri*24+4,str_replace('€ ','EUR ',$txt),$black);}}
 imagepng($im,__DIR__.'/fixtures/freight_matrix_ai_multiline.png');
}
echo "Flexible matrix: 6 zones, 10 tiers, multiline postal areas, Euro Pal., ignored colli metadata, all 60 prices, bounded correction and safe rejection passed\n";
