<?php
declare(strict_types=1);
require __DIR__.'/work/vendor/autoload.php';
$fixture=json_decode(file_get_contents(__DIR__.'/pdf-fixture.json'),true,512,JSON_THROW_ON_ERROR);
$fontDir=__DIR__.'/work/storage/fonts/montserrat';
$config=['tempDir'=>__DIR__.'/pdf-cache','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'montserrat','default_font_size'=>10,'simpleTables'=>true];
$config['fontDir']=array_merge((new Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'],[$fontDir]);
$config['fontdata']=(new Mpdf\Config\FontVariables())->getDefaults()['fontdata']+['montserrat'=>['R'=>'Montserrat-Regular.ttf','B'=>'Montserrat-Bold.ttf','I'=>'Montserrat-Italic.ttf','BI'=>'Montserrat-BoldItalic.ttf']];
$report=[];
foreach($fixture as $variant=>$maps){
 $tenant=$maps[0]['tenant_id'];
 $stand=['tenant_id'=>$tenant,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>$tenant,'customer_id'=>1]],'design'=>['tenant_id'=>$tenant,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
 'parties'=>['recipient'=>['id'=>1,'name'=>'Synthetischer Kunde Müller & Söhne'],'customer'=>['id'=>1,'name'=>'Synthetischer Kunde Müller & Söhne']],
 'assets'=>['maps'=>$maps],'pdf_settings'=>['tenant_id'=>$tenant,'source'=>'wenzel_offer_settings','values'=>(new ReflectionClass(App\Tenancy\TenantOfferPdfSettings::class))->getConstant('DEFAULTS')]];
 $prepared=(new App\Tenancy\TenantOfferPdfMapPages())->prepare($stand);
 $pdf=new Mpdf\Mpdf($config);
 foreach($prepared as $map)App\Services\AddressMapPdfService::write($pdf,$map['map'],$map['png'],false,$map['width_mm'],$map['colors']);
 $pdf->SetTitle('Synthetischer Dateipfadvergleich');$pdf->SetAuthor('WeConnect Test');
 $pdf->Output(__DIR__.'/pdf/capture-'.$variant.'.pdf','F');
 $report[$variant]=['pages'=>$pdf->page,'rows'=>count($prepared[0]['map']['rows']),'width_mm'=>$prepared[0]['width_mm'],'colors'=>$prepared[0]['colors']];
}
if($report['before']!==$report['after'])throw new RuntimeException('PDF page geometry differs');
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
