<?php
declare(strict_types=1);

$stageClass=getenv('TENANT_OFFER_CUSTOMER_LETTER_CAPTURE_CLASS_PATH');
if(is_string($stageClass)&&$stageClass!=='')require_once $stageClass;
$pdo->exec('CREATE TABLE customer_documents(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,offer_id INT UNSIGNED NULL,tenant_id INT UNSIGNED NULL,document_type VARCHAR(20),title VARCHAR(100)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE customer_document_attachments(document_id INT UNSIGNED,attachment_document_id INT UNSIGNED,sort_order INT,PRIMARY KEY(document_id,attachment_document_id)) ENGINE=InnoDB');
$insert=$pdo->prepare('INSERT INTO customer_documents VALUES(?,?,?,?,?,?)');
foreach([
    [21,1,1,$w,'letter','Own letter'],
    [22,2,4,$g,'letter','Foreign letter'],
    [23,1,6,$w,'letter','Hidden letter'],
    [24,1,1,null,'letter','Unowned letter'],
    [25,1,3,$w,'letter','Other offer letter'],
    [31,1,null,$w,'upload','Own attachment'],
    [32,2,null,$w,'upload','Historical same-tenant customer attachment'],
    [33,2,null,$g,'upload','Foreign tenant attachment'],
    [34,1,null,null,'upload','Unowned attachment'],
    [35,1,null,$w,'letter','Wrong type attachment'],
] as $row)$insert->execute($row);
$link=$pdo->prepare('INSERT INTO customer_document_attachments VALUES(?,?,?)');
$link->execute([21,32,1]);$link->execute([21,31,2]);
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,1,'offers','action.offers.documents.download',1)")->execute([$w]);
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try{
    $reader=new App\Tenancy\TenantOfferCustomerLetterCapture($pdo);
    $capture=static fn(int $offer,int $id,int $actor=1,?int $tenant=null)=>$reader->withSnapshot($actor,$tenant??$w,$offer,$id,
        static function(array $document,array $attachments)use($pdo):array{
            repairAssert($pdo->inTransaction(),'Verified letter snapshot ended before consumer');
            return ['document'=>$document,'attachments'=>$attachments];
        });
    $own=$capture(1,21);
    repairAssert((int)$own['document']['id']===21 && array_map(static fn(array $d):int=>(int)$d['id'],$own['attachments'])===[32,31], 'Letter or same-tenant historical attachments changed');
    $reject=static function(callable $call):void{try{$call();}catch(DomainException){return;}throw new RuntimeException('Expected customer letter denial');};
    $_ENV['TENANT_OFFER_READS']='0';$reject(fn()=>$capture(1,21));$_ENV['TENANT_OFFER_READS']='1';
    foreach([[1,0],[1,22],[4,22],[6,23],[1,24],[3,25],[1,31]] as [$offer,$id])$reject(fn()=>$capture($offer,$id));
    $reject(fn()=>$capture(1,21,1,$g));
    foreach([33,34,35,999] as $bad){$link->execute([21,$bad,3]);$reject(fn()=>$capture(1,21));$pdo->prepare('DELETE FROM customer_document_attachments WHERE document_id=21 AND attachment_document_id=?')->execute([$bad]);}
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.download',0)");$reject(fn()=>$capture(1,21));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$capture(1,21));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$capture(1,21));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$capture(1,21));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    $sysadmin=$capture(4,22,3,$g);repairAssert((int)$sysadmin['document']['id']===22,'Sysadmin without membership denied');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$capture(4,22,3,$g));$pdo->exec('DELETE FROM roles WHERE id=90');
    try{$reader->withSnapshot(1,$w,1,21,static function():never{throw new RuntimeException('Synthetic renderer failure');});throw new LogicException('Expected renderer failure');}
    catch(RuntimeException $error){repairAssert($error->getMessage()==='Synthetic renderer failure','Renderer failure changed');}
    try{$reader->withSnapshot(1,$w,1,21,static function()use($pdo):void{$pdo->exec("UPDATE customer_documents SET title='Changed' WHERE id=21");});throw new LogicException('Expected read-only write denial');}
    catch(PDOException $error){repairAssert((string)$pdo->query('SELECT title FROM customer_documents WHERE id=21')->fetchColumn()==='Own letter','Read-only consumer changed document');}
    repairAssert(!$pdo->inTransaction(),'Letter read snapshot remained open');
    echo "Offer customer letter capture: offer/tenant/attachment, historical same-tenant, live rights, account and Sysadmin passed.\n";
}finally{
    foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
    $pdo->exec('DROP TABLE customer_document_attachments');$pdo->exec('DROP TABLE customer_documents');
    $pdo->prepare("DELETE FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=1 AND action_code='action.offers.documents.download'")->execute([$w]);
}
