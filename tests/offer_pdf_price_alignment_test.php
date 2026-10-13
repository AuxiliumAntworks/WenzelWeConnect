<?php
declare(strict_types=1);
require __DIR__.'/support/offer_warehouse_bootstrap.php';
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$cases=[
 ['surcharge.fuel',['Dieselpreise von','bis','Aufschlag'],['€ 1,000','€ 1,081','0%'],true],
 ['surcharge.length',['von','bis','Tarif'],['Ab 2,00 m','bis 4,00 m','€ 32,20 je Lademittel'],true],
 ['surcharge.additional_costs',['Art','Ladezeit','Tarif'],['Teilladung','1 Stunde frei','jede weitere Stunde € 65,-'],true],
 ['custom.text.lade_entladebedingungen',['Ladungsmenge','Tarif'],['Ab 7 Paletten','auf Anfrage'],true],
 ['custom.text.lvs_versicherung',['Versicherungssumme bis EUR','Prämie SP in EUR','Prämie LP in EUR'],['2.500,00 €','2,84 €','5,69 €'],true],
 ['custom.pricing',['Leistung','Preis je Einheit'],['Sonderleistung','0,00 EUR'],true],
 ['custom.pricing',['Leistung','Aufpreis / Hinweis'],['Sonderleistung','auf Anfrage'],true],
 ['custom.notes',['Leistung','Hinweis'],['Sonderleistung','Langer beschreibender Hinweis'],false],
 ['custom.notes',['Unternehmen','Kostenstelle'],['Beispiel & Co.','Verwaltung'],false],
];
foreach(['table','scale'] as $kind)foreach($cases as [$code,$headers,$row,$align]){
 $block=['block_code'=>$code,'title'=>'Geänderter Titel','config_json'=>json_encode(['editor'=>$kind])];
 if(App\Services\OfferBlockEditorRegistry::kind($block)!==$kind)continue;
 $data=[$kind.'_headers'=>$headers,$kind.'_rows'=>[$row]];
 $adapter=$kind==='table'?new App\Tenancy\TenantOfferPdfTable():new App\Tenancy\TenantOfferPdfScale();
 foreach([App\Views\OfferBlockRenderer::structuredHtml($block,$data),$adapter->render($block,$data)] as $html){
  $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
  foreach($xp->query('//th') as $i=>$cell)$check(str_contains($cell->getAttribute('class'),'pdf-table-numeric')===($align&&($i===count($headers)-1||$headers[$i]==='Prämie SP in EUR')),'Header alignment: '.$code);
  foreach($xp->query('//td') as $i=>$cell){$check($cell->textContent===$row[$i],'Changed value: '.$code);$check(str_contains($cell->getAttribute('class'),'pdf-table-numeric')===($align&&($i===count($headers)-1||$headers[$i]==='Prämie SP in EUR')),'Value alignment: '.$code);}
 }
}
// A full-width continuation note remains left aligned while the percentage column is right aligned.
$html=App\Views\OfferBlockRenderer::structuredHtml(['block_code'=>'surcharge.fuel','config_json'=>'{"editor":"scale"}'],['scale_headers'=>['von','bis','Aufschlag'],'scale_rows'=>[['1','2','0%'],['je weitere € 0,035 ein weiteres % Zuschlag','','']]]);
$check(str_contains($html,'<td class="data-cell-flush-left">je weitere € 0,035 ein weiteres % Zuschlag</td>'),'Full-width fuel note alignment changed.');
echo "PASS: Final PDF price/tariff columns, headers, both editors/paths, zero/text values, unrelated text columns and fuel note.\n";
