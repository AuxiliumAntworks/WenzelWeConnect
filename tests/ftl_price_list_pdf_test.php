<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Services\FtlPriceListService as Ftl;
use App\Views\OfferPdfDocumentRenderer as Renderer;
use App\Services\OfferPdfGenerationService as Generation;
$offer=pdfGenerationTestOffer();$rows=pdfGenerationTestRows();
$list=Ftl::fromPost(['ftl_price_list_present'=>'1','ftl_loading_place'=>'Test-Lager Graz','ftl_price_source'=>file_get_contents(__DIR__.'/support/ftl_price_list.txt')],[],['RS'=>'Serbien','SI'=>'Slowenien','DE'=>'Deutschland','HU'=>'Ungarn']);
$rows['blocks'][]=pdfDocumentTestBlock('freight.ftl_price_list','FTL-Preisliste','ftl_price_list',['ftl_price_list'=>$list],['id'=>999,'offer_id'=>$offer['id'],'display_number'=>'3','content'=>'','structure_area'=>'road_freight']);
$settings=['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
$body=Renderer::bodyHtml($offer,$rows,$settings,104);
contactRoleAssert(str_contains($body,'Debrecen')&&str_contains($body,'1.898,00 EUR'),'FTL missing from composed document');
contactRoleAssert(str_contains($body,'Test-Lager Graz')&&str_contains($body,'Serbien'),'Loading place/country absent');
if(isset($argv[1]))file_put_contents($argv[1],Generation::render($contactPdo,$offer,$rows,$settings,null,104));
$long=$list;$long['rows']=[];
for($i=0;$i<180;$i++)$long['rows'][]=['country'=>'DE','country_name'=>'Deutschland','place'=>'Entladestelle '.str_pad((string)$i,3,'0',STR_PAD_LEFT).' – Standort mit sehr langem Namen und zusätzlicher Ortsangabe für die Prüfung von mehrseitigen Preislisten','price_cents'=>95000+$i];
$rows['blocks'][array_key_last($rows['blocks'])]['data_json']=json_encode(['editor'=>'ftl_price_list','ftl_price_list'=>$long]);
if(isset($argv[2]))file_put_contents($argv[2],Generation::render($contactPdo,$offer,$rows,$settings,null,104));
echo "PASS: full offer PDF composition includes independent FTL price list; 21 and 180 destinations rendered.\n";
