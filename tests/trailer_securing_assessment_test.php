<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Services\TrailerLoadingService;
use App\Services\TrailerSecuringProfileService;

$check=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$near=static fn(float $a,float $b): bool => abs($a-$b)<0.00001;
$vehicle=['length_cm'=>120,'width_cm'=>80,'height_cm'=>270,'payload_kg'=>10000,'rear_height_cm'=>265,'rear_width_cm'=>80,'side_height_cm'=>255,'side_width_cm'=>120,'body_code'=>'XL','body_certificate'=>'Testnachweis Aufbau','load_plan_ref'=>'Testnachweis Lastverteilung','load_limits'=>'0;10000;55;65'];
$bottom=['name'=>'Unten','quantity'=>1,'length_cm'=>120,'width_cm'=>80,'height_cm'=>100,'weight_kg'=>500,'support'=>'1','topload_kg'=>500,'rotate'=>'0','cg_x_cm'=>60,'cg_y_cm'=>40,'cg_z_cm'=>50];
$top=array_replace($bottom,['name'=>'Oben','weight_kg'=>200,'support'=>'0','topload_kg'=>0]);
$input=['vehicle'=>$vehicle,'items'=>[$bottom,$top]];
$service=new TrailerLoadingService(); $r=$service->calculate($input); $s=$r['best']['securing'];
$legacyRanges=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'0;500;55;65']],['type'=>'paragraph','data'=>['text'=>'500;10000;55;65']]]]);
$legacyInput=$input; $legacyInput['vehicle']['load_limits']=$legacyRanges;
$check($service->calculate($legacyInput)['best']['securing']['distribution']==='within','Legacy editor paragraphs must remain usable as load ranges.');
$withoutReference=$input;
unset($withoutReference['vehicle']['load_plan_ref']);
$check($service->calculate($withoutReference)['best']['securing']['distribution']==='within','Optional planning ranges must work without a manufacturer reference.');
$withoutReference['vehicle']['load_limits']='0;10000;85;95';
$check($service->calculate($withoutReference)['best']['securing']['distribution']==='outside','Unreferenced planning ranges must still be compared.');
$check($r['best']['count']===2 && $s['cg_known'] && $s['distribution']==='within','Explicit CG and manufacturer limits.');
$check($near($s['cg_cm'][0],60) && $near($s['cg_cm'][1],40) && $near($s['cg_cm'][2],550/7),'Mass-weighted cumulative stack CG.');
$check($near($s['forces_dan']['forward'],549.36) && $near($s['forces_dan']['sideways'],343.35),'0.8g/0.5g inertial load in daN, not strap forces.');
$check($s['status']==='incomplete' && $s['gaps']===[], 'Full geometric contact and XL must never imply securing approval.');
$unknown=$input; foreach ($unknown['items'] as &$item) { unset($item['cg_x_cm'],$item['cg_y_cm'],$item['cg_z_cm']); } unset($item);
$check(!$service->calculate($unknown)['best']['securing']['cg_known'],'Geometric centers must be labelled assumed.');
$outside=$input; $outside['vehicle']['load_limits']='0;10000;85;95';
$check($service->calculate($outside)['best']['securing']['status']==='conflict','Known load distribution violation must be visible.');
$offset=$input; $offset['vehicle']['length_cm']=300; $offset['vehicle']['load_limits']='0;10000;155;165'; $offset['front_offset_cm']=100;
$offset['items']=[$bottom]; $r=$service->calculate($offset);
$check($r['best']['placements'][0]['x']===10000 && $r['best']['securing']['distribution']==='within','Only explicit offset relocates the load for manufacturer limits.');
$check($r['best']['securing']['gaps'][0]['length']===100.0,'Offset creates an explicitly reported front gap.');
$noStack=$input; $noStack['vehicle']['length_cm']=240; $noStack['vehicle']['load_limits']='';
$r=$service->calculate($noStack);
$check($r['best']['count']===2 && count($r['best']['placements'])===2 && $near($r['best']['securing']['cg_cm'][2],50),'Prefer low CG and avoid unnecessary stacking when all units fit on floor.');
$heavy=$input; $heavy['items'][0]['weight_kg']=100; $heavy['items'][1]['length_cm']=60; $heavy['items'][1]['width_cm']=40; $heavy['items'][1]['cg_x_cm']=30; $heavy['items'][1]['cg_y_cm']=20;
$r=$service->calculate($heavy);
$check($r['best']['count']===1,'Conservative stacking rule must reject heavy upper unit over lighter bottom.');
$rotated=['vehicle'=>array_replace($vehicle,['length_cm'=>80,'width_cm'=>120,'rear_width_cm'=>120,'load_limits'=>'']), 'items'=>[array_replace($bottom,['rotate'=>'1','cg_x_cm'=>20,'cg_y_cm'=>30])]];
$r=$service->calculate($rotated);
$check($near($r['best']['securing']['cg_cm'][0],50) && $near($r['best']['securing']['cg_cm'][1],20),'Rotated eccentric CG must follow the 90-degree footprint rotation.');
foreach (['0;10000;100;50','0;10000;0;121','0;10000;0;80\n500;12000;0;80','not-a-number'] as $bad) {
    try { TrailerSecuringProfileService::normalize(array_replace($vehicle,['load_limits'=>str_replace('\\n',"\n",$bad)]),120); throw new RuntimeException('Invalid profile accepted.'); } catch(InvalidArgumentException) {}
}
foreach (['0;10.000;55,00;65,00','0;10 000;55.00;65.00',"0;10\u{00A0}000;55;65",'0;10.000,00;55;65'] as $formatted) {
    $parsed=TrailerSecuringProfileService::normalize(array_replace($vehicle,['load_limits'=>$formatted]),120);
    $check(TrailerSecuringProfileService::permittedRange($parsed+['length_cm'=>120],700)===['min'=>55.0,'max'=>65.0],'Localized grouped numbers must retain their value.');
}
try {
    TrailerSecuringProfileService::normalize(array_replace($vehicle,['load_limits'=>'0;10.00.0;55;65']),120);
    throw new RuntimeException('Malformed grouping accepted.');
} catch (InvalidArgumentException $error) {
    $check(str_contains($error->getMessage(),'Lastbereich 1 · Gewicht bis (kg)'), 'Error must identify the exact range field.');
}
$partial=$input; unset($partial['items'][0]['cg_x_cm']);
try { $service->calculate($partial); throw new RuntimeException('Partial CG accepted.'); } catch(InvalidArgumentException) {}
$gapped=$input; $gapped['vehicle']['width_cm']=85;
$r=$service->calculate($gapped);
$check($near($r['best']['securing']['rows'][0]['free_width_cm'],5),'Even small free widths must be reported without invented regulatory tolerance.');
$reportedVehicle=['length_cm'=>1360,'width_cm'=>248,'height_cm'=>270,'payload_kg'=>24000,'rear_height_cm'=>265,'rear_width_cm'=>245,'side_height_cm'=>255,'side_width_cm'=>1300,'load_limits'=>'16000;24000;600;750'];
$euro=['name'=>'EUP','quantity'=>33,'length_cm'=>120,'width_cm'=>80,'height_cm'=>120,'weight_kg'=>500,'support'=>'1','topload_kg'=>500,'rotate'=>'1'];
$reported=['vehicle'=>$reportedVehicle,'items'=>[$euro,array_replace($euro,['name'=>'Halbpalette','quantity'=>40,'length_cm'=>80,'width_cm'=>60])]];
$reportedPlan=$service->calculate($reported)['best'];
$check($reportedPlan['count']===48 && $reportedPlan['weight']===2400000,'Advisory range must not suppress loadable units: 48 units exhaust 24t payload.');
$check(count(array_filter($reportedPlan['placements'],static fn(array $p): bool=>count($p['stack'])>1))>0,'Reported mixed load must stack despite deviation from an advisory CG range.');
$check($reportedPlan['securing']['distribution']==='outside' && $reportedPlan['securing']['status']==='conflict','Range deviation remains visible.');
$counts=[0,0];
foreach ($reportedPlan['placements'] as $place) { foreach ($place['stack'] as $unit) { $counts[$unit['item']]++; } }
$check($counts[0]===33 && $counts[1]===15,'Both requested cargo positions must be included.');
echo "Trailer securing assessment: OK\n";
