<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';
use App\Services\OfferBlockOrderingService as Ordering;
use App\Services\OfferLogisticsContextService as Logistics;
use App\Services\OfferStructureLayout;
use App\Services\OfferStructureService;
$layout = new OfferStructureLayout(OfferStructureService::rules());
$parent = orderingTestBlock(100,'logistics.services',10,0,['service_group_kind'=>'piece_goods','title'=>'Stückgut','data_json'=>'{"keep":"text"}']);
$blocks = [$parent];
foreach ([[101,'route.destinations',10],[102,'route.destinations',30],[103,'freight.table',20],[104,'freight.table',40],[105,'surcharge.transit_time',50],[106,'terms.conditions',60]] as [$id,$code,$position]) {
    $blocks[]=orderingTestBlock($id,$code,$position,100,['service_group_id'=>100,'service_group_order'=>$position,'service_group_terms'=>$id===106?1:0]);
}
orderingAssertSame([100,101,102,103,104,105,106],array_column(Ordering::prepareInstances($blocks,$layout),'id'),'Untouched offers changed.');
$blocks[0]['data_json']='{"keep":"text","destination_freight_manual_order":true}';
$sorted=Ordering::prepareInstances(array_reverse($blocks),$layout);
orderingAssertSame([100,101,103,102,104,105,106],array_column($sorted,'id'),'Destination cannot follow first freight table.');
orderingAssertSame(['1','1.1','1.2','1.3','1.4','1.5','2'],array_column($sorted,'display_number'),'Numbers do not follow order.');
orderingAssertSame([101,103,102,104,105],array_column(Logistics::pdfChildren($blocks,$blocks[0]),'id'),'PDF differs from overview.');
orderingAssertSame(array_column($sorted,'id'),array_column(Ordering::prepareInstances($sorted,$layout),'id'),'Reload changed order.');
// Copy uses numeric positions, never source instance IDs.
$copy=[];foreach($blocks as $b){$b['id']+=1000;if(!empty($b['service_group_id'])){$b['service_group_id']+=1000;$b['structure_parent_id']+=1000;}$copy[]=$b;}
orderingAssertSame([1100,1101,1103,1102,1104,1105,1106],array_column(Ordering::prepareInstances($copy,$layout),'id'),'Copy loses order.');
// Same columns in a second, untouched group must not inherit the exception.
$copy[0]['data_json']='{}';$copy[0]['service_group_order']=20;
orderingAssertSame([100,101,103,102,104,105,1100,1101,1102,1103,1104,1105,106,1106],array_column(Ordering::prepareInstances([...$blocks,...$copy],$layout),'id'),'Manual ordering crosses groups.');
echo "PASS: explicit pair order, untouched defaults, sequential numbering, PDF, reload, copy and group isolation.\n";
