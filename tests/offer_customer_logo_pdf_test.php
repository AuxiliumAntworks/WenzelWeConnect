<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';

use App\Services\OfferCustomerLogoService as Logo;

contactRoleAssert(Logo::limits()===['width'=>60.0,'height'=>18.0], 'Default dimensions');
foreach (['NaN','INF','0','-1','100000',[], '<style>'] as $invalid) {
    contactRoleAssert(Logo::limits([Logo::WIDTH_KEY=>$invalid,Logo::HEIGHT_KEY=>$invalid])===Logo::limits(), 'Unsafe dimension accepted');
}
$destination=getenv('WECONNECT_LOGO_TEST_OUTPUT')?:sys_get_temp_dir().'/weconnect-logo-pdf-test';
if(!is_dir($destination))mkdir($destination,0700,true);
$directory=dirname(__DIR__).'/storage/customers/logos';
if(!is_dir($directory))mkdir($directory,0700,true);
$path=$directory.'/synthetic-logo-'.bin2hex(random_bytes(6)).'.png';
register_shutdown_function(static function()use($path){if(is_file($path))unlink($path);});
$fixtures=['wide'=>[900,100],'square'=>[200,200],'tall'=>[100,600],'small'=>[30,10],'wide_svg'=>[900,100],'tall_svg'=>[100,600]];
foreach($fixtures as $shape=>[$width,$height]){
    $im=imagecreatetruecolor($width,$height);$color=imagecolorallocate($im,220,0,180);imagefill($im,0,0,$color);imagepng($im,$path);
    if(str_ends_with($shape,'_svg'))file_put_contents($path,'<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'"><rect width="'.$width.'" height="'.$height.'" fill="#dc00b4"/></svg>');
    $mime=str_ends_with($shape,'_svg')?'image/svg+xml':'image/png';
    $bytes=file_get_contents($path);
    $withLogo=$stand;unset($withLogo['sha256']);
    $withLogo['assets']['images']['customer_logo']=['content_base64'=>base64_encode($bytes),'size'=>strlen($bytes),'mime_type'=>$mime,'sha256'=>hash('sha256',$bytes)];
    $withLogo['pdf_settings']['customer_logo_limits']=Logo::limits();
    $logoOffer=$offer;$logoOffer['customer_logo_path']='storage/customers/logos/'.basename($path);
    $coverData=App\Services\OfferPdfDataService::coverData($logoOffer,...App\Services\OfferPdfDataService::coverContacts($logoOffer));
    foreach([false,true] as $separate){
        $mode=$separate?'separate':'combined';
        $tenant=(new App\Tenancy\TenantOfferPdfCover())->render($withLogo,'',$separate);
        $legacy=(new App\Views\ViewRenderer())->render('offers/pdf/cover',$coverData+[
            'offer'=>$logoOffer,'documentLabel'=>'Angebot','documentNumber'=>$logoOffer['offer_number'],'referenceOfferNumber'=>'',
            'introSeparate'=>$separate,'introContentHtml'=>'','combinedSignatureHtml'=>'','pageBreak'=>App\Views\OfferContentRenderer::pageBreakHtml(),
        ]);
        $normalized=str_replace(htmlspecialchars($path,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),'data:'.$mime.';base64,'.base64_encode($bytes),$legacy);
        contactRoleAssert($normalized===$tenant,'Cover paths differ for '.$shape.'/'.$mode);
        foreach(['legacy'=>$legacy,'tenant'=>$tenant] as $kind=>$html){
            $pdf=new Mpdf\Mpdf(['tempDir'=>$destination.'/mpdf','margin_top'=>35,'margin_left'=>20,'margin_right'=>20]);
            $pdf->SetCompression(false);
            $pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);
            $pdf->WriteHTML($html);
            $bytesOut=$pdf->Output('','S');file_put_contents($destination.'/'.$shape.'-'.$mode.'-'.$kind.'.pdf',$bytesOut);
            preg_match_all('~q\s+([\d.]+) 0 0 ([\d.]+) [\d.]+ [\d.]+ cm\s+/(?:I|FO)\d+ Do\s+Q~',$bytesOut,$images,PREG_SET_ORDER);
            contactRoleAssert(count($images)===1,'Expected one logo image '.$shape.'/'.$mode.'/'.$kind);
            $w=(float)$images[0][1]*25.4/72;$h=(float)$images[0][2]*25.4/72;
            if(str_ends_with($shape,'_svg')){
                preg_match('~/BBox \[0 0 ([\d.]+) -?([\d.]+)\]~',$bytesOut,$box);
                contactRoleAssert(count($box)===3,'SVG bounding box missing');$w*=(float)$box[1];$h*=(float)$box[2];
            }
            contactRoleAssert($w<=60.1&&$h<=18.1,'Logo exceeds limits: '.$w.' x '.$h);
            contactRoleAssert(abs($w/$h-$width/$height)<0.01,'Logo distorted');
            if(str_starts_with($shape,'wide'))contactRoleAssert(abs($w-60)<0.1,'Wide logo must use configured width');
            if(in_array($shape,['tall','tall_svg','square'],true))contactRoleAssert(abs($h-18)<0.1,'Tall/square logo must use configured height');
        }
    }
}
echo "PASS: actual mPDF image geometry, both cover layouts and PDF composers, wide/square/tall/small logos, safe numeric fallbacks.\n";
