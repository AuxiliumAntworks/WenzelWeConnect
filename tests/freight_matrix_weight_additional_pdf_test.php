<?php
declare(strict_types=1);
require __DIR__.'/freight_wp_native_pdf_test.php';
$parsed=App\Services\FreightMatrixImportSelection::validate(file_get_contents(__DIR__.'/fixtures/freight_matrix_weight_additional.tsv'),'GW');
$lines=[];
foreach($parsed['rows'] as $i=>$row)foreach($row['prices'] as $zone=>$price){
    $lines[]=freightPdfLine(['price_row_id'=>7000+$i,'row_sort_order'=>$i+1,'row_label'=>$row['label'],'from_text'=>$row['label'],'pallet_count'=>1,'zone_id'=>8000+$zone,'zone_number'=>$zone,'zone_name'=>'Zone '.$zone,'zone_sort_order'=>$zone,'net_price'=>$price]);
}
$prepared=App\Services\OfferFreightPdfDataService::prepare($lines,120);
$group=array_values($prepared['groups'])[0];
contactRoleAssert(count($group['rows'])===22&&end($group['rows'])['label']==='je weitere 100 kg','Additional PDF row missing or out of order.');
$html=App\Views\OfferFreightPdfRenderer::html($prepared);
contactRoleAssert(str_contains($html,'je weitere 100 kg')&&substr_count($html,'class="pdf-table-numeric"')===115,'Additional HTML label/alignment missing.');
$out=getenv('MATRIX_VISUAL_DIR') ?: sys_get_temp_dir().'/weconnect-weight-additional-pdf';
if(!is_dir($out))mkdir($out,0700,true);
$mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
$mpdf->WriteHTML('<style>table.data{border-collapse:collapse;width:100%;}table.data th,table.data td{padding:2mm;border-bottom:0.1mm solid #ddd;}.pdf-table-numeric{text-align:right;}</style>'.$html);
$mpdf->Output($out.'/weight-additional.pdf','F');
$GLOBALS['wpNativeRows']=['blocks'=>[$block],'freight'=>$lines];
file_put_contents($out.'/weight-additional-native.pdf',$renderNativePdf());
foreach(['weight-additional.pdf','weight-additional-native.pdf'] as $name){
    exec('pdftotext -layout '.escapeshellarg($out.'/'.$name).' -',$textLines,$code);
    $text=implode("\n",$textLines);unset($textLines);
    contactRoleAssert($code===0&&preg_match('/je weitere 100 kg\s+10,25\s+0,00\s+12,35\s+14,50\s+20,99/u',$text)===1,'Additional row text or unchanged prices missing in '.$name.': '.$text);
}
echo "Weight additional PDF: actual native offer renderer and HTML renderer preserve final row, 5 prices incl. zero and right alignment\n";
