<?php
// Synthetic byte fixtures only; this tests capture, not PDF rendering or importability.
$pdo->exec('ALTER TABLE offer_companies ADD letterhead_path VARCHAR(500)');
$root=sys_get_temp_dir().'/tenant-pdf-assets-'.bin2hex(random_bytes(8));
mkdir($root.'/storage/offer-company-letterheads',0700,true);
$path='storage/offer-company-letterheads/company-1-offer-20260922090000.pdf';
$bytes="%PDF-1.7\nsynthetic letterhead A\n%%EOF";file_put_contents($root.'/'.$path,$bytes);
$service=new App\Tenancy\TenantOfferPdfAssets($pdo,$root);
$offer=['tenant_id'=>$w,'offer_company_id'=>1];
$design=['tenant_id'=>$w,'values'=>App\Tenancy\TenantDesignCatalog::defaults()];
$design['values']['logo']=App\Tenancy\TenantDesignCatalog::logo('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#000000"/></svg>','image/svg+xml');
$capture=static function(bool $enabled=true)use($pdo,$service,$w,$offer,$design):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $service->capture($w,$offer,$design,$enabled);}finally{$pdo->rollBack();}
};
try{
 repairAssert($capture()['letterhead']===null,'Missing company letterhead used a fallback');
 $pdo->prepare('UPDATE offer_companies SET letterhead_path=? WHERE id=1')->execute([$path]);
 $first=$capture();
 repairAssert($capture(false)['letterhead']===null,'Disabled letterhead still captured');
 repairAssert(base64_decode($first['letterhead']['content_base64'],true)===$bytes&&$first['letterhead']['sha256']===hash('sha256',$bytes),'Letterhead bytes or hash changed');
 repairAssert($first['design_logo']['mime_type']==='image/svg+xml'&&!isset($first['letterhead']['path']),'Logo capture or path exclusion failed');
 file_put_contents($root.'/'.$path,str_replace(' A',' B',$bytes));
 repairAssert($capture()['letterhead']['sha256']!==$first['letterhead']['sha256']&&base64_decode($first['letterhead']['content_base64'])===$bytes,'File replacement not detected or old snapshot changed');
 foreach(['https://example.invalid/file.pdf','/etc/passwd','storage/offer-company-letterheads/company-2-offer-20260922090000.pdf','storage/offer-company-letterheads/../private.pdf'] as $bad){
  $pdo->prepare('UPDATE offer_companies SET letterhead_path=? WHERE id=1')->execute([$bad]);$fails($capture);
  repairAssert($capture(false)['letterhead']===null,'Disabled stale path was accessed');
 }
 $pdo->prepare('UPDATE offer_companies SET letterhead_path=? WHERE id=1')->execute([$path]);
 unlink($root.'/'.$path);file_put_contents($root.'/outside.pdf',$bytes);symlink($root.'/outside.pdf',$root.'/'.$path);$fails($capture);
 unlink($root.'/'.$path);$fails($capture);
 repairAssert($capture(false)['letterhead']===null,'Disabled missing letterhead blocked capture');
 file_put_contents($root.'/'.$path,'not PDF');$fails($capture);
 $large=fopen($root.'/'.$path,'wb');ftruncate($large,20*1024*1024+1);fclose($large);$fails($capture);
 file_put_contents($root.'/'.$path,$bytes);
 $pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='company' AND resource_id=1");$fails($capture);$fails(static fn()=>$capture(false));
 $pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('company',1,$w,1,NOW())");$capture();
 $pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='company' AND resource_id=1 AND tenant_id=$w");$fails($capture);
 echo "PDF asset capture: own-company path, immutable bytes/hash, inline logo, no fallback, URL/traversal/symlink/missing/invalid file rejection and explicit grants passed.\n";
}finally{
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iterator as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
