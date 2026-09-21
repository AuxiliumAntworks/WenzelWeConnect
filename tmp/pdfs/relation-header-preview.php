<?php
require __DIR__.'/../../tests/support/offer_freight_spot_bootstrap.php';
require_once __DIR__.'/../../vendor/autoload.php';
$base = ['sender_stops'=>[['country'=>'AT','zip'=>'8401','city'=>'Kalsdorf','name'=>'Muster Absender','street'=>'Werkstraße 1']], 'recipient_stops'=>[['country'=>'DE','zip'=>'80331','city'=>'München','name'=>'Muster Empfänger','street'=>'Zielstraße 2']], 'quantity'=>'1','weight_kg'=>'350','price'=>'150','loading_unit_label'=>'Europalette','loading_type'=>'rear'];
$pdf = new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-relation-pdf', 'default_font'=>'Helvetica']);
foreach (['ltl','ftl'] as $index=>$type) {
    if ($index) $pdf->AddPage();
    $row = $base + ['spot_type'=>$type,'relation_uid'=>'a'];
    if ($type === 'ftl') $row['loading_unit_label']='Standard-Planentrailer';
    $copy = array_replace($row,['relation_uid'=>$type==='ftl'?'a':'b','quantity'=>'2','price'=>'240','weight_kg'=>'750','loading_unit_label'=>$type==='ftl'?'Megatrailer':'Sonderformat','description'=>'Abweichende Frachtdetails der zweiten Position','adr'=>'1']);
    $different = array_replace($row,['relation_uid'=>'c','recipient_stops'=>[['country'=>'DE','zip'=>'10115','city'=>'Berlin','name'=>'Weiteres Ziel']]]);
    $pdf->WriteHTML('<h2>'.strtoupper($type).' – gleiche Relation, weitere Frachtposition</h2>'.\App\Views\OfferFreightSpotRenderer::html(['spot_rows'=>[$row,$copy,$different],'spot_show_unit_prices_pdf'=>true]));
}
$pdf->Output(__DIR__.'/relation-header-preview.pdf','F');
