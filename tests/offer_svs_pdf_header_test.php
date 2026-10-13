<?php
declare(strict_types=1);
require __DIR__.'/offer_svs_pdf_spacing_test.php';

$divider='pdf-row-divider-cell';
$headers=['Warenwert','Tarif'];
$rows=[['bis € 2.500,00','€ 2,30'],['bis € 5.000,00','€ 4,60'],['über € 5.000,00','auf Anfrage']];
$data=['scale_headers'=>$headers,'scale_rows'=>$rows,'scale_rows_touched'=>true];
foreach(['block_code','code'] as $identity){
    $block=[$identity=>'surcharge.svs','title'=>'Individuelle Versicherung','config_json'=>'{"editor":"scale"}'];
    $html=$adapter->render($block,$data);
    $assert($html===App\Views\OfferBlockRenderer::structuredHtml($block,$data),'SVS output paths differ.');
    $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
    $assert($xp->query('//table')->length===1,'SVS must retain one table and natural column widths.');
    $assert($xp->query('//thead/tr[2]/td/hr[contains(@class,"pdf-row-divider")]')->length===1,'Missing SVS header divider.');
    $assert($xp->query('//thead/tr[1]/th')->length===2,'Divider must be directly below header.');
    $assert($xp->query('//th[contains(@class,"pdf-table-numeric")]')->item(0)->textContent==='Tarif','Tariff header alignment lost.');
    $assert($xp->query('//td[contains(@class,"pdf-table-numeric")]')->length===3,'Tariffs including text must align right.');
    foreach($rows as $r=>$row)foreach($row as $c=>$value)$assert($xp->query('//tbody/tr/td')->item($r*2+$c)->textContent===$value,'Changed SVS value.');
    $assert($adapter->render($block,['scale_headers'=>$headers,'scale_rows'=>[]])==='','Empty SVS emits a line.');
}
foreach(['custom.scale','custom.text.lvs_versicherung'] as $code){
    $assert(!str_contains($adapter->render(['block_code'=>$code,'config_json'=>'{"editor":"scale"}'],$data),$divider),'Divider escaped SVS scope.');
}
if($out=getenv('SVS_HEADER_PDF_DIR')){
    if(!is_dir($out))mkdir($out,0700,true);
    $css=(new App\Views\ViewRenderer())->render('offers/pdf/styles',[
        'settings'=>['font_size_heading'=>12],'marginLeft'=>15,'marginRight'=>15,
        'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2,
    ]);
    foreach(['short'=>$rows,'long'=>array_fill(0,90,['über € 300.000,00','auf Anfrage – individuelle Vereinbarung für diese Versicherungssumme'])] as $case=>$values){
        $pageCounts=[];
        foreach(['before','after'] as $version){
            $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-svs-header-mpdf','default_font'=>'dejavusans']);
            $pdf->simpleTables=true;
            $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
            $table=$version==='before'?(new App\Tenancy\TenantOfferPdfTable())->renderGrid($headers,$values,false,true):$adapter->render(['block_code'=>'surcharge.svs'],['scale_headers'=>$headers,'scale_rows'=>$values]);
            $pdf->WriteHTML('<h2>SVS-Versicherung</h2>'.$table.'<p>Alle Angaben je Sendung.</p>');
            $pageCounts[]=$pdf->page;
            $pdf->Output($out.'/'.$case.'-'.$version.'.pdf',Mpdf\Output\Destination::FILE);
        }
        $assert($pageCounts[0]===$pageCounts[1],'SVS divider changed page count: '.$case);
    }
}
echo "PASS: SVS header position, both PDF paths, numeric alignment, retained values, renamed blocks and scope.\n";
