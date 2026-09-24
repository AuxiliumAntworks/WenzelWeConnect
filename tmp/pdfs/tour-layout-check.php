<?php
require __DIR__.'/../../tests/support/offer_freight_spot_bootstrap.php';
$tour = ['title'=>'Regionale Verteiltour', 'start_location'=>'Startlager Werndorf', 'end_location'=>'Endlager Graz', 'rate'=>'85', 'unit'=>'hour', 'start_at'=>'2026-09-24T08:00', 'end_at'=>'2026-09-24T12:00', 'description'=>'Anlieferung nach telefonischer Vereinbarung.',
'loading'=>[['kind'=>'area','country'=>'AT','area'=>'Werndorf'],['kind'=>'area','country'=>'AT','area'=>'Graz Süd']],
'unloading'=>[['kind'=>'area','country'=>'AT','area'=>'Graz Zentrum'],['kind'=>'area','country'=>'AT','area'=>'Graz Nord']]];
$html = App\Views\OfferFreightSpotRenderer::html(['spot_tours'=>[$tour]]);
$pdf = new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-tour-pdf', 'format'=>'A4', 'default_font'=>'Helvetica', 'default_font_size'=>10, 'simpleTables'=>true, 'packTableData'=>false, 'useSubstitutions'=>false]);
$pdf->shrink_tables_to_fit = 1;
$pdf->use_kwt = false;
$pdf->WriteHTML($html);
$pdf->Output(__DIR__.'/tour-layout-check.pdf', 'F');
