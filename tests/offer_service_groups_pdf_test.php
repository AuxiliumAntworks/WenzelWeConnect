<?php
declare(strict_types=1);
require __DIR__.'/support/offer_logistics_pdf_bootstrap.php';
use App\Services\OfferBlockOrderingService as Ordering;
use App\Services\OfferPdfGenerationService as Generation;
use App\Views\OfferPdfDocumentRenderer as Document;
use App\Services\OfferPdfDocumentService as Pdf;
$parent=logisticsPdfBlock(100,'logistics.services','1',0,[],['title'=>'Stückgut','service_group_kind'=>'piece_goods','service_group_order'=>10]);
$warehouse=logisticsPdfBlock(200,'logistics.services','2',0,[],['title'=>'Lagerlogistik','service_group_kind'=>'warehouse','service_group_order'=>20]);
$blocks=[$parent,
 logisticsPdfBlock(110,'custom.text.charge','1.1',100,[],['title'=>'Treibstoffzuschlag','content'=>pdfGenerationTestText('Individuell vereinbart: 4,75 %.'),'service_group_id'=>100,'service_group_order'=>20]),
 logisticsPdfBlock(120,'terms.conditions','3',100,[],['title'=>'Offert- und Übernahmebedingungen','content'=>pdfGenerationTestText('Bedingungen ausschließlich für Stückgut.'),'service_group_id'=>100,'service_group_order'=>30,'service_group_terms'=>1]),
 $warehouse,
 logisticsPdfBlock(210,'custom.text.lvs_versicherung','2.1',200,[],['title'=>'LVS-Versicherung','content'=>pdfGenerationTestText('Vereinbarte LVS-Prämie: EUR 27,35.'),'service_group_id'=>200,'service_group_order'=>10,'document_sort_order'=>160,'library_structure_area_key'=>'charges_surcharge']),
 logisticsPdfBlock(230,'surcharge.swap_fees','2.3',200,[],['title'=>'Tauschgebühren','content'=>pdfGenerationTestText('EUR 3,00 pro Europalette.'),'service_group_id'=>200,'service_group_order'=>30,'document_sort_order'=>120,'library_structure_area_key'=>'charges_surcharge']),
 logisticsPdfBlock(220,'terms.conditions','4',200,[],['title'=>'Offert- und Übernahmebedingungen','content'=>pdfGenerationTestText('Bedingungen ausschließlich für Lagerlogistik.'),'service_group_id'=>200,'service_group_order'=>20,'service_group_terms'=>1]),
];
$blocks=Ordering::prepareInstances($blocks);$offer=pdfGenerationTestOffer();
$rows=['blocks'=>$blocks,'freight'=>[]];
$html=Document::bodyHtml($offer,$rows,[],102);
orderingAssertSame([230,210],array_column(\App\Services\OfferLogisticsContextService::pdfChildren($blocks,$warehouse),'id'),'PDF reverted central order inside warehouse group.');
orderingAssertSame(1,substr_count($html,'EUR 3,00 pro Europalette.'),'Swap fee content is missing or duplicated.');
contactRoleAssert(strpos($html,'Tauschgebühren')<strpos($html,'LVS-Versicherung'),'PDF must place swap fees before LVS insurance.');
foreach(['Individuell vereinbart: 4,75 %.','Vereinbarte LVS-Prämie: EUR 27,35.','Bedingungen ausschließlich für Stückgut.','Bedingungen ausschließlich für Lagerlogistik.'] as $text)orderingAssertSame(1,substr_count($html,$text),'Fehlender/doppelter PDF-Inhalt: '.$text);
contactRoleAssert(strpos($html,'Treibstoffzuschlag')<strpos($html,'LVS-Versicherung')&&strpos($html,'LVS-Versicherung')<strpos($html,'Bedingungen ausschließlich für Stückgut.'),'Leistungsblöcke und Bedingungen vermischt.');
contactRoleAssert(str_contains($html,'Offert- und Übernahmebedingungen – Stückgut')&&str_contains($html,'Offert- und Übernahmebedingungen – Lagerlogistik'),'Bedingungen ohne Leistungsbezeichnung.');
// A drag into a legacy heading must not require conversion or duplicate PDF content.
$legacyParent=logisticsPdfBlock(300,'logistics.services','1',0,[],['title'=>'Bisherige Logistik-Leistungen']);
$legacyBlocks=[$legacyParent,
 logisticsPdfBlock(301,'custom.text.charge','1.1',300,[],['title'=>'Zugeordneter Treibstoff','content'=>pdfGenerationTestText('Bestehender Preis bleibt 47,91 EUR.'),'service_group_id'=>300,'service_group_order'=>10]),
 logisticsPdfBlock(302,'terms.conditions','2',300,[],['title'=>'Offert- und Übernahmebedingungen','content'=>pdfGenerationTestText('Bisherige Bedingungen bleiben erhalten.'),'service_group_id'=>300,'service_group_order'=>20,'service_group_terms'=>1]),
];
$legacyBlocks=Ordering::prepareInstances($legacyBlocks);
$legacyHtml=Document::bodyHtml($offer,['blocks'=>$legacyBlocks,'freight'=>[]],[],102);
foreach(['Bestehender Preis bleibt 47,91 EUR.','Bisherige Bedingungen bleiben erhalten.'] as $text)orderingAssertSame(1,substr_count($legacyHtml,$text),'Altgruppen-PDF fehlt/doppelt: '.$text);
contactRoleAssert(str_contains($legacyHtml,'Offert- und Übernahmebedingungen – Bisherige Logistik-Leistungen'),'Altgruppenbedingungen ohne Gruppentitel.');
if(!empty($argv[2]))file_put_contents($argv[2],Generation::render($contactPdo,$offer,['blocks'=>$legacyBlocks,'freight'=>[]],['font_family'=>'dejavusans'],null,102));
$pdf=Generation::render($contactPdo,$offer,$rows,['font_family'=>'dejavusans'],null,102);
contactRoleAssert(str_starts_with($pdf,'%PDF-'),'PDF-Erzeugung fehlgeschlagen.');
if(!empty($argv[1]))file_put_contents($argv[1],$pdf);
echo "PASS: Leistungsgruppen im bestehenden PDF-Renderer; Zusatzbausteine genau einmal; Bedingungen gesammelt und beschriftet; mPDF-Ausgabe.\n";
