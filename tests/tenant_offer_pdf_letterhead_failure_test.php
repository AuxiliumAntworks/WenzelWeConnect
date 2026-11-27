<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$asset=static fn(string $bytes):array=>['mime_type'=>'application/pdf','content_base64'=>base64_encode($bytes),'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
$renderer=new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-letterhead-failure');
$encrypted=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-encrypted-letterhead']);
$encrypted->SetProtection([], 'synthetic-reader-password', 'synthetic-owner-password');
$encrypted->WriteHTML('<p>Synthetischer geschützter Hintergrund</p>');
$variants=['broken'=>"%PDF-1.7\ntruncated synthetic content",'encrypted'=>$encrypted->Output('','S')];
foreach($variants as $name=>$bytes){
 $value=$stand;$value['assets']['letterhead']=$asset($bytes);
 $before=$contactPdo->queryCount;
 $actual=$renderer->render($sign($value));
 contactRoleAssert($contactPdo->queryCount===$before,'Letterhead failure caused live fallback queries');
 $file=tempnam(sys_get_temp_dir(),'weconnect-letterhead-failure-');file_put_contents($file,$bytes);
 try{$reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,$file,null);}finally{unlink($file);}
 foreach(['legacy'=>$reference,'tenant'=>$actual] as $kind=>$pdf){
  $reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-letterhead-failure-reader']);
  contactRoleAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf))===2,'Background failure changed document pages');
  if($output)file_put_contents($output.'/letterhead-'.$name.'-'.$kind.'.pdf',$pdf);
 }
 $foreign=$other;$foreign['assets']['letterhead']=$asset($bytes);$rejected=false;
 try{$renderer->render($sign($foreign));}catch(Throwable){$rejected=true;}
 contactRoleAssert($rejected,'Another tenant inherited Wenzel failure policy');
}
foreach(['hash','size','mime','stand','tenant'] as $caseName){
 $bad=$stand;$bad['assets']['letterhead']=$asset($variants['broken']);
 if($caseName==='hash')$bad['assets']['letterhead']['sha256']=str_repeat('0',64);
 if($caseName==='size')$bad['assets']['letterhead']['size']++;
 if($caseName==='mime')$bad['assets']['letterhead']['mime_type']='text/plain';
 if($caseName==='tenant')$bad['pdf_settings']['tenant_id']=9;
 $bad=$sign($bad);if($caseName==='stand')$bad['content']['offer']['title']='changed';
 $rejected=false;try{$renderer->render($bad);}catch(DomainException){$rejected=true;}
 contactRoleAssert($rejected,'Compatibility path bypassed '.$caseName.' integrity check');
}
$bad=$stand;$bad['content']['offer_block_instances'][0]['content']='{wenzel.unknown_variable}';
$rejected=false;try{$renderer->render($sign($bad));}catch(DomainException){$rejected=true;}
contactRoleAssert($rejected,'Body failure was swallowed as a background failure');
echo "PASS: Wenzel broken/encrypted letterhead uses existing background-free PDF, other tenants remain strict, no live reads, integrity/body failures still reject.\n";
