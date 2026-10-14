<?php
declare(strict_types=1);
require_once __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixAiGrid as Grid,FreightMatrixAiValidation as Validation,FreightMatrixAiService as AI,AiRequestLogService as Log,FreightMatrixImportSelection as Parser};
function aiCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
function aiFixture(array $table,string $type,string $basis,array $tierValues,string $geo='postal',bool $transpose=false): array {
    $source=implode("\n",array_map(static fn($row)=>implode("\t",$row),$table));$grid=new Grid($source);
    $cell=static fn($r,$c)=>['r'=>$r,'c'=>$c,'t'=>$table[$r-1][$c-1]??''];
    $zones=[];$tiers=[];$prices=[];
    $zcount=$transpose?count($table)-1:count($table[0])-1;
    foreach(range(1,$zcount) as $n){$h=$transpose?$cell($n+1,1):$cell(1,$n+1);$g=$transpose?$cell($n+1,2):$cell(2,$n+1);$zones[]=['zone_number'=>$n,'zone_number_source'=>$transpose?'sequence':'source','header_cell'=>$h,'geography'=>$geo,'geo_cells'=>[$g],'special'=>null];}
    foreach($tierValues as $i=>$v){
        $ti=$i+1;$label=$transpose?$cell(1,$i+3):$cell($i+3,1);
        $kind=match($type){'loading_meter'=>'loading_meter','pallet_tier_up_to'=>$v===null?'full_load':($v===1?'quantity':'quantity_up_to'),'weight_up_to_shipment'=>$v===null?'additional_per_100kg':'weight_up_to','pallet_weight_unit','parcel_weight'=>'weight_up_to','single_unit_price'=>'single',default=>'quantity'};
        $tiers[]=['tier_index'=>$ti,'kind'=>$kind,'label_cell'=>$type==='single_unit_price'?null:$label,'quantity'=>in_array($type,['pallet_quantity','pallet_tier_up_to','destination_quantity'],true)?$v:null,'weight_from_kg'=>null,'weight_to_kg'=>in_array($type,['weight_up_to_shipment','pallet_weight_unit','parcel_weight'],true)?$v:null,'loading_meter'=>$type==='loading_meter'?$v:null];
        foreach(range(1,$zcount) as $n){$c=$transpose?$cell($n+1,$i+3):$cell($i+3,$n+1);$prices[]=['tier_index'=>$ti,'zone_number'=>$n,'cell'=>$c,'state'=>'price','value'=>(float)str_replace(',','.',$c['t']),'ambiguous_number'=>false];}
    }
    $data=['status'=>'ok','abort_reasons'=>[],'orientation'=>$transpose?'zones_as_rows':'zones_as_columns','matrix_type'=>$type,'source_price_meaning'=>'unclear','price_unit'=>'absolute','currency'=>'EUR','table_range'=>['first_row'=>1,'last_row'=>count($table),'first_col'=>1,'last_col'=>count($table[0])],'zones'=>$zones,'tiers'=>$tiers,'prices'=>$prices,'unassigned_numeric_cells'=>[],'notes'=>[]];
    return [$source,$data,$basis];
}
$fixtures=[
 'pallet_fp'=>aiFixture([['','Zone 1','Zone 2'],['PLZ','10-19','20-29'],['1 Pal.','45,34','52,00'],['2 Pal.','78,10','90,40']],'pallet_quantity','FP',[1,2]),
 'pallet_vp'=>aiFixture([['Zone','PLZ','1 Pal.','2 Pal.'],['Nord','10-19','45,34','78,10'],['Süd','20-29','52,00','90,40']],'pallet_quantity','VP',[1,2],'postal',true),
 'ldm'=>aiFixture([['','Zone 1','Zone 2'],['PLZ','10-19','20-29'],['0,5 LDM','50,00','60,00'],['1,2 LDM','90,00','96,00']],'loading_meter','VP',[0.5,1.2]),
 'tier'=>aiFixture([['','Zone 1','Zone 2'],['Region','Wien','Steiermark'],['1 Pal.','50,00','60,00'],['bis 3 Pal.','90,00','96,00'],['Komplett','500,00','600,00']],'pallet_tier_up_to','VP',[1,3,null],'region'),
 'weight'=>aiFixture([['','Zone 1','Zone 2'],['','10-19','20-29'],['bis 50 kg','50,00','60,00'],['bis 100 kg','90,00','96,00'],['je weitere 100 kg','12,00','15,00']],'weight_up_to_shipment','GW',[50,100,null]),
 'region_weight'=>aiFixture([['','Zone 1','Zone 2'],['Region','Wien','Steiermark'],['bis 50 kg','50,00','60,00'],['bis 100 kg','90,00','96,00']],'weight_up_to_shipment','GW',[50,100],'region'),
 'pallet_weight'=>aiFixture([['','Zone 1','Zone 2'],['Region','Wien','Steiermark'],['EWP - 100 kg','50,00','60,00'],['EWP - 300 kg','90,00','96,00']],'pallet_weight_unit','FP',[100,300],'region'),
 'parcel'=>aiFixture([['','Zone 1','Zone 2'],['PLZ','10xx-19xx','20xx-29xx'],['bis 5 kg','5,00','6,00'],['bis 10 kg','9,00','9,60']],'parcel_weight','PP',[5,10]),
 'single'=>aiFixture([['','Zone 1','Zone 2'],['PLZ','10-19','20-29'],['','50,00','60,00']],'single_unit_price','FP',[null]),
];
// Destination rows and country rows use geography cells themselves as their row headers.
foreach(['destination'=>['destination_quantity','VP',['PLZ','1 IBC','2 IBC'],[['Wien','45,00','80,00'],['Linz','55,00','90,00']]],'countries'=>['parcel_countries','PP',['Land','bis 5 kg','bis 10 kg','bis 5 kg'],[['Österreich','5,00','7,00','8,00'],['Deutschland','6,00','9,00','10,00']]]] as $name=>[$type,$basis,$head,$body]){
    $table=[$head,...$body];if($name==='countries')array_unshift($table,['','','','Rückholer']);
    $source=implode("\n",array_map(static fn($r)=>implode("\t",$r),$table));$c=static fn($r,$col)=>['r'=>$r,'c'=>$col,'t'=>$table[$r-1][$col-1]];$offset=$name==='countries'?1:0;
    $d=$fixtures['pallet_fp'][1];$d['orientation']=$name==='countries'?'countries_as_rows':'destinations_as_rows';$d['matrix_type']=$type;$d['table_range']=['first_row'=>1,'last_row'=>count($table),'first_col'=>1,'last_col'=>count($head)];$d['zones']=$d['tiers']=$d['prices']=[];
    foreach($body as $i=>$row)$d['zones'][]=['zone_number'=>$i+1,'zone_number_source'=>'sequence','header_cell'=>$c($i+2+$offset,1),'geography'=>$name==='countries'?'country':'destination','geo_cells'=>[$c($i+2+$offset,1)],'special'=>null];
    foreach(array_slice($head,1) as $i=>$label){$ti=$i+1;$qty=$name==='countries'?null:$ti;$weight=$name==='countries'?($ti===2?10:5):null;$d['tiers'][]=['tier_index'=>$ti,'kind'=>$name==='countries'?($ti===3?'collection_weight_up_to':'weight_up_to'):'quantity','label_cell'=>$c(1+$offset,2+$i),'quantity'=>$qty,'weight_from_kg'=>null,'weight_to_kg'=>$weight,'loading_meter'=>null];
        foreach($body as $j=>$row)$d['prices'][]=['tier_index'=>$ti,'zone_number'=>$j+1,'cell'=>$c($j+2+$offset,2+$i),'state'=>'price','value'=>(float)str_replace(',','.',$row[$i+1]),'ambiguous_number'=>false];}
    $fixtures[$name]=[$source,$d,$basis];
}
// Repeated horizontal blocks retain each zone's own geography and quantity row.
$table=[['Zone 1','',''],['10-19','',''],['','1 Pal.','2 Pal.'],['','45,34','78,10'],['Zone 2','',''],['20-29','',''],['','1 Pal.','2 Pal.'],['','52,00','90,40']];
$source=implode("\n",array_map(static fn($r)=>implode("\t",$r),$table));$c=static fn($r,$col)=>['r'=>$r,'c'=>$col,'t'=>$table[$r-1][$col-1]];
$d=$fixtures['pallet_fp'][1];$d['orientation']='zone_blocks';$d['table_range']=['first_row'=>1,'last_row'=>8,'first_col'=>1,'last_col'=>3];
foreach($d['zones'] as $i=>&$z){$z['header_cell']=$c($i*4+1,1);$z['geo_cells']=[$c($i*4+2,1)];}unset($z);
foreach($d['tiers'] as $i=>&$t)$t['label_cell']=$c(3,$i+2);unset($t);
foreach($d['prices'] as &$price)$price['cell']=$c($price['zone_number']*4,$price['tier_index']+1);unset($price);
$fixtures['zone_blocks']=[$source,$d,'VP'];
foreach($fixtures as $name=>[$source,$data,$basis]){
    $v=(new Validation(new Grid($source)))->validate($data,$basis);aiCheck($v['preview']['ok'],$name);
    if($name==='pallet_vp')aiCheck($v['preview']['rows'][1]['prices'][1]===78.1,'Explicit VP source price changed');
    if($name==='ldm')aiCheck($v['preview']['rows'][0]['prices'][1]===50.0,'Explicit VP decimal source price changed');
    if($name==='tier')aiCheck($v['preview']['rows'][1]['prices'][1]===90.0,'Tier wrongly divided');
    $again=Parser::validate($v['canonical'],$basis);aiCheck($again['rows']===$v['preview']['rows'],'Second parse changes prices');
    echo $name." passed\n";
}
[$source,$good,$basis]=$fixtures['pallet_vp'];
$bad=[];
$x=$good;$x['prices'][0]['value']=99;$bad['invented price']=$x;
$x=$good;$x['prices'][0]['cell']['t']='99';$bad['invented text']=$x;
$x=$good;[$x['prices'][0]['cell'],$x['prices'][1]['cell']]=[$x['prices'][1]['cell'],$x['prices'][0]['cell']];$bad['wrong axis']=$x;
$x=$good;array_pop($x['prices']);$bad['missing price']=$x;
$x=$good;$x['prices'][1]=$x['prices'][0];$bad['duplicate cell']=$x;
$x=$good;$x['prices'][0]['ambiguous_number']=true;$bad['ambiguous price']=$x;
$x=$good;$x['tiers'][1]['quantity']=3;$bad['invented quantity']=$x;
$x=$good;$x['zones'][1]['zone_number']=1;$bad['duplicate zone']=$x;
$x=$good;$x['zones'][1]['geography']='region';$bad['mixed geography']=$x;
$x=$good;$x['currency']='USD';$bad['currency']=$x;
$x=$good;$x['price_unit']='per_100kg';$bad['per100']=$x;
$x=$good;$x['source_price_meaning']='per_unit';$bad['price basis']=$x;
$x=$good;$x['tiers'][1]['weight_from_kg']=10;$bad['unsupported weight range']=$x;
$x=$good;$x['untrusted']='inject';$bad['schema extra key']=$x;
$x=$good;$x['status']='abort';$x['abort_reasons']=['Mehrdeutig'];$bad['model abort']=$x;
foreach($bad as $name=>$data){try{(new Validation(new Grid($source)))->validate($data,$basis);throw new LogicException('Accepted '.$name);}catch(RuntimeException $e){aiCheck(!($e instanceof LogicException),$e->getMessage());}}
foreach(['zone_blocks','countries'] as $name){
    [$s,$m,$b]=$fixtures[$name];
    if($name==='zone_blocks')$m['zones'][0]['geo_cells']=$m['zones'][1]['geo_cells'];
    else {$s=str_replace('Deutschland','Österreich',$s);$m['zones'][1]['header_cell']['t']='Österreich';$m['zones'][1]['geo_cells'][0]['t']='Österreich';}
    try{(new Validation(new Grid($s)))->validate($m,$b);throw new LogicException('Accepted invalid '.$name);}catch(RuntimeException){}
}
$logs=[];$calls=0;
$transport=static function($payload,$key)use($good,&$calls){$calls++;aiCheck($payload['store']===false&&!isset($payload['tools']),'unsafe payload');aiCheck($payload['text']['format']['strict']===true,'not strict');aiCheck(!str_contains(json_encode($payload),'private_customer'),'context leak');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($good)]]]],'usage'=>['input_tokens'=>10,'output_tokens'=>20,'total_tokens'=>30]];};
$log=new Log(static function($row)use(&$logs){$logs[]=$row;});
(new AI($transport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test-model'],$log))->extract($source,$basis,['country_code'=>'AT','load_unit'=>'EUP','private_customer'=>'SECRET']);
aiCheck($calls===1&&$logs[0]['operation']==='freight_matrix'&&!str_contains(json_encode($logs),'45,34'),'log content leaked');
foreach(['global'=>'https://api.openai.com/v1/responses','eu'=>'https://eu.api.openai.com/v1/responses'] as $region=>$expectedUrl){
    $transport=static function($payload,$key,$url)use($good,$expectedUrl){aiCheck($url===$expectedUrl,'Wrong processing region');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($good)]]]]];};
    (new AI($transport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test','api_region'=>$region],$log))->extract($source,$basis);
}
try{(new AI(static function(){throw new LogicException('Invalid region reached transport');},['enabled'=>true,'api_key'=>'synthetic','model'=>'test','api_region'=>'invalid'],$log))->extract($source,$basis);throw new LogicException('Invalid region accepted');}catch(RuntimeException){}
foreach(['incomplete','refusal','invalid'] as $case){$transport=static fn()=> $case==='incomplete'?['status'=>'incomplete']:['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>$case==='refusal'?'refusal':'output_text','text'=>'{}']]]]];try{(new AI($transport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test'],$log))->extract($source,$basis);throw new LogicException('Accepted '.$case);}catch(RuntimeException){}}
foreach([str_repeat('a',1048577),str_repeat("a\n",2501),''] as $text){try{new Grid($text);throw new LogicException('Oversized/empty grid accepted');}catch(RuntimeException){}}
$grid=new Grid("\xEF\xBB\xBF\"Titel\";\"Z1\";\"Z2\"\r\n;\"0010\";\"0020\"\r\n\r\n1;\"45,00\";\"60,00\"");
aiCheck($grid->cells[2][2]==='0010'&&$grid->cells[4][2]==='45,00','CSV shifted empty rows or postal zero');
if(($argv[1]??'')==='fixtures'){file_put_contents(__DIR__.'/fixtures/freight_matrix_ai.json',json_encode($fixtures,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));}
echo "AI matrix: cell identity, geometry, completeness, numbers, tiers, basis, limits, provider failures and metadata logging passed\n";
