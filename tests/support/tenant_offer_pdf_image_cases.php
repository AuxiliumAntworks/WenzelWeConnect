<?php
// Only in the guarded disposable MariaDB fixture; no real customer/contact files.
$pdo->exec('ALTER TABLE customers ADD customer_logo_path VARCHAR(500)');
$pdo->exec('ALTER TABLE wenzel_contacts ADD photo_path VARCHAR(500),ADD signature_svg_path VARCHAR(500)');
$root=sys_get_temp_dir().'/tenant-pdf-images-'.bin2hex(random_bytes(8));
foreach(['storage/customers/logos','storage/contacts/photo','storage/contacts/signature'] as $directory)mkdir($root.'/'.$directory,0700,true);
$suffix='20260922090000-'.str_repeat('a',32);
$logo='storage/customers/logos/customer-logo-'.$suffix.'.png';
$photo='storage/contacts/photo/photo-'.$suffix.'.png';
$signature='storage/contacts/signature/signature-'.$suffix.'.svg';
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="30" height="10"><path d="M1 1L20 8" stroke="#000000"/></svg>';
file_put_contents($root.'/'.$logo,$png);file_put_contents($root.'/'.$photo,$png);file_put_contents($root.'/'.$signature,$svg);
$pdo->prepare('UPDATE customers SET customer_logo_path=? WHERE id=1')->execute([$logo]);
$pdo->prepare('UPDATE wenzel_contacts SET photo_path=?,signature_svg_path=? WHERE id=11')->execute([$photo,$signature]);
$pdo->exec("UPDATE wenzel_contacts SET photo_path='/outside/unassigned.png' WHERE id=12");
$input=['offer'=>['tenant_id'=>$w,'id'=>1,'customer_id'=>1],'offer_contact_assignments'=>[['contact_id'=>11]]];
$service=new App\Tenancy\TenantOfferPdfImages($pdo,$root);
$capture=static function(array $input)use($service,$pdo,$w):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $service->capture($w,$input);}finally{$pdo->rollBack();}
};
try{
 $first=$capture($input);
 repairAssert(base64_decode($first['customer_logo']['content_base64'])===$png,'Customer logo bytes not captured');
 repairAssert(isset($first['contacts'][11]['signature'])&&!isset($first['contacts'][12]),'Explicit image assignment not respected');
 repairAssert(!isset($first['contacts'][11]['photo']['path']),'File path leaked');
 $pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=11");$fails(fn()=>$capture($input));
 $pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,11)");
 $shared=$input;$shared['offer']['customer_id']=2;repairAssert($capture($shared)['customer_logo']===null,'Shared customer without profile rejected');
 $bad=$input;$bad['offer']['customer_id']=99999;$fails(fn()=>$capture($bad));
 $jpg=preg_replace('/\.png$/','.jpg',$logo);file_put_contents($root.'/'.$jpg,$png);
 $pdo->prepare('UPDATE customers SET customer_logo_path=? WHERE id=1')->execute([$jpg]);$fails(fn()=>$capture($input));
 $pdo->prepare('UPDATE customers SET customer_logo_path=? WHERE id=1')->execute([$logo]);
 unlink($root.'/'.$photo);symlink($root.'/'.$logo,$root.'/'.$photo);$fails(fn()=>$capture($input));unlink($root.'/'.$photo);file_put_contents($root.'/'.$photo,$png);
 file_put_contents($root.'/'.$signature,'<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.invalid/private.png"/></svg>');
 try{$external=$capture($input);repairAssert(!str_contains(base64_decode($external['contacts'][11]['signature']['content_base64']),'https:'),'External SVG resource survived');}catch(DomainException){}
 file_put_contents($root.'/'.$signature,str_replace('20 8','25 9',$svg));
 $changed=$capture($input);
 repairAssert($changed['contacts'][11]['signature']['sha256']!==$first['contacts'][11]['signature']['sha256'],'Signature byte change missing');
 echo "PDF image capture: explicit contact selection, customer relation, revoked contact, MIME mismatch, symlink rejection, self-contained SVG and content changes passed.\n";
}finally{
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iterator as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
