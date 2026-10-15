<?php
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/369_workflow_approval_requirements.sql')) as $sql)$pdo->exec($sql);
$pdo->exec("UPDATE offers SET status='draft',sent_at=NULL,approval_status='not_requested' WHERE id=1");
$pdo->exec('UPDATE users SET offer_approval_required=0 WHERE id=1');
$policy=new App\Services\ApprovalRequirementService($pdo);
repairAssert(!$policy->required(1,'offers',$w),'Offer exemption missing');
$package=new App\Tenancy\TenantOfferCustomerPackage($pdo,$root);
$snapshot=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->capture($w,1);
$candidate=['binary'=>'%PDF-1.4 Synthetic exempt customer offer','content_hash'=>hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))];
$pdo->beginTransaction();
try{
 $row=(new App\Tenancy\TenantOfferAccess($pdo))->offer(1,$w,1,'pdf.send',true);
 $binding=$package->bind(1,$w,1,'pdf.send',$row,$snapshot,$candidate);$pdo->commit();$package->committed();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$package->rollback();throw $e;}
repairAssert($binding['binary']===$candidate['binary']&&$pdo->query('SELECT archive_event FROM offer_documents WHERE id='.(int)$binding['document_id'])->fetchColumn()==='prepared','Exempt package falsely approved or bytes lost');
repairAssert($pdo->query('SELECT approval_status FROM offers WHERE id=1')->fetchColumn()==='not_requested','Exemption fabricated approval status');
$pdo->exec('UPDATE users SET offer_approval_required=1 WHERE id=1');
$pdo->beginTransaction();try{$fails(fn()=>$package->bind(1,$w,1,'pdf.send',$row,$snapshot,$candidate));}finally{$pdo->rollBack();$package->rollback();}
$pdo->exec('UPDATE users SET offer_approval_required=0 WHERE id=1');
$stale=$candidate;$stale['content_hash']=str_repeat('0',64);
$pdo->beginTransaction();try{try{$package->bind(1,$w,1,'pdf.send',$row,$snapshot,$stale);throw new RuntimeException('Stale candidate accepted');}catch(App\Tenancy\PermissionConflict){}}finally{$pdo->rollBack();$package->rollback();}
$render=static fn(int $a,int $t,int $o,string $action):array=>['binary'=>$candidate['binary'],'content_hash'=>(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($t,$o)];
$preparedPackages=new App\Tenancy\TenantOfferCustomerPackage($pdo,$root,$render);
$exemptTransport=new class implements App\Services\MailTransport {public array $messages=[];public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;return true;}};
$exemptDelivery=new App\Tenancy\TenantOfferDelivery($pdo,$root,$exemptTransport,packages:$preparedPackages);
$exemptKey=bin2hex(random_bytes(16));$exemptExpected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$exemptInput=['to'=>'synthetic@example.invalid','subject'=>'Exempt synthetic offer','body'=>'Local in-memory transport only.'];
repairAssert($exemptDelivery->send(1,$w,1,$exemptExpected,$exemptKey,$exemptInput)==='sent','Exempt draft delivery failed');
repairAssert($exemptDelivery->send(1,$w,1,$exemptExpected,$exemptKey,$exemptInput)==='sent'&&count($exemptTransport->messages)===1,'Exempt replay resent');
repairAssert($exemptTransport->messages[0]->attachments[0]['content']===$candidate['binary'],'Exempt delivery changed PDF');
repairAssert($pdo->query('SELECT approval_status FROM offers WHERE id=1')->fetchColumn()==='not_requested','Delivery fabricated approval');
repairAssert($package->prepare(1,$w,1,'pdf.send')===null,'Sent exempt PDF regenerated');
$pdo->beginTransaction();try{$sentRow=(new App\Tenancy\TenantOfferAccess($pdo))->offer(1,$w,1,'pdf.send',true);$sentSnapshot=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->capture($w,1);$stored=$package->bind(1,$w,1,'pdf.send',$sentRow,$sentSnapshot,null);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
repairAssert($stored['binary']===$candidate['binary'],'Sent exempt archive not preserved');
echo "Offer approval exemption: live personal policy, prepared PDF binding, no fabricated approval, stale-content denial and retained sent bytes passed.\n";
$pdfOutput=new App\Tenancy\TenantOfferPdfOutput($pdo,$root);
repairAssert($pdfOutput->hasPreparedPackage(1,$w,1,'pdf.open'),'Prepared PDF not detected');
repairAssert($pdfOutput->approved(1,$w,1)['binary']===$candidate['binary'],'PDF endpoint regenerated sent exempt package');
$links=new App\Tenancy\TenantOfferPublicLink($pdo,$root,packages:$preparedPackages);
$expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$link=$links->create(1,$w,1,$expected,bin2hex(random_bytes(16)),21,14);
repairAssert($links->publicGrantAccess($link['id'],hash('sha256',$link['token']),'127.0.0.1:8088','127.0.0.1','Synthetic')['bytes']===$candidate['binary'],'Exempt customer link changed PDF');
echo "Exempt customer-link download and frozen PDF output passed.\n";

// A customer may request another copy after acceptance; the accepted state and frozen bytes survive both delivery paths.
$pdo->exec("UPDATE offers SET status='accepted',approval_status='not_requested' WHERE id=1");
$acceptedExpected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$priorMessages=count($exemptTransport->messages);
repairAssert($exemptDelivery->send(1,$w,1,$acceptedExpected,bin2hex(random_bytes(16)),$exemptInput)==='sent', 'Accepted PDF resend failed');
repairAssert(count($exemptTransport->messages)===$priorMessages+1 && $exemptTransport->messages[$priorMessages]->attachments[0]['content']===$candidate['binary'], 'Accepted PDF resend changed the original bytes');
repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='accepted', 'PDF resend replaced accepted status');
$acceptedExpected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$acceptedLink=$links->create(1,$w,1,$acceptedExpected,bin2hex(random_bytes(16)),21,14);
$linkTransport=new class implements App\Services\MailTransport {public array $messages=[];public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;return true;}};
$linkDelivery=new App\Tenancy\TenantOfferPublicLinkDelivery($pdo,$root,$linkTransport);
repairAssert($linkDelivery->send(1,$w,1,$acceptedLink['id'],$acceptedLink['token'],$acceptedExpected,bin2hex(random_bytes(16)),'Accepted offer link','Synthetic accepted offer link.')==='sent', 'Accepted link resend failed');
repairAssert(count($linkTransport->messages)===1 && $pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='accepted', 'Link resend replaced accepted status');
echo "Accepted PDF and link resend retain accepted status and verified PDF bytes.\n";
