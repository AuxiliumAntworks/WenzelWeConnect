<?php
declare(strict_types=1);
require __DIR__.'/support/offer_warehouse_bootstrap.php';
require dirname(__DIR__).'/vendor/autoload.php';
$assert=static function(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);};
$compact=['surcharge.svs','surcharge.fuel','surcharge.length','custom.text.lvs_versicherung','custom.text.lade_entladebedingungen'];
foreach(array_merge($compact,['surcharge.additional_costs','custom.table']) as $code){
 foreach(['table','scale'] as $kind){
  $block=['block_code'=>$code,'title'=>'Individuell umbenannt','config_json'=>json_encode(['editor'=>$kind])];
  if(App\Services\OfferBlockEditorRegistry::kind($block)!==$kind)continue;
  $headers=['Stufe','Betrag'];$rows=[['0','0,00 €'],['Langer Text & sicher','auf Anfrage']];
  $data=[$kind.'_headers'=>$headers,$kind.'_rows'=>$rows];
  $legacy=App\Views\OfferBlockRenderer::structuredHtml($block,$data);
  $adapter=$kind==='table'?new App\Tenancy\TenantOfferPdfTable():new App\Tenancy\TenantOfferPdfScale();
  $html=$adapter->render($block,$data);
  $assert($html===$legacy,'HTML-Pfade unterscheiden sich: '.$code.'/'.$kind);
  $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
  foreach($xp->query('//table[tbody/tr/td]') as $table)$assert(str_contains($table->getAttribute('class'),'data-rows-compact')===in_array($code,$compact,true),'Tabellenkörper hat falschen Zeilenabstand: '.$code);
  $cells=array_map(fn($n)=>$n->textContent,iterator_to_array($xp->query('//td[not(contains(@class,"pdf-row-divider-cell"))]')));
  $assert($cells===array_merge(...$rows),'Werte oder Reihenfolge verändert.');
  $plain=App\Views\OfferBlockRenderer::structuredPlain($block,$data);
  foreach(array_merge(...$rows) as $v)$assert(str_contains($plain,$v),'Textfallback verliert Wert.');
 }
}
$data=['warehouse_modules'=>[
 ['type'=>'storage','title'=>'Erste','price_value'=>'0'],
 ['type'=>'storage','title'=>'INAKTIV','is_active'=>false],
 ['type'=>'storage','title'=>'Zweite','price_value'=>'12,50'],
 ['type'=>'storage','title'=>'Dritte'],
]];
$html=App\Views\OfferWarehouseRenderer::pdfHtml($data);
$body=preg_replace('/<thead>.*?<\/thead>/s','',$html);
$assert(substr_count($body,'<hr class="pdf-row-divider">')===2,'Trennlinien nur zwischen aktiven Zeilen.');
$assert(!str_contains($html,'INAKTIV'),'Inaktive Leistung sichtbar.');
$assert(str_contains($html,'<thead>')&&str_contains($html,'EUR 0')&&str_contains($html,'auf Anfrage'),'Kopf oder Preise verloren.');
foreach([[],[$data['warehouse_modules'][0]]] as $modules)$assert(!str_contains(preg_replace('/<thead>.*?<\/thead>/s','',App\Views\OfferWarehouseRenderer::pdfHtml(['warehouse_modules'=>$modules])),'pdf-row-divider'),'Leere/einzelne Liste hat Trennlinie im Tabellenkörper.');
echo "PASS: kompakte Zeilen beider PDF-Pfade, genaue Code-Abgrenzung, Tabellenkörper mit getrenntem Kopf, Werte/Plaintext und aktive Lagerzeilen.\n";
