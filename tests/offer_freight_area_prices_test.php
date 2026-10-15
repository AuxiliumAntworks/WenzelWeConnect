<?php
declare(strict_types=1);
if (getenv('FREIGHT_BASELINE')) require getenv('FREIGHT_BASELINE').'/app/Views/OfferFreightSpotRenderer.php';
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Views\OfferFreightSpotRenderer as R;
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$make=static fn(string $type,string $id,string $price):array=>['spot_type'=>$type,'relation_uid'=>$id,'quantity'=>'1','price'=>$price,'loading_unit_label'=>$id,'sender_zip'=>$id,'description'=>'Position '.$id];
$rows=[$make('ltl','L1','200'),$make('piecegut','L2','80'),$make('ftl','F1','500'),$make('ftl','F2','100')];
$count=0;
foreach(['compact','legacy'] as $layout)foreach([[0,1,2,3],[2,3,0,1],[0,2,1,3]] as $order)foreach(range(0,31) as $flags){
 $ordered=array_map(static fn($i)=>$rows[$i],$order);
 $data=['spot_rows'=>$ordered,'spot_pdf_price_settings_v2'=>true,'spot_pdf_total_settings_v1'=>true,
 'spot_show_ltl_unit_prices_pdf'=>(bool)($flags&1),'spot_show_ftl_unit_prices_pdf'=>(bool)($flags&2),
 'spot_show_ltl_total_price_pdf'=>(bool)($flags&4),'spot_show_ftl_total_price_pdf'=>(bool)($flags&8),
 'spot_show_ltl_relation_total_price_pdf'=>(bool)($flags&16)];
 $html=R::html($data,null,$layout);$plain=R::plain($data);
 foreach(['html'=>$html,'plain'=>$plain] as $format=>$out){
  foreach(['ltl'=>['280,00 EUR',4],'ftl'=>['600,00 EUR',8]] as $category=>[$amount,$bit]){
   $check(substr_count($out,$amount)===(($flags&$bit)?1:0),$format.' category sum or checkbox changed');
   if(!($flags&$bit))continue;
   $last=-1;
   foreach($ordered as $i=>$row)if(($row['spot_type']==='ftl'?'ftl':'ltl')===$category)$last=$i;
   $priceAt=strpos($out,$amount);$lastAt=strpos($out,'Position '.$ordered[$last]['relation_uid']);
   $check($priceAt>$lastAt,$format.' total precedes its last relation');
   if(isset($ordered[$last+1]))$check($priceAt<strpos($out,'Position '.$ordered[$last+1]['relation_uid']),$format.' total escaped into another freight area');
  }
  $check(substr_count($out,'Gesamtpreis der Relation')===(($flags&16)?2:0),$format.' relation-total checkbox changed');
 }
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);$xp=new DOMXPath($dom);
 foreach(['280,00 EUR'=>4,'600,00 EUR'=>8] as $amount=>$bit){
  if(!($flags&$bit))continue;
  $strong=$xp->query('//strong[text()="'.$amount.'"]');
  $check($strong->length===1,'Category total must use the LTL bold price styling');
  $cell=$strong->item(0)->parentNode;
  $check(str_contains($cell->getAttribute('style'),'text-align:right') && str_contains($cell->textContent,'Gesamtpreis'),'Missing right-aligned price heading');
 }
 $count++;
}
// Explicit page breaks must follow the price of their freight area.
foreach(['before','after','both'] as $break){
 $data=['spot_rows'=>[array_replace($rows[0],['relation_page_break'=>$break]),$rows[2]]];
 $html=R::html($data);
 $at=strpos($html,'200,00 EUR');$next=strpos($html,'Fracht Komplettladung');
 $check($at<$next,'Price must remain in the LTL section');
 if($break!=='before')$check(strpos($html,'<!--WENZEL_PDF_PAGEBREAK-->',$at)<$next,'Price must precede its configured break-after');
}
$tour=['rate'=>'80','unit'=>'hour','start_at'=>'2026-10-15T08:00','end_at'=>'2026-10-15T10:00','title'=>'Tour Nord','description'=>'Tourhinweis Nord'];
$second=array_replace($tour,['rate'=>'90','title'=>'Tour Süd','description'=>'Tourhinweis Süd']);
$data=['spot_rows'=>[$rows[0],$rows[2]],'spot_tours'=>[$tour,$second]];
$html=R::html($data);
foreach(['160,00 EUR'=>'Nord','180,00 EUR'=>'Süd'] as $amount=>$side){
 $check(strpos($html,$amount)>strpos($html,'Tourhinweis '.$side),'Tour total must follow its own description');
 $check(str_contains($html,'<strong style="font-size:12.4pt;">'.$amount.'</strong>'),'Tour total must match the LTL typography');
}
$check(strpos($html,'500,00 EUR')<strpos($html,'Tour Nord'),'FTL total must precede tours');
$check(strpos($html,'160,00 EUR')<strpos($html,'Tour Süd'),'First tour total must precede second tour');
$open=array_replace($tour,['start_at'=>'','end_at'=>'']);
$check(!str_contains(R::html(['spot_tours'=>[$open]]),'Gesamtpreis Tour'),'Do not invent a total for a tariff without a duration');
echo "Freight-area prices: $count checkbox/layout/order combinations, page breaks and separate tour totals passed.\n";
