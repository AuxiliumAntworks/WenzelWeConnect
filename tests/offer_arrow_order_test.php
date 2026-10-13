<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';
use App\Services\OfferManualOrder as Manual;
use App\Services\OfferBlockOrderingService as Ordering;
use App\Services\OfferStructureLayout;
use App\Services\OfferStructureService;
use App\Services\OfferServiceGroupLayout;
$layout=new OfferStructureLayout(OfferStructureService::rules());
$rank=fn($n)=>json_encode(['offer_manual_order'=>$n,'keep'=>'individual']);
$rows=[
 orderingTestBlock(1,'intro.signature',10),
 orderingTestBlock(2,'logistics.services',20,0,['title'=>'Stückgut','service_group_kind'=>'piece_goods','data_json'=>$rank(20)]),
 orderingTestBlock(3,'route.destinations',30,2,['service_group_id'=>2,'data_json'=>$rank(20)]),
 orderingTestBlock(4,'surcharge.transit_time',40,2,['service_group_id'=>2,'data_json'=>$rank(10)]),
 orderingTestBlock(5,'logistics.services',50,0,['title'=>'Lager','service_group_kind'=>'warehouse','data_json'=>$rank(10)]),
 orderingTestBlock(6,'warehouse.logistics',60,5,['service_group_id'=>5]),
 orderingTestBlock(7,'terms.conditions',70),
];
$ordered=Ordering::prepareInstances($rows,$layout);
orderingAssertSame([1,5,6,2,4,3,7],array_column($ordered,'id'),'Group and child ordering');
orderingAssertSame(['','1','1.1','2','2.1','2.2','3'],array_column($ordered,'display_number'),'Numbering');
orderingAssertSame(array_column($ordered,'id'),array_column(Ordering::prepareInstances($ordered,$layout),'id'),'Idempotent reload');
$directions=Manual::directions($layout->units($rows));
orderingAssertSame(['up'=>false,'down'=>false],$directions[1],'Front fixed');
orderingAssertSame(['up'=>false,'down'=>true],$directions[5],'First group');
orderingAssertSame(['up'=>true,'down'=>false],$directions[3],'Last child');
orderingAssertSame(['up'=>false,'down'=>false],$directions[6],'Only child');
$legacy=[orderingTestBlock(10,'logistics.services',10),orderingTestBlock(11,'route.destinations',20,10,['data_json'=>$rank(20)]),orderingTestBlock(12,'surcharge.transit_time',30,10,['data_json'=>$rank(10)])];
orderingAssertSame([10,12,11],array_column(Ordering::prepareInstances($legacy,$layout),'id'),'Legacy children');
orderingAssertSame([12,11],array_column(\App\Services\OfferLogisticsContextService::pdfChildren($legacy,$legacy[0]),'id'),'Legacy PDF');
$contact=[orderingTestBlock(20,'wenzel.contact_group',10),orderingTestBlock(21,'wenzel.contact_persons_placeholder',20,20,['data_json'=>$rank(20)]),orderingTestBlock(22,'wenzel.booking_contact_placeholder',30,20,['data_json'=>$rank(10)])];
orderingAssertSame([20,22,21],array_column(Ordering::prepareInstances($contact,$layout),'id'),'Contact order');
echo "PASS: root groups with contents, cross-type children, numbering, reload, legacy PDF, contacts and boundary arrows.\n";
