<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;
function customCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$base=['quantity'=>'2','loading_unit_code'=>'CUSTOM','dimensions'=>'160 × 100 cm','height_cm'=>'120','weight_kg'=>'400','price'=>'85'];
$labels=['CUSTOM'=>'Sonderformat','SPECIAL_CAT'=>'Sonderformat · 150 × 100 cm','EUR'=>'Europalette · 120 × 80 cm'];
$post=['spot_ltl_relations'=>[['sender_zip'=>'8401','recipient_zip'=>'80331','positions'=>[$base+['loading_unit_custom_name'=>"  Transportgestell · A & <B>\n Österreich  "],$base+['loading_unit_custom_name'=>'Holzkiste']]]]];
$rows=Spot::rowsFromPost($post,$labels);
customCheck($rows[0]['loading_unit_custom_name']==='Transportgestell · A & <B> Österreich','Freitext normalisieren');
customCheck($rows[1]['loading_unit_custom_name']==='Holzkiste','Eigener Name je Position');
customCheck($rows[0]['loading_unit_label']==='Sonderformat' && $rows[0]['loading_unit_code']==='CUSTOM','Katalogdaten erhalten');
customCheck(Spot::normalizeRows(json_decode(json_encode($rows),true))===$rows,'JSON/Normalisierung verlustfrei');
customCheck(Renderer::loadingLines($rows[0])===['Transportgestell · A & <B> Österreich','160 × 100 cm'],'Freitext und Maße getrennt');
foreach ([false,true] as $unitPrice) {
 $data=['spot_rows'=>$rows,'spot_show_unit_prices_pdf'=>$unitPrice];$html=Renderer::html($data);
 customCheck(str_contains($html,'Transportgestell · A &amp; &lt;B&gt; Österreich') && !str_contains($html,'Sonderformat'),'PDF escaped eigener Name');
 customCheck(substr_count($html,'160 × 100 cm')===2,'Maße erhalten');
 $original=$rows;foreach($original as &$r)unset($r['loading_unit_custom_name']);unset($r);
 customCheck(Spot::totalPrice($rows[0])===Spot::totalPrice($original[0]),'Preis erhalten');
 customCheck(str_contains(Renderer::plain($data),'Transportgestell · A & <B> Österreich'),'Textausgabe eigener Name');
}
foreach (['','   ',['invalid']] as $name) {
 $row=Spot::rowsFromPost(['spot_ltl_relations'=>[['positions'=>[$base+['loading_unit_custom_name'=>$name]]]]],$labels)[0];
 customCheck(!isset($row['loading_unit_custom_name']) && Renderer::loadingLines($row)[0]==='Sonderformat','Leer/ungültig fällt auf Sonderformat zurück');
}
$row=Spot::rowsFromPost(['spot_ltl_relations'=>[['positions'=>[array_replace($base,['loading_unit_code'=>'EUR','loading_unit_custom_name'=>'Manipuliert'])]]]],$labels)[0];
customCheck(!isset($row['loading_unit_custom_name']) && Renderer::loadingLines($row)[0]==='Europalette','Standardlademittel ignoriert Fremdbezeichnung');
$row=Spot::rowsFromPost(['spot_ltl_relations'=>[['positions'=>[array_replace($base,['loading_unit_code'=>'SPECIAL_CAT','loading_unit_custom_name'=>str_repeat('Ä',200),'dimensions'=>''])]]]],$labels)[0];
customCheck(mb_strlen($row['loading_unit_custom_name'])===180 && Renderer::loadingLines($row)[1]==='150 × 100 cm','Katalogname erkennt Sonderformat, Länge begrenzt, Maße bleiben');
echo "SPOT custom name parser, JSON roundtrip, PDF/text, escaping and fallback passed\n";
