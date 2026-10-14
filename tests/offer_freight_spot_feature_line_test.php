<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Views\OfferFreightSpotRenderer as Renderer;
use App\Services\OfferFreightSpotService as Spot;
$assert=static function(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);};
$count=0;
foreach(['ltl','piecegut','ftl'] as $type) foreach([false,true] as $prices) foreach(range(0,31) as $mask) {
    $row=['spot_type'=>$type,'relation_uid'=>'relation-one','quantity'=>'2','loading_unit_label'=>'Palette <Test>','weight_kg'=>'400','price'=>'85','description'=>'Hinweis <Kunde>'];
    foreach(['adr','b2c','aviso','pallet_exchange','tail_lift'] as $i=>$key)$row[$key]=(string)(($mask>>$i)&1);
    $data=['spot_rows'=>[$row,array_replace($row,['loading_unit_label'=>'Zweites Lademittel'])],'spot_show_unit_prices_pdf'=>$prices,'spot_show_ltl_relation_total_price_pdf'=>true];
    $html=Renderer::html($data);
    $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
    $cells=$xp->query('//td[contains(concat(" ",@class," ")," spot-feature-line ")]');
    $assert($cells->length===1,'Exactly one feature line per relation with two positions required.');
    $cell=$cells->item(0);$columns=$prices?4:3;
    $assert((int)$cell->getAttribute('colspan')===$columns,'Relation features must span the full position table.');
    $assert(strpos($html,'spot-feature-line')>strpos($html,'Zweites Lademittel'),'Relation features must follow all loading units.');
    if($type!=='ftl')$assert(strpos($html,'spot-feature-line')<strpos($html,'Gesamtpreis der Relation'),'Relation features must precede its total.');
    $plain=Renderer::plain($data);
    $assert(strpos($plain,'Leistungsmerkmale:')>strpos($plain,'Zweites Lademittel'),'Fallback features must follow all loading units.');
    $assert($cell->getElementsByTagName('br')->length===1,'Only the separate label may break before the feature values.');
    $expected=Spot::relationOptionLines($row);
    $assert(str_contains($cell->textContent,implode(' · ',$expected)),'Feature values/order changed.');
    foreach($expected as $text)$assert(substr_count(Renderer::plain($data),$text)===1,'Fallback repeats or loses a relation feature.');
    $assert($xp->query('//th[normalize-space(.)="Leistungsmerkmale"]')->length===0,'Old feature column remains.');
    foreach($xp->query('//table[thead]//tr') as $tr){
        $actual=0;foreach($tr->childNodes as $node)if($node instanceof DOMElement && in_array($node->tagName,['td','th'],true))$actual+=max(1,(int)$node->getAttribute('colspan'));
        $assert($actual===$columns,'Inconsistent table geometry.');
    }
    $assert(str_contains($html,'Palette &lt;Test&gt;') && str_contains($html,'Hinweis &lt;Kunde&gt;'),'Escaping or description lost.');
    $assert(str_contains($html,'340,00 EUR'),'Price accounting changed.');
    $count++;
}
$assert(!str_contains(Renderer::html(['spot_rows'=>[]]),'spot-feature-line'),'Empty data gained features.');
$assert(!str_contains(Renderer::html(['spot_rows'=>[['spot_type'=>'other','quantity'=>'1','description'=>'Unverändert']]]),'spot-feature-line'),'Unrelated transport type changed.');
echo "SPOT feature line: $count multi-position relation/option/price combinations passed.\n";
// Distinct saved relations on the same route keep their own feature line,
// even though the existing renderer suppresses repeated address headers.
foreach(['ltl','piecegut','ftl'] as $type) {
    $first=['spot_type'=>$type,'relation_uid'=>'one','quantity'=>'1','loading_unit_label'=>'Palette','price'=>'100','adr'=>'0'];
    $second=array_replace($first,['relation_uid'=>'two','adr'=>'1']);
    $data=['spot_rows'=>[$first,array_replace($first,['loading_unit_label'=>'Gitterbox']),$second,array_replace($second,['loading_unit_label'=>'Industriepalette'])]];
    $html=Renderer::html($data);$plain=Renderer::plain($data);
    $assert(substr_count($html,'class="spot-feature-line"')===2,$type.': distinct stored relations merged.');
    $assert(substr_count($plain,'Leistungsmerkmale:')===2,$type.': fallback relation boundaries lost.');
    foreach([$html,$plain] as $output) {
        $assert(substr_count($output,'kein Gefahrengut (ADR)')===1 && substr_count($output,'Gefahrengut (ADR)')===2,'Independent relation values changed.');
        $assert(str_contains($output,'400,00 EUR'),'Position totals changed.');
    }
    if($type==='ftl') {
        unset($first['relation_uid'],$second['relation_uid']);
        $data=['spot_rows'=>[$first,$second]];
        $assert(substr_count(Renderer::plain($data),'Leistungsmerkmale:')===2,'Legacy FTL relations merged in fallback.');
    }
}
echo "Independent same-route and legacy FTL relation boundaries passed.\n";
