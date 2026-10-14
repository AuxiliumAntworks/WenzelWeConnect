<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';
use App\Services\OfferServiceGroupViewData as Markers;
use App\Services\OfferStructureService as Structure;
$blocks=[
 orderingTestBlock(10,'logistics.services',10,0,['display_number'=>'1','title'=>'Logistik A']),
 orderingTestBlock(11,'route.destinations',11,10),
 orderingTestBlock(20,'logistics.services',20,0,['display_number'=>'2','title'=>'Logistik B']),
 orderingTestBlock(21,'warehouse.logistics',21,20),
 orderingTestBlock(30,'logistics.services',30,0,['service_group_kind'=>'piece_goods','service_group_order'=>1,'title'=>'Individueller Titel']),
 orderingTestBlock(31,'surcharge.fuel',31,30,['service_group_id'=>30]),
 orderingTestBlock(32,'terms.conditions',32,30,['service_group_id'=>30,'service_group_terms'=>1]),
 orderingTestBlock(40,'logistics.services',40,0,['service_group_kind'=>'sea','service_group_order'=>2]),
 orderingTestBlock(50,'logistics.services',50,0,['service_group_kind'=>'air','service_group_order'=>3]),
 orderingTestBlock(60,'logistics.services',60,0,['service_group_kind'=>'piece_goods','service_group_order'=>4]),
 orderingTestBlock(70,'logistics.services',70,0,['service_group_kind'=>'warehouse','service_group_order'=>5]),
 orderingTestBlock(80,'custom.text',80),
];
foreach (['ltl','ftl','ltl_ftl'] as $i=>$kind) $blocks[]=orderingTestBlock(90+$i,'logistics.services',90+$i,0,['service_group_kind'=>$kind,'service_group_order'=>6+$i]);
$original=$blocks;
$m=Markers::markers($blocks,Structure::units($blocks));
foreach([10=>'LO1',11=>'LO1',20=>'LO2',21=>'LO2',30=>'SG1',31=>'SG1',32=>'SG1',40=>'SF1',50=>'LF1',60=>'SG2',70=>'LL1'] as $id=>$text) orderingAssertSame($text,$m[$id]['text']??null,'Gruppenkennzeichen '.$id);
orderingAssertSame(false,isset($m[80]),'Ohne Gruppe keine erfundene Zuordnung');
orderingAssertSame('Individueller Titel',$m[31]['title'],'Titel bleibt im Tooltip');
orderingAssertSame($original,$blocks,'Keine Änderung an gespeicherten Daten');
foreach ([90=>'Teilladung 1',91=>'Komplettladung 1',92=>'Teil- und Komplettladung 1'] as $id=>$label) orderingAssertSame($label,$m[$id]['text'],'Ausgeschriebene Transportgruppen');
$units=[['parent'=>['id'=>1,'block_code'=>'logistics.services','is_enabled'=>0],'children'=>[]],['parent'=>['id'=>2,'block_code'=>'logistics.services'],'children'=>[]]];
orderingAssertSame([2=>['text'=>'LO1','title'=>'Logistik-Leistungen']],Markers::markers([],$units),'Deaktivierte Gruppen zählen nicht');
orderingAssertSame([],Markers::markers([],[]),'Leeres Angebot');
echo "PASS: Gruppenkürzel, Zählung je Art, bestehende Struktur, Unterpunkte/Bedingungen, freie Titel, deaktivierte Gruppen und unveränderte Daten.\n";
