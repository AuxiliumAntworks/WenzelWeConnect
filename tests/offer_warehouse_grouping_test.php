<?php
declare(strict_types=1);
require __DIR__.'/offer_warehouse_multiple_pdf_test.php';
$html=$composer->compose($fixture)['body_html'];
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
$groups=$xp->query('//div[@class="warehouse-location-group"]');
warehousePdfAssert($groups->length===4,'Each selected location must own one group');
$expected=[['Lager Werndorf','werndorf@example.invalid','07:00–12:00'],['Lager St. Michael','geschlossen','08:00–12:00'],['Externes Lager Nord','Teststraße 8','09:00–15:00'],['Externes Lager Süd','Musterweg 12']];
foreach($groups as $i=>$group){
 foreach($expected[$i] as $text)warehousePdfAssert(str_contains($group->textContent,$text),'Wrong location ownership: '.$text);
 warehousePdfAssert($xp->query('./div[@class="warehouse-location-details"]',$group)->length===1,'Details must share one continuous side line');
 warehousePdfAssert(!str_contains($group->textContent,'Verfügbar ab:')&&!str_contains($group->textContent,'Trocken & sicher'),'General information attached to a location');
}
warehousePdfAssert($xp->query('//table[@class="warehouse-delivery-hours"]/tr/td[@class="warehouse-delivery-day"]')->length===4,'Weekdays must occupy their own column');
warehousePdfAssert($xp->query('//table[@class="warehouse-delivery-hours"]/tr/td[@class="warehouse-delivery-windows"]')->length===4,'Every weekday needs its aligned windows');
$empty=$data;$empty['warehouse']['warehouse_locations']=[['name'=>'Ohne Details','show_order_email'=>false,'show_booking_email'=>false]];
$empty['warehouse']['warehouse_external_locations']=[];
$emptyHtml=App\Views\OfferWarehouseRenderer::pdfHtml($empty['warehouse'],$fixture['warehouse_catalog']);
warehousePdfAssert(str_contains($emptyHtml,'Ohne Details')&&!str_contains($emptyHtml,'warehouse-location-details'),'Empty location must not get an empty side line');
warehousePdfAssert($guard->calls===0,'Grouping queried the live database');
echo "PASS: correct location ownership, one details group per location, separate weekday/windows columns, general information outside groups, empty details omitted.\n";
