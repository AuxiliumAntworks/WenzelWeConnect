<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Services\TrailerLoadingService;

$check = static function (bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } };
$vehicle = ['length_cm'=>1360,'width_cm'=>248,'height_cm'=>270,'payload_kg'=>24000,'rear_height_cm'=>260,'rear_width_cm'=>245,'side_height_cm'=>265,'side_width_cm'=>1300];
$item = ['name'=>'Palette','length_cm'=>120,'width_cm'=>80,'height_cm'=>120,'weight_kg'=>500,'quantity'=>33,'rotate'=>'1','support'=>'0','topload_kg'=>0];
$base = ['vehicle'=>$vehicle,'items'=>[$item],'mode'=>'mix','entry'=>'rear','stack_mode'=>'assembled','margin_cm'=>0,'gap_cm'=>0,'top_cm'=>0];
$service = new TrailerLoadingService();
$result = $service->calculate($base);
$check($result['best']['count'] === 33, 'Requested 33 pallets must fit.');
$maximum = $service->calculate(array_replace($base, ['mode'=>'maximum']));
$check($maximum['best']['count'] === 34, 'Zero-clearance 1360 × 248 must fit 34 rotated Euro pallets.');
$check($maximum['variants'][0]['count'] === 33 && $maximum['variants'][1]['count'] === 34, 'Orientation comparison.');
// Fill the width with the large pallet block before starting smaller floor pallets.
$rowsInput = $base;
$rowsInput['items'][0]['quantity'] = 6;
$rowsResult = $service->calculate($rowsInput);
$longRows = $rowsResult['variants'][0];
$check(array_column($longRows['placements'], 'x') === [0,0,0,12000,12000,12000], 'Six pallets must fill two rows across the width, not a longitudinal lane.');
$check($longRows['used_length'] === 24000, 'Occupied loading length must reflect compact full-width rows.');
$mixedRows = $base;
$mixedRows['items'] = [
    array_replace($item, ['name'=>'Wide','quantity'=>4,'width_cm'=>100,'rotate'=>'0']),
    array_replace($item, ['name'=>'Narrow','quantity'=>4,'length_cm'=>80,'width_cm'=>40,'rotate'=>'0']),
];
$mixedRowsResult = $service->calculate($mixedRows);
$floor = $mixedRowsResult['variants'][0]['placements'];
$largeEnd=0;
foreach ($floor as $p) { if ($p['stack'][0]['item']===0) { $largeEnd=max($largeEnd,$p['x']+$p['length']); } }
foreach ($floor as $p) { if ($p['stack'][0]['item']===1) { $check($p['x'] >= $largeEnd, 'Small floor pallets must follow the large pallet block, not run alongside it.'); } }
$pictured=$base;
$pictured['items']=[array_replace($item,['quantity'=>32,'width_cm'=>100,'height_cm'=>100,'support'=>'1','topload_kg'=>500]),array_replace($item,['quantity'=>16,'length_cm'=>80,'width_cm'=>60,'height_cm'=>100,'weight_kg'=>200,'support'=>'1','topload_kg'=>200])];
$picturedResult=$service->calculate($pictured);
$check($picturedResult['best']['count']===48, 'The example load must remain fully loaded.');
$largeEnd=0;
foreach ($picturedResult['best']['placements'] as $p) {
    if ($p['stack'][0]['item']===0) {
        $check($p['width']===12000, 'Large pallets must rotate to occupy 240 cm across the trailer.');
        $largeEnd=max($largeEnd,$p['x']+$p['length']);
    }
}
foreach ($picturedResult['best']['placements'] as $p) { if ($p['stack'][0]['item']===1) { $check($p['x'] >= $largeEnd, 'Smaller pallet stacks must not occupy a lane beside large pallets.'); } }
$spacingInput = $rowsInput;
$spacingInput['gap_cm'] = '2'; $spacingInput['margin_cm'] = '1';
$spacingPlan = $service->calculate($spacingInput)['variants'][0]['placements'];
$check(array_column($spacingPlan,'y') === [100,8300,16500,100,8300,16500], 'Exactly 2 cm between pallets and 1 cm at the wall must be maintained.');
$check(array_column($spacingPlan,'x') === [100,100,100,12300,12300,12300], 'Longitudinal gap must equal the form value without any added spacing.');
$noRotate = $base; $noRotate['mode']='maximum'; $noRotate['items'][0]['rotate']='0';
$check($service->calculate($noRotate)['best']['count'] === 33, 'Rotation permission.');
$weight = $base; $weight['vehicle']['payload_kg']=1250;
$check($service->calculate($weight)['best']['count'] === 2, 'Payload truncation.');
$weight['vehicle']['payload_kg']=0;
$check($service->calculate($weight)['best']['count'] === 0, 'Zero available payload.');
$stack = $base;
$stack['vehicle'] = array_replace($vehicle, ['length_cm'=>120,'width_cm'=>80,'rear_width_cm'=>80,'rear_height_cm'=>210,'side_width_cm'=>120,'side_height_cm'=>240]);
$stack['items'] = [array_replace($item, ['name'=>'Unten','height_cm'=>100,'quantity'=>1,'support'=>'1','topload_kg'=>500]), array_replace($item, ['name'=>'Oben','length_cm'=>80,'width_cm'=>60,'height_cm'=>120,'quantity'=>1,'weight_kg'=>300])];
$check($service->calculate($stack)['best']['count'] === 1, 'Preassembled stack cannot pass low rear opening.');
$stack['entry']='side';
$side=$service->calculate($stack);
$check($side['best']['count'] === 2 && count($side['best']['placements']) === 1, 'Different items and heights stack through side opening.');
$check($side['best']['placements'][0]['height'] === 22000, 'Total stack height.');
$standard = $stack;
$standard['vehicle']['rear_height_cm']=265;
$standard['vehicle']['side_height_cm']=255;
$standard['items'][0]['height_cm']=100;
$standard['items'][1]['height_cm']=160;
$standard['entry']='rear';
$check($service->calculate($standard)['best']['count'] === 2, 'Maintained higher rear loading height permits 260 cm mixed stack.');
$standard['entry']='side';
$check($service->calculate($standard)['best']['count'] === 1, 'Maintained lower side loading height rejects same assembled stack.');
$stack['entry']='rear'; $stack['stack_mode']='inside';
$check($service->calculate($stack)['best']['count'] === 2, 'Individual entry then stacking uses interior height.');
$stack['items'][0]['support']='0';
$check($service->calculate($stack)['best']['count'] === 1, 'Lower item must permit stacking.');
$stack['items'][0]['support']='1'; $stack['items'][0]['topload_kg']=299.99;
$check($service->calculate($stack)['best']['count'] === 1, 'Upper weight must not exceed lower capacity.');
$stack['items'][0]['topload_kg']=500; $stack['items'][1]['height_cm']=211;
$check($service->calculate($stack)['best']['count'] === 1, 'Individual item must pass opening even when stacking inside.');
$cumulative = $base;
$cumulative['vehicle']=array_replace($vehicle,['length_cm'=>120,'width_cm'=>80]);
$cumulative['items']=[array_replace($item,['quantity'=>3,'height_cm'=>70,'weight_kg'=>100,'support'=>'1','topload_kg'=>150])];
$r=$service->calculate($cumulative);
$check($r['best']['count'] === 2, 'All upper weights count against bottom capacity.');
$cumulative['items'][0]['topload_kg']=200;
$check($service->calculate($cumulative)['best']['count'] === 3, 'Exactly permitted cumulative load.');
$cumulative['top_cm']=61;
$check($service->calculate($cumulative)['best']['count'] === 2, 'Height reserve applies to opening and interior.');
$opening = $base; $opening['vehicle']['rear_width_cm']=79;
$check($service->calculate($opening)['best']['count'] === 0, 'Opening width cannot be bypassed by packing.');
$decimal=$base; $decimal['items'][0]['weight_kg']='500,01'; $decimal['vehicle']['payload_kg']='1000,01';
$check($service->calculate($decimal)['best']['count'] === 1, 'Decimal comma and exact weight arithmetic.');
$badCases = [
    ['vehicle'=>array_replace($vehicle,['length_cm'=>[]])], ['mode'=>'invalid'], ['items'=>[]],
    ['items'=>[array_replace($item,['weight_kg'=>0])]], ['items'=>[array_replace($item,['quantity'=>'1.5'])]],
    ['items'=>[array_replace($item,['length_cm'=>'INF'])]], ['items'=>[array_replace($item,['quantity'=>5001])]],
    ['items'=>[array_replace($item,['height_cm'=>'100.001'])]], ['entry'=>[]],
    ['vehicle'=>array_replace($vehicle,['side_height_cm'=>0]),'entry'=>'side'],
    ['vehicle'=>array_replace($vehicle,['width_cm'=>100]),'margin_cm'=>50],
];
foreach ($badCases as $bad) {
    try { $service->calculate(array_replace($base,$bad)); throw new RuntimeException('Invalid input accepted: '.json_encode($bad)); }
    catch (InvalidArgumentException) {}
}
// Deterministic mixed loads: independently verify bounds, non-overlap, counts, support and payload.
mt_srand(308);
for ($trial=0;$trial<45;$trial++) {
    $input=$base; $input['entry']=$trial%2 ? 'side':'rear'; $input['stack_mode']=$trial%3 ? 'assembled':'inside';
    $input['margin_cm']=mt_rand(0,5); $input['gap_cm']=mt_rand(0,5); $input['top_cm']=mt_rand(0,5); $input['items']=[];
    for ($i=0;$i<5;$i++) { $input['items'][]=array_replace($item,['name'=>'P'.$i,'length_cm'=>mt_rand(6,15)*10,'width_cm'=>mt_rand(4,10)*10,'height_cm'=>mt_rand(4,14)*10,'weight_kg'=>mt_rand(1,10)*100,'quantity'=>mt_rand(1,20),'rotate'=>(string)mt_rand(0,1),'support'=>(string)mt_rand(0,1),'topload_kg'=>mt_rand(0,15)*100]); }
    $r=$service->calculate($input);
    foreach ($r['variants'] as $v) {
        $counts=array_fill(0,5,0); $mass=0;
        foreach ($v['placements'] as $pIndex=>$p) {
            $check($p['x'] >= $input['margin_cm']*100 && $p['y'] >= $input['margin_cm']*100, 'Near boundary.');
            $check($p['x']+$p['length'] <= (1360-$input['margin_cm'])*100 && $p['y']+$p['width'] <= (248-$input['margin_cm'])*100, 'Far boundary.');
            foreach (array_slice($v['placements'],0,$pIndex) as $q) {
                $gap=$input['gap_cm']*100;
                $check($p['x']+$p['length']+$gap <= $q['x'] || $q['x']+$q['length']+$gap <= $p['x'] || $p['y']+$p['width']+$gap <= $q['y'] || $q['y']+$q['width']+$gap <= $p['y'], 'Floor overlap or gap violation.');
            }
            $upperMass=0; $height=0;
            foreach (array_reverse($p['stack']) as $s) {
                $definition=$r['items'][$s['item']]; $counts[$s['item']]++; $mass+=$definition['weight']; $height+=$definition['height'];
                $check($upperMass <= ($definition['support'] ? $definition['topload']:0), 'Cumulative support violated.');
                $check($s['height'] <= ($vehicle[$input['entry'].'_height_cm']-$input['top_cm'])*100, 'Entry height violated.');
                $check(($input['entry']==='rear' ? $s['width']:$s['length']) <= $vehicle[$input['entry'].'_width_cm']*100, 'Entry width violated.');
                $check($definition['rotate'] || ($s['length']===$definition['length'] && $s['width']===$definition['width']), 'Forbidden rotation.');
                $upperMass+=$definition['weight'];
            }
            foreach ($p['stack'] as $j=>$s) { if ($j>0) { $lower=$p['stack'][$j-1]; $check($s['length'] <= $lower['length'] && $s['width'] <= $lower['width'], 'Unsupported upper footprint.'); } }
            $limit=$input['stack_mode']==='inside' ? $vehicle['height_cm']:min($vehicle['height_cm'],$vehicle[$input['entry'].'_height_cm']);
            $check($height <= ($limit-$input['top_cm'])*100 && $height===$p['height'], 'Stack height limit.');
        }
        $rows=[];
        foreach ($v['placements'] as $p) { $rows[$p['x']][]=$p; }
        ksort($rows,SORT_NUMERIC); $expectedX=$input['margin_cm']*100;
        foreach ($rows as $x=>$row) {
            $check($x===$expectedX, 'Rows must touch longitudinally except for explicit spacing.');
            usort($row,static fn(array $a,array $b): int => $a['y'] <=> $b['y']);
            $expectedY=$input['margin_cm']*100; $first=$row[0];
            foreach ($row as $p) {
                $check($p['y']===$expectedY && $p['length']===$first['length'] && $p['width']===$first['width'], 'A row must have one footprint/orientation and no phantom spacing.');
                $expectedY+=$p['width']+$input['gap_cm']*100;
            }
            $expectedX+=$first['length']+$input['gap_cm']*100;
        }
        $check($counts===$v['loaded'] && array_sum($counts)===$v['count'] && $mass===$v['weight'] && $mass<=2400000, 'Totals or payload incorrect.');
        foreach ($counts as $i=>$count) { $check($count <= $input['items'][$i]['quantity'] && $v['remaining'][$i] === $input['items'][$i]['quantity']-$count, 'Quantity accounting.'); }
    }
    $check($r['best']['count'] >= $r['variants'][0]['count'] && $r['best']['count'] >= $r['variants'][1]['count'], 'Mixed result must include pure solutions.');
}
echo "Trailer loading service: OK (45 mixed-load invariant scenarios plus boundary cases)\n";
