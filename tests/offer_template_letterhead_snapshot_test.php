<?php
declare(strict_types=1);
// Existing renderer regression provides a complete, synthetic, immutable PDF stand.
require __DIR__.'/tenant_offer_pdf_document_test.php';
$path=getenv('LETTERHEAD_EVIDENCE_DIR');
if($path && is_file($path.'/captured-asset.json')){
    $stand['assets']['letterhead']=json_decode(file_get_contents($path.'/captured-asset.json'),true,512,JSON_THROW_ON_ERROR);
}else{
    $paper=new Mpdf\Mpdf();$paper->WriteHTML('<div style="position:absolute;left:15mm;top:5mm">JAHRESOFFERTE TESTBRIEFPAPIER</div>');$paper->AddPage();$paper->WriteHTML('<div style="position:absolute;left:15mm;top:5mm">FOLGESEITEN TESTBRIEFPAPIER</div>');$bytes=$paper->Output('','S');
    $stand['assets']['letterhead']=['mime_type'=>'application/pdf','size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'content_base64'=>base64_encode($bytes),'template_id'=>1,'tenant_id'=>1];
}
$captured=$sign($stand);$binary=$renderer->render($captured);
documentAssert($guard->calls===0,'Historical letterhead render consulted live state');
if($path)file_put_contents($path.'/tenant-captured.pdf',$binary);
echo "PASS: tenant renderer consumes captured first/following background without live queries.\n";
