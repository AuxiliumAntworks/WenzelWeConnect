<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$prepared=json_decode(file_get_contents(getenv('PALLET_TIER_PREPARED') ?: '/private/tmp/weconnect-pallet-tiers-20261013/prepared.json'),true,512,JSON_THROW_ON_ERROR);
$group=array_values($prepared['groups'])[0];
$html=App\Views\OfferFreightPdfRenderer::html($prepared);
if(substr_count($html,'class="pdf-table-numeric"')!==count($group['zones'])*(count($group['rows'])+1) || str_contains($html,'Zone CH-')) throw new RuntimeException('Wrong price/header alignment or destination heading.');
$out=getenv('PALLET_TIER_PDF_DIR') ?: '/private/tmp/weconnect-pallet-tiers-20261013/pdf';if(!is_dir($out))mkdir($out,0777,true);
$mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>15,'margin_bottom'=>15]);
$mpdf->WriteHTML('<style>body { font-family: dejavusans; font-size: 10pt; } table.data{border-collapse:collapse;width:100%;} table.data th,table.data td{padding:2mm;border-bottom:0.1mm solid #dddddd;} table.data th{font-weight:bold;} .muted{color:#666;} .pdf-table-numeric{text-align:right;}</style>');
$mpdf->WriteHTML($html);$mpdf->Output($out.'/palettenstaffeln.pdf','F');
$pdf=new App\Pdf\SimplePdf(15,15,20,20,'Helvetica');
$headers=[App\Services\OfferFreightPdfDataService::firstColumnLabel($group)];foreach($group['zones']as$zone)$headers[]=$zone['label'];
$rows=[];foreach($group['rows']as$id=>$row){$values=[$row['label']];foreach($group['zones']as$key=>$zone)$values[]=App\Views\TextDisplay::price((float)$group['cells'][$id][$key]['price']);$rows[]=$values;}
$columns=count($group['zones']);$pdf->table($headers,$rows,[80,...array_fill(0,$columns,428/$columns)],7.2,10,range(1,$columns));file_put_contents($out.'/palettenstaffeln-simple.pdf',$pdf->output());
echo "Destination PDFs: standard HTML matrix and SimplePdf table, all prices and aligned destination headings rendered\n";
