<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferBlockEditorRegistry as Registry;
use App\Views\OfferBlockRenderer;
use App\Tenancy\TenantOfferPdfTable;
use App\Tenancy\TenantOfferPdfScale;
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$rows=[['Sattelzug & Anhänger','90 Minuten frei','€ 95,00 / Stunde'],['Keine Zusatzkosten','0 Minuten','€ 0,00']];
foreach([
 ['block_code'=>'surcharge.additional_costs','title'=>'Wartekosten'],
 ['block_code'=>'custom.table','group_code'=>'costs_additional'],
 ['block_code'=>'custom.table','title'=>'Mehrkosten'],
 ['block_code'=>'custom.table','structure_area'=>'charges_extra'],
] as $identity){
 foreach(['table','scale'] as $kind){
  $block=$identity+['config_json'=>json_encode(['editor'=>$kind])];
  $data=[$kind.'_headers'=>['Art','Ladezeit','Tarif'],$kind.'_rows'=>$rows];
  $source=$data;$adapter=$kind==='table'?new TenantOfferPdfTable():new TenantOfferPdfScale();
  $html=OfferBlockRenderer::structuredHtml($block,$data);
  $assert($html===$adapter->render($block,$data),'Legacy/tenant spacing differs.');
  $assert(substr_count($html,'data-rows-compact')===2,'Separate header/body do not share compact style.');
  $assert(str_contains($html,'border-bottom:0.2mm solid #999'),'Header divider missing.');
  foreach($rows as $row)foreach($row as $cell)$assert(str_contains($html,htmlspecialchars($cell)),'Value lost.');
  $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
  $xpath=new DOMXPath($dom);
  foreach($xpath->query('//tr/*[self::td or self::th][1]') as $cell)$assert(str_contains($cell->getAttribute('class'),'data-cell-flush-left'),'First column is indented.');
  foreach($xpath->query('//tr/*[self::td or self::th][position()>1]') as $cell)$assert(!str_contains($cell->getAttribute('class'),'data-cell-flush-left'),'Other column spacing changed.');
  $assert($source===$data,'Stored data changed.');
 }
}
$assert(Registry::hasCompactPdfRows(['block_code'=>'surcharge.fuel']),'Fuel reference lost.');
$assert(!Registry::hasCompactPdfRows(['block_code'=>'custom.table','title'=>'Andere Tabelle']),'Unrelated table compacted.');
foreach(['surcharge.fuel','surcharge.length','custom.table'] as $code){
 foreach(['table','scale'] as $kind){
  $block=['block_code'=>$code,'title'=>'Andere Tabelle','config_json'=>json_encode(['editor'=>$kind])];
  if(Registry::kind($block)!==$kind)continue;
  $data=[$kind.'_headers'=>['Art','Ladezeit','Tarif'],$kind.'_rows'=>$rows];
  $adapter=$kind==='table'?new TenantOfferPdfTable():new TenantOfferPdfScale();
  foreach([OfferBlockRenderer::structuredHtml($block,$data),$adapter->render($block,$data)] as $html)$assert(!str_contains($html,'data-cell-flush-left'),'Unrelated table lost left padding.');
 }
}
echo "Additional costs spacing: table/scale, both PDF paths, legacy identities, values and unchanged unrelated scope passed.\n";
