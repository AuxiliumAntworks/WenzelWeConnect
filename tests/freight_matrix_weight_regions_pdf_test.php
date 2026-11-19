<?php
declare(strict_types=1);
require __DIR__.'/freight_wp_native_pdf_test.php';
$parsed=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_weight_regions.tsv'),'GW');
$lines=[];
foreach($parsed['rows'] as $i=>$row)foreach($row['prices'] as $zone=>$price){
    $lines[]=freightPdfLine(['price_row_id'=>7000+$i,'row_sort_order'=>$i+1,'row_label'=>$row['label'],'from_text'=>$row['label'],'pallet_count'=>1,'zone_id'=>8000+$zone,'zone_number'=>$zone,'zone_name'=>$parsed['metadata']['zone_labels'][$zone],'zone_sort_order'=>$zone,'net_price'=>$price]);
}
$prepared=App\Services\OfferFreightPdfDataService::prepare($lines,120);
$group=array_values($prepared['groups'])[0];
contactRoleAssert(count($group['rows'])===2&&end($group['rows'])['label']==='bis 200 kg','Additional PDF row missing or out of order.');
$html=App\Views\OfferFreightPdfRenderer::html($prepared);
// Nutzerauftrag 12.11.2026: Kopf „Zone <Nummer>“, Gebiets-Freitext in eigener rechtsbündiger Zeile „Gebiet“ (5 Kopf + 5 Gebiet + 10 Preise).
contactRoleAssert(str_contains($html,'>Steiermark Rest<')&&str_contains($html,'>Gebiet<')&&str_contains($html,'>Zone 2<')&&!str_contains($html,'Zone Graz')&&substr_count($html,'class="pdf-table-numeric"')===20,'Additional HTML label/alignment missing.');
$out=getenv('MATRIX_VISUAL_DIR') ?: sys_get_temp_dir().'/weconnect-weight-regions-pdf';
if(!is_dir($out))mkdir($out,0700,true);
$mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
$mpdf->WriteHTML('<style>table.data{border-collapse:collapse;width:100%;}table.data th,table.data td{padding:2mm;border-bottom:0.1mm solid #ddd;}.pdf-table-numeric{text-align:right;}</style>'.$html);
$mpdf->Output($out.'/weight-regions.pdf','F');
$GLOBALS['wpNativeRows']=['blocks'=>[$block],'freight'=>$lines];
file_put_contents($out.'/weight-regions-native.pdf',$renderNativePdf());
foreach(['weight-regions.pdf','weight-regions-native.pdf'] as $name){
    exec('pdftotext -layout '.escapeshellarg($out.'/'.$name).' -',$textLines,$code);
    $text=implode("\n",$textLines);unset($textLines);
    contactRoleAssert($code===0&&preg_match('/bis 200 kg\s+19,77\s+20,30\s+33,34\s+40,69\s+43,68/u',$text)===1 && !str_contains($text, '1/2 Pal.'),'Additional row text or unchanged prices missing in '.$name.': '.$text);
}
echo "Region weight PDF: actual native offer renderer and HTML renderer preserve weight rows and unchanged prices and right alignment\n";
