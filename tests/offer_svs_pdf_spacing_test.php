<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($path)) require $path;
    }
}, true, true);
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$amounts=['2.500,00','3.750,00','5.000,00','6.250,00','7.500,00','10.000,00','15.000,00','20.000,00','25.000,00','50.000,00','100.000,00','150.000,00','200.000,00','300.000,00'];
$sp=['2,84','4,33','5,69','7,10','8,64','11,37','16,38','21,31','26,32','46,97','77,86','111,21','142,11','170,53'];
$lp=['5,69','8,64','11,37','14,21','17,26','22,73','32,74','42,63','52,65','93,91','155,70','222,44','284,21','341,07'];
$rows=[];foreach($amounts as $i=>$amount)$rows[]=[$amount.' €',$sp[$i].' €',$lp[$i].' €'];
$data=['scale_headers'=>['Versicherungssumme bis EUR','Prämie SP in EUR','Prämie LP in EUR'],'scale_rows'=>$rows,'scale_rows_touched'=>true];
$adapter=new App\Tenancy\TenantOfferPdfScale();
foreach(['surcharge.svs','custom.text.lvs_versicherung','surcharge.fuel','custom.scale'] as $code){
    $block=['block_code'=>$code,'config_json'=>'{"editor":"scale"}'];
    $html=$adapter->render($block,$data);
    $legacy=App\Views\OfferBlockRenderer::structuredHtml($block,$data);
    $assert($html===$legacy,'PDF rendering paths differ: '.$code);
    $assert(str_contains($html,'data-rows-compact')===($code!=='custom.scale'),'Spacing escaped requested scope.');
    $plain=App\Views\OfferBlockRenderer::structuredPlain($block,$data);
    foreach($rows as $row)foreach($row as $cell){
        $assert(str_contains($html,$cell)&&str_contains($plain,$cell),'Lost value in HTML or plain fallback.');
    }
    $assert($adapter->render($block,['scale_headers'=>$data['scale_headers'],'scale_rows'=>[]])==='','Empty scale emits table.');
}
$block=['block_code'=>'surcharge.svs'];
$html=$adapter->render($block,$data);
$regular=(new App\Tenancy\TenantOfferPdfTable())->renderGrid($data['scale_headers'],$rows,false,false,false,true,[],true);
$assert(str_replace(' data-rows-compact','',$html)===$regular,'Other table markup changed.');
if(isset($argv[1])){
    $css=(new App\Views\ViewRenderer())->render('offers/pdf/styles',[
        'settings'=>['font_size_heading'=>12], 'marginLeft'=>15,'marginRight'=>15,
        'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2,
    ]);
    $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-svs-spacing-mpdf','default_font'=>'dejavusans']);
    $pdf->simpleTables=true;
    $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML('<h2>1.11 SVS-Versicherung – Vorher</h2>'.$regular);
    $pdf->AddPage();
    $pdf->WriteHTML('<h2>1.11 SVS-Versicherung – Nachher</h2>'.$html);
    $pdf->AddPage();
    $long=$data;
    $long['scale_headers']=['Versicherungssumme bis EUR','Prämie SP in EUR'];
    $long['scale_rows']=array_fill(0,90,['300.000,00 €','Auf Anfrage – individuelle Vereinbarung für diese Versicherungssumme']);
    $long['scale_rows'][0]=['0,00 €',''];
    $pdf->WriteHTML('<h2>Umbruch / lange Texte / zwei Spalten</h2>'.$adapter->render($block,$long));
    $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
}
echo "PASS: SVS scope, both HTML paths, preserved table markup/values, plain fallback and empty scale.\n";
