<?php
declare(strict_types=1);
require __DIR__.'/support/offer_warehouse_bootstrap.php';
use App\Views\OfferBlockRenderer;
use App\Tenancy\TenantOfferPdfTable;
use App\Tenancy\TenantOfferPdfScale;
$check=static function(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); };
$headers=['von','bis','Tarif'];
$rows=[['Ab 2,00 m','bis 4,00 m','€ 0,00 je Lademittel'],['Ab 4,01 m','bis 6,00 m','€ 45,70 je Lademittel'],['Ab 6,01 m','bis 13,60 m','auf Anfrage, Tagespreis'],['','',''],['ab & länger','&bis','Individuelle Vereinbarung für sehr lange Lademittel & zusätzliche Leistungen']];
foreach(['table','scale'] as $kind)foreach(['surcharge.length','custom.unrelated'] as $code)foreach(['block_code','code'] as $key){
 $block=[$key=>$code,'title'=>'Umbenannte Tabelle','config_json'=>json_encode(['editor'=>$kind])];
 $data=[$kind.'_headers'=>$headers,$kind.'_rows'=>$rows];
 $adapter=$kind==='table'?new TenantOfferPdfTable():new TenantOfferPdfScale();
 foreach([OfferBlockRenderer::structuredHtml($block,$data),$adapter->render($block,$data)] as $outputIndex=>$html){
  $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath=new DOMXPath($dom);
  foreach($xpath->query('//tr') as $tr)foreach($tr->childNodes as $i=>$cell){
   if(!$cell instanceof DOMElement)continue;
   $check(str_contains($cell->getAttribute('class'),'pdf-table-numeric')===($i===2),'Global PDF tariff column alignment differs.');
  }
  $expected=$kind==='scale'&&$outputIndex===0?array_values(array_filter($rows,static fn($row)=>implode('',$row)!=='')):$rows;
  foreach($expected as $r=>$row)foreach($row as $c=>$value)$check($xpath->query('//td')->item($r*3+$c)->textContent===$value,'Saved value changed: '.$kind.' / '.$outputIndex.' / '.$r.' / '.$c);
 }
 $plain=OfferBlockRenderer::structuredPlain($block,$data);
 $check(str_contains($plain,'€ 0,00 je Lademittel')&&str_contains($plain,'auf Anfrage, Tagespreis'),'Fallback lost tariff values.');
}
echo "PASS: Length tariff alignment, both editors/output paths, stable codes, zero/empty/long values, escaping, unrelated columns and fallback.\n";
