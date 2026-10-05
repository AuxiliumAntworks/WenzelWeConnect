<?php
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/378_tender_trash.sql')) as $sql)$pdo->exec($sql);
// Independent synthetic sysadmin; earlier revocation cases intentionally remove grants.
$trashActor=(int)$pdo->query('SELECT MAX(id)+1 FROM users')->fetchColumn();
$trashRole=(int)$pdo->query("SELECT id FROM roles WHERE code='sysadmin' LIMIT 1")->fetchColumn();
repairAssert($trashRole>0,'Synthetic sysadmin role missing');
$pdo->prepare("INSERT INTO users(id,status) VALUES(?,'active')")->execute([$trashActor]);
$pdo->prepare('INSERT INTO user_roles(user_id,role_id) VALUES(?,?)')->execute([$trashActor,$trashRole]);
$trashService=new App\Tenancy\TenantTenderTrash($pdo);
$trashWorkspace=new App\Tenancy\TenantTenderWorkspace($pdo);
$trashChange=static function(int $tender,bool $restore)use($trashService,$trashWorkspace,$w,$trashActor):void{
 $row=$trashWorkspace->find($trashActor,$w,$tender,false,true);
 $trashService->change($trashActor,$w,$tender,$restore,App\Tenancy\TenantTenderWorkspace::version($row),bin2hex(random_bytes(16)));
};
$trashData=$data;$trashData['title']='Synthetic trash approval';$trashData['status_code']='draft';
$trashTender=$service->save($trashActor,$w,0,1,'',bin2hex(random_bytes(16)),$trashData);
$docs->store($trashActor,$w,$trashTender,App\Tenancy\TenantTenderWorkspace::version($trashWorkspace->find($trashActor,$w,$trashTender)),bin2hex(random_bytes(16)),'trash-approval.txt','final','Unchanged approval bytes');
$trashRound=$approval->request($trashActor,$w,$trashTender,$approval->version($trashActor,$w,$trashTender),bin2hex(random_bytes(16)),'any',[$trashActor]);
$trashBefore=$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$trashRound)->fetch();
$trashChange($trashTender,false);
$blocked(fn()=>$approval->current($trashActor,$w,$trashTender),'Hidden approval readable');
$trashChange($trashTender,true);
repairAssert($trashBefore===$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$trashRound)->fetch(),'Trash changed persisted pending approval');
repairAssert($approval->decide($trashActor,$w,$trashTender,$trashRound,$approval->version($trashActor,$w,$trashTender),bin2hex(random_bytes(16)),'approved','Synthetic restore')==='approved','Restored pending approval cannot complete');
$beforePackage=$approval->approvedDownload($trashActor,$w,$trashTender,$trashRound);
$beforeParent=$pdo->query('SELECT * FROM tenders WHERE id='.$trashTender)->fetch();
$beforeApproved=$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$trashRound)->fetch();
$trashChange($trashTender,false);
$blocked(fn()=>$approval->approvedDownload($trashActor,$w,$trashTender,$trashRound),'Hidden approved package accessible');
$trashChange($trashTender,true);
$afterPackage=$approval->approvedDownload($trashActor,$w,$trashTender,$trashRound);
$readPackage=static function(array $package)use($root):array{
 $file=$root.'/trash-package.zip';file_put_contents($file,$package['bytes']);$zip=new ZipArchive();repairAssert($zip->open($file)===true,'Trash ZIP unavailable');
 $entries=[];for($i=0;$i<$zip->numFiles;$i++)$entries[$zip->getNameIndex($i)]=$zip->getFromIndex($i);$zip->close();unlink($file);return $entries;
};
repairAssert($readPackage($beforePackage)===$readPackage($afterPackage),'Restore changed approved package names or bytes');
repairAssert($beforeParent===$pdo->query('SELECT * FROM tenders WHERE id='.$trashTender)->fetch(),'Trash altered tender business state');
repairAssert($beforeApproved===$pdo->query('SELECT * FROM tenant_tender_approvals WHERE id='.$trashRound)->fetch(),'Trash altered historical approval content or hash');
echo "Tender trash approval: pending decision resumes, approved package and historical fingerprints survive restore unchanged.\n";
