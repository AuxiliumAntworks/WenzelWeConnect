<?php
declare(strict_types=1);
use App\Tenancy\TenantCustomerDocumentMailImport;
$import=new TenantCustomerDocumentMailImport($pdo);$context=['actor'=>1,'tenant'=>$w,'workspace'=>'native','request'=>bin2hex(random_bytes(16))];
$file=['name'=>'Synthetischer Mailanhang.txt','mime'=>'text/plain','binary'=>"Synthetic attachment bytes\n"];
$created=[];
try {
    $id=$import->store($context,1,0,$file);$created[]=$id;$row=$access->document(1,$w,$id);
    $check($row['offer_id']===null&&(int)$row['tenant_id']===$w&&file_get_contents(App\Services\CustomerDocumentService::absoluteStoredPath($row))===$file['binary'],'WeMail attachment has exact bytes and explicit customer tenant');
    $before=$state();$check($import->store($context,1,0,$file)===$id&&$state()===$before,'WeMail attachment replay does not duplicate');
    $deny('changed imported bytes cannot reuse request',fn()=>$import->store($context,1,0,array_replace($file,['binary'=>'changed'])),App\Tenancy\PermissionConflict::class);
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.upload',0)");$deny('WeMail upload grant revoked',fn()=>$import->store($context,1,1,$file));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $global=array_replace($context,['actor'=>3,'request'=>bin2hex(random_bytes(16))]);$created[]=$import->store($global,1,0,$file);$check(count($created)===2,'Sysadmin imports without individual grants');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked Sysadmin mail import',fn()=>$import->store($global,1,1,$file));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('revoked Sysadmin mail import',fn()=>$import->store($global,1,1,$file));$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
    $directory=App\Services\CustomerDocumentService::storageRoot().'/1';$paths=glob($directory.'/*');sort($paths);
    $pdo->exec("CREATE TRIGGER fail_import BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic import audit failure'");
    $deny('import audit rolls back document',fn()=>$import->store($context,1,2,$file),RuntimeException::class);$pdo->exec('DROP TRIGGER fail_import');
    $after=glob($directory.'/*');sort($after);$check($paths===$after,'failed import removes physical file');
    $deny('old direct byte writer cannot bypass tenant',fn()=>App\Services\CustomerDocumentService::storeExternalBytes($pdo,1,'Bad.txt','text/plain','No tenant',1),RuntimeException::class);
} finally {
    foreach($created as $id){$row=$access->document(3,$w,$id);$path=App\Services\CustomerDocumentService::absoluteStoredPath($row);unlink($path);}
}
