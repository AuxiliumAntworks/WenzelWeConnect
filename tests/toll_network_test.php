<?php
declare(strict_types=1);
$root=dirname(__DIR__);
require $root.'/app/Services/RouteAreas/BoundaryIndex.php';
require $root.'/app/Services/TollNetwork/RoadIndex.php';
require $root.'/app/Services/TollNetwork/RouteAnalysis.php';
use App\Services\TollNetwork\RouteAnalysis;
use App\Services\TollNetwork\RoadIndex;
use App\Services\RouteAreas\BoundaryIndex;
$dir=sys_get_temp_dir().'/toll-network-test-'.bin2hex(random_bytes(8));mkdir($dir);mkdir($dir.'/boundaries');mkdir($dir.'/roads');$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function fixture(string $area,array $kinds=['motorway','motorway_link','motorway'],bool $badHash=false):void{
 global $dir;
 $index=json_encode(['0_0'=>$area]);file_put_contents($dir.'/boundaries/index.json',$index);file_put_contents($dir.'/boundaries/manifest.json',json_encode(['schema'=>1,'files'=>['index.json'=>hash('sha256',$index)]]));
 $rules=json_encode(['rules'=>[['id'=>'test','area'=>$area,'reviewed_from'=>'2026-10-28','reviewed_through'=>'2026-12-31','references'=>['A2'],'source_url'=>'https://example.invalid/official']]]);
 $rows=[];foreach($kinds as $i=>$kind){$a=sprintf('%.6f,%.6f',0.01+$i*.01,.01);$b=sprintf('%.6f,%.6f',0.02+$i*.01,.01);$rows[$a.'|'.$b]=['kind'=>$kind,'refs'=>['A2'],'roundabout'=>false,'way_ids'=>[(string)($i+1)]];}
 $raw=json_encode($rows);file_put_contents($dir.'/roads/0_0.json',$raw);file_put_contents($dir.'/roads/rules.json',$rules);file_put_contents($dir.'/roads/manifest.json',json_encode(['schema'=>1,'files'=>['0_0.json'=>$badHash?str_repeat('0',64):hash('sha256',$raw),'rules.json'=>hash('sha256',$rules)]]));
}
function route():array{return ['distance'=>300,'geometry'=>['type'=>'LineString','coordinates'=>[[.01,.01],[.02,.01],[.03,.01],[.04,.01]]],'legs'=>[['annotation'=>['distance'=>[100,100,100]]]]];}
function analyse(?array $r=null,string $date='2026-10-29'):array{global $dir;return RouteAnalysis::analyse($r??route(),$date,new BoundaryIndex($dir.'/boundaries'),new RoadIndex($dir.'/roads'));}
function fails(callable $fn,string $label):void{try{$fn();}catch(Throwable){check(true,$label);return;}check(false,$label);}
try {
 fixture('NL');$r=analyse();check($r['tolled_network_m']===300,'NL connecting link between charged roads');check(!$r['toll_calculation_ready'],'Network identification is not a tariff calculation');check($r['unresolved_m']===0,'No unexplained metres');
 fixture('NL',['motorway_link','motorway','motorway_link']);$r=analyse();check($r['tolled_network_m']===100&&$r['unresolved_m']===200,'NL entry and exit with no charged endpoint remain unresolved');
 fixture('BE-VLG',['motorway_link','motorway','motorway_link']);check(analyse()['tolled_network_m']===300,'Flanders motorway ramps covered by Annex 2');
 fixture('BE-VLG',['motorway_link','motorway_link','motorway_link']);check(analyse()['unresolved_m']===300,'Unanchored links remain unresolved');
 fixture('NL',['motorway','ambiguous','motorway']);check(analyse()['unresolved_m']===100,'Conflicting ways not chosen arbitrarily');
 fixture('NL');check(analyse(null,'2027-01-01')['unresolved_m']===300,'Future dataset not used for current reviewed period');check(analyse(null,'2026-10-27')['unresolved_m']===300,'No claim outside reviewed date range');
 fixture('DE');$rules=json_decode(file_get_contents($dir.'/roads/rules.json'),true);$rules['rules'][0]['area']='NL';$raw=json_encode($rules);file_put_contents($dir.'/roads/rules.json',$raw);$m=json_decode(file_get_contents($dir.'/roads/manifest.json'),true);$m['files']['rules.json']=hash('sha256',$raw);file_put_contents($dir.'/roads/manifest.json',json_encode($m));check(analyse()['unresolved_m']===300,'Same reference in another country is not charged');
 fixture('NL');$r=route();foreach($r['geometry']['coordinates'] as &$p)$p[1]+=.00001;unset($p);check(analyse($r)['unresolved_m']===300,'Nearby parallel road is not snapped to motorway');
 $r=route();$r['legs'][0]['annotation']['distance']=[99.6,100.4,100];$a=analyse($r);check(array_sum(array_column($a['sections'],'distance_m'))===300,'Integer allocation preserves route total');
 $r=route();$r['legs'][0]['annotation']['distance']=[100,100];fails(fn()=>analyse($r),'Missing annotations rejected');
 $r=route();$r['distance']=301.5;fails(fn()=>analyse($r),'Incorrect distance rejected');
 $r=route();$r['geometry']['coordinates'][1]=[NAN,.01];fails(fn()=>analyse($r),'Non-finite coordinates rejected');
 fails(fn()=>analyse(null,'2026-02-30'),'Invalid calendar date rejected');
 fixture('NL',['motorway','motorway_link','motorway'],true);fails(fn()=>analyse(),'Tampered file rejected');
 fixture('BE-VLG',['motorway','motorway','motorway']);
 $rules=json_decode(file_get_contents($dir.'/roads/rules.json'),true);$rules['rules'][0]['exclude_references']=['A2'];$raw=json_encode($rules);file_put_contents($dir.'/roads/rules.json',$raw);$m=json_decode(file_get_contents($dir.'/roads/manifest.json'),true);$m['files']['rules.json']=hash('sha256',$raw);file_put_contents($dir.'/roads/manifest.json',json_encode($m));check(analyse()['unresolved_m']===300,'Explicit concession exclusions override other matching references');
 fixture('NL');$rows=json_decode(file_get_contents($dir.'/roads/0_0.json'),true);foreach($rows as &$row)$row['roundabout']=true;unset($row);$raw=json_encode($rows);file_put_contents($dir.'/roads/0_0.json',$raw);$m=json_decode(file_get_contents($dir.'/roads/manifest.json'),true);$m['files']['0_0.json']=hash('sha256',$raw);file_put_contents($dir.'/roads/manifest.json',json_encode($m));check(analyse()['unresolved_m']===300,'Roundabouts not inferred as paid links');
 fixture('NL');unlink($dir.'/roads/0_0.json');fails(fn()=>analyse(),'Missing manifested tile rejected');
 check(RouteAnalysis::safe(route(),null)['status']==='date_required','No implicit trip date');
 // A verified zero rate is a separate accounting category, never a paid anchor.
 fixture('NL');
 $rules=json_decode(file_get_contents($dir.'/roads/rules.json'),true);$rules['rules'][]=['id'=>'zero','area'=>'NL','kind'=>'zero_rate','reviewed_from'=>'2026-10-28','reviewed_through'=>'2026-12-31','references'=>[],'source_url'=>'https://example.invalid/official'];
 $rows=json_decode(file_get_contents($dir.'/roads/0_0.json'),true);$keys=array_keys($rows);$rows[$keys[2]]=['kind'=>'residential','refs'=>[],'roundabout'=>false,'zero_rate_rule'=>'zero','road_name'=>'Municipal street','registry_ids'=>['NWB:1']];
 $manifest=json_decode(file_get_contents($dir.'/roads/manifest.json'),true);
 foreach(['rules.json'=>$rules,'0_0.json'=>$rows] as $name=>$value){$raw=json_encode($value);file_put_contents($dir.'/roads/'.$name,$raw);$manifest['files'][$name]=hash('sha256',$raw);}file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));
 $r=analyse();check($r['tolled_network_m']===100&&$r['zero_rate_network_m']===100&&$r['unresolved_m']===100,'Paid + zero + unknown preserve total; zero does not confirm a connecting link');
 check($r['countries'][0]['zero_rate_network_m']===100&&$r['status']==='partial','Country accounting retains distinct zero and unresolved metres');
 check(analyse(null,'2027-01-01')['zero_rate_network_m']===0,'Zero rate cannot outlive reviewed period');
 $rows[$keys[2]]['registry_ids']=[];$raw=json_encode($rows);file_put_contents($dir.'/roads/0_0.json',$raw);$manifest['files']['0_0.json']=hash('sha256',$raw);file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));check(analyse()['zero_rate_network_m']===0,'No zero classification without registry evidence');
 // Additional zero-rate rules must not create duplicate motorway-link matches.
 fixture('NL');$rules=json_decode(file_get_contents($dir.'/roads/rules.json'),true);$rules['rules'][]=['id'=>'zero','kind'=>'zero_rate','area'=>'NL','reviewed_from'=>'2026-10-28','reviewed_through'=>'2026-12-31','references'=>[],'source_url'=>'https://example.invalid/official'];
 $rows=json_decode(file_get_contents($dir.'/roads/0_0.json'),true);$keys=array_keys($rows);$rows[$keys[1]]['refs']=[];$manifest=json_decode(file_get_contents($dir.'/roads/manifest.json'),true);
 foreach(['rules.json'=>$rules,'0_0.json'=>$rows] as $name=>$value){$raw=json_encode($value);file_put_contents($dir.'/roads/'.$name,$raw);$manifest['files'][$name]=hash('sha256',$raw);}file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));
 check(analyse()['tolled_network_m']===300,'Zero-rate rules do not break unnamed charged motorway connections');
 // Dense zero-rate streets use separate small tiles, preserving conflict precedence.
 $zero=['kind'=>'residential','refs'=>[],'roundabout'=>false,'zero_rate_rule'=>'zero','road_name'=>'Municipal street','registry_ids'=>['NWB:1']];
 unset($rows[$keys[2]]);$raw=json_encode($rows);file_put_contents($dir.'/roads/0_0.json',$raw);$manifest['files']['0_0.json']=hash('sha256',$raw);
 $raw=json_encode([$keys[2]=>$zero]);file_put_contents($dir.'/roads/z_3_1.json',$raw);$manifest['files']['z_3_1.json']=hash('sha256',$raw);file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));
 check(analyse()['zero_rate_network_m']===100,'Separate fine tile resolves zero-rate segment');
 $rows[$keys[2]]=['kind'=>'ambiguous'];$raw=json_encode($rows);file_put_contents($dir.'/roads/0_0.json',$raw);$manifest['files']['0_0.json']=hash('sha256',$raw);file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));check(analyse()['zero_rate_network_m']===0,'Fine zero tile never overrides a conflicting main-tile road');
 unset($rows[$keys[2]]);$raw=json_encode($rows);file_put_contents($dir.'/roads/0_0.json',$raw);$manifest['files']['0_0.json']=hash('sha256',$raw);$manifest['files']['z_3_1.json']=str_repeat('0',64);file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));fails(fn()=>analyse(),'Fine tile integrity is enforced');
 // Individually confirmed official network edges do not need inferred link anchors.
 fixture('NL',['motorway_link','motorway_link','motorway_link']);
 $rules=json_decode(file_get_contents($dir.'/roads/rules.json'),true);
 $rules['rules'][]=['id'=>'ndw','kind'=>'official_network','area'=>'NL','reviewed_from'=>'2026-10-28','reviewed_through'=>'2026-12-31','references'=>['A2'],'source_url'=>'https://example.invalid/network'];
 $rows=json_decode(file_get_contents($dir.'/roads/0_0.json'),true);$keys=array_keys($rows);
 $rows[$keys[2]]['network_rule']='ndw';$rows[$keys[2]]['registry_ids']=['NWB:123'];
 $persist=function()use(&$rules,&$rows,$dir):void{$manifest=json_decode(file_get_contents($dir.'/roads/manifest.json'),true);foreach(['rules.json'=>$rules,'0_0.json'=>$rows] as $name=>$value){$raw=json_encode($value);file_put_contents($dir.'/roads/'.$name,$raw);$manifest['files'][$name]=hash('sha256',$raw);}file_put_contents($dir.'/roads/manifest.json',json_encode($manifest));};
 $persist();$r=analyse();check($r['tolled_network_m']===100&&$r['unresolved_m']===200,'Only independently confirmed ramp is paid; unresolved entry is not inferred');
 check(analyse(null,'2027-01-01')['tolled_network_m']===0,'Confirmed ramp cannot outlive reviewed rule');
 $rows[$keys[2]]['registry_ids']=[];$persist();check(analyse()['tolled_network_m']===0,'Missing official evidence fails closed');
 $rows[$keys[2]]['registry_ids']=['NWB:123'];$rows[$keys[2]]['refs']=['A10'];$persist();check(analyse()['tolled_network_m']===0,'Confirmed rule requires matching road reference');
 $rows[$keys[2]]['refs']=['A2'];$rows[$keys[2]]['kind']='ambiguous';$persist();check(analyse()['tolled_network_m']===0,'Official metadata never overrides coincident OSM conflict');
 $rows[$keys[2]]['kind']='motorway_link';$rows[$keys[2]]['network_rule']='unrecognized';$persist();check(analyse()['tolled_network_m']===0,'Unknown official rule does not fall back to inferred toll');
 fixture('NL');$rows=json_decode(file_get_contents($dir.'/roads/0_0.json'),true);$keys=array_keys($rows);$rows[$keys[1]]['refs']=[];$persist();check(analyse()['tolled_network_m']===300,'Official-only rule does not break existing unnamed connecting links');
 // User-approved internal costing estimate applies only to a short residual in a supported area.
 fixture('NL',['motorway','ambiguous','motorway']);
 $r=route();$r['distance']=40300;$r['legs'][0]['annotation']['distance']=[20000,300,20000];$a=analyse($r);
 check($a['status']==='estimated' && $a['tolled_network_m']===40000 && $a['assumed_tolled_m']===300 && $a['calculation_tollable_m']===40300 && $a['unresolved_m']===0,'Short remainder has separate costing classification');
 check($a['countries'][0]['assumed_tolled_m']===300 && $a['countries'][0]['calculation_tollable_m']===40300,'Country costing preserves actual attribution');
 check(count(array_filter($a['sections'],fn(array $s):bool=>$s['status']==='assumed_tolled'))===1,'Assumed segment is visibly distinct from proven road');
 check(!$a['toll_calculation_ready'],'Estimated metres do not imply a tariff price');
 $r['distance']=80501;$r['legs'][0]['annotation']['distance']=[40000,501,40000];$a=analyse($r);check($a['assumed_tolled_m']===0 && $a['unresolved_m']===501,'More than 500 uncertain metres remain unresolved');
 $r['distance']=10300;$r['legs'][0]['annotation']['distance']=[5000,300,5000];$a=analyse($r);check($a['assumed_tolled_m']===0 && $a['unresolved_m']===300,'High relative uncertainty is not assumed');
 fixture('NL',['ambiguous','ambiguous','ambiguous']);$r=route();$r['distance']=300;$a=analyse($r);check($a['assumed_tolled_m']===0 && $a['unresolved_m']===300,'No assumption without a proven tolled anchor in the same area');
 fixture('DE',['motorway','ambiguous','motorway']);$r=route();$r['distance']=40300;$r['legs'][0]['annotation']['distance']=[20000,300,20000];$a=analyse($r);check($a['assumed_tolled_m']===0 && $a['unresolved_m']===300,'Other countries cannot inherit the BE/NL costing policy');
 fixture('BE-VLG',['motorway','ambiguous','motorway']);$a=analyse($r);check($a['assumed_tolled_m']===300,'Flanders receives its own short remainder');
 check(analyse($r,'2027-01-01')['assumed_tolled_m']===0,'No costing assumption outside reviewed tariff-network date');
 echo "Toll network: $checks checks passed\n";
} finally {
 foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());rmdir($dir);
}
