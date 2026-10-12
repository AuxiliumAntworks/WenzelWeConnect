<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($path)) require $path;
    }
}, true, true);
$cases = json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
$renderer = new App\Views\ViewRenderer();
$css = $renderer->render('offers/pdf/styles', [
    'settings'=>['font_size_heading'=>16], 'marginLeft'=>15,'marginRight'=>15,
    'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2,
]);
$mpdf = new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-insurance-import-mpdf','default_font'=>'dejavusans']);
$mpdf->WriteHTML($css, Mpdf\HTMLParserMode::HEADER_CSS);
foreach (array_slice($cases,0,2) as $i=>$case) {
    if ($i) $mpdf->AddPage();
    $data=['scale_headers'=>$case['expectedHeaders'],'scale_rows'=>$case['expectedRows'],'scale_rows_touched'=>true];
    $block=['block_code'=>'custom.text.lvs_versicherung','config_json'=>'{"editor":"scale"}'];
    $html=(new App\Tenancy\TenantOfferPdfScale())->render($block,$data);
    $mpdf->WriteHTML('<h2>Versicherung - Importprüfung</h2><p>'.($i+2).' Spalten, isolierte Beispieldaten</p>'.$html);
}
$mpdf->Output($argv[2], Mpdf\Output\Destination::FILE);
echo "PASS: Existing PDF table renderer and stylesheet rendered with mPDF.\n";
