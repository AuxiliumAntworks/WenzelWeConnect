<?php
// Runs after the complete synthetic offer workflow and public download fixture.
use App\Tenancy\{TenantOfferCustomerResponse,TenantOfferCustomerAcceptanceArchive,TenantOfferPdfRenderer,PermissionConflict};
use App\Services\OfferPdfArchiveService;

$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
foreach(['customer_response_status'=>'VARCHAR(30)','customer_response_reason'=>'TEXT','customer_response_at'=>'DATETIME','accepted_at'=>'DATETIME','rejected_at'=>'DATETIME'] as $column=>$type)$pdo->exec("ALTER TABLE offers ADD COLUMN IF NOT EXISTS $column $type NULL");
$pdo->exec('CREATE TABLE offer_customer_actions(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED,action_type VARCHAR(30),reason TEXT,customer_name TEXT,customer_email TEXT,ip_address TEXT,user_agent TEXT,created_at DATETIME,FOREIGN KEY(offer_id) REFERENCES offers(id)) ENGINE=InnoDB');
$archiveRoot=sys_get_temp_dir().'/weconnect-acceptance-files-'.bin2hex(random_bytes(6));mkdir($archiveRoot,0700);
$http=['HTTP_HOST'=>'weconnect.wenzel-logistics.com','REMOTE_ADDR'=>'192.0.2.12'];
$archiveCount=static fn():int=>(int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=9901 AND archive_event='accepted'")->fetchColumn();
$files=static fn():array=>glob($archiveRoot.'/storage/offer_pdf_archive/*/*/9901/*.pdf')?:[];
$notices=0;$receipt=[];$rendered='';$renderCalls=0;
$notify=static function(array $offer,string $action,string $reason,string $name,string $email,array $decision)use($pdo,&$notices,&$receipt):void{
    repairAssert(!$pdo->inTransaction(),'Notification before commit');$receipt=$decision;$notices++;
};
$resetAccepted=static function()use($pdo):void{
    $pdo->exec("UPDATE offers SET title='Synthetic public download',status='sent',customer_response_status=NULL,customer_response_reason=NULL,customer_response_at=NULL,accepted_at=NULL,rejected_at=NULL,public_access_enabled=1 WHERE id=9901");
};
$render=static function(array $stand)use($pdo,$archiveRoot,&$rendered,&$renderCalls):string{
    repairAssert(!$pdo->inTransaction(),'Rendering holds a write transaction');
    repairAssert($pdo->query('SELECT status FROM offers WHERE id=9901')->fetchColumn()==='accepted','Rendering preceded acceptance');
    $temp=$archiveRoot.'/storage/tmp/tenant-pdf';if(!is_dir($temp))mkdir($temp,0700,true);
    $renderCalls++;return $rendered=(new TenantOfferPdfRenderer($temp))->render($stand);
};
$service=new TenantOfferCustomerResponse($pdo,$archiveRoot,$render);
try{
    $resetAccepted();$_ENV['TENANT_OFFER_READS']='0';
    $historic=OfferPdfArchiveService::snapshot($pdo,9901,'sent',null,'%PDF-1.4 synthetic historic archive',null,$archiveRoot);
    $_ENV['TENANT_OFFER_READS']='1';
    $oldRows=$pdo->query('SELECT * FROM offer_documents ORDER BY id')->fetchAll();$oldFile=file_get_contents($archiveRoot.'/'.$historic['file_path']);
    repairAssert($service->apply($token,['customer_action'=>'accepted'],$http,$notify)===['done'=>'accepted'],'Real acceptance/archive path failed');
    repairAssert($archiveCount()===1&&$notices===1&&$renderCalls===1,'Archive or notification missing');
    $doc=$pdo->query("SELECT * FROM offer_documents WHERE offer_id=9901 AND archive_event='accepted' ORDER BY id DESC LIMIT 1")->fetch();
    $bytes=file_get_contents($archiveRoot.'/'.$doc['file_path']);
    repairAssert($bytes===$rendered&&str_starts_with($bytes,'%PDF-')&&$doc['sha256']===hash('sha256',$bytes)&&$doc['file_size']===strlen($bytes),'Stored archive differs from rendered bytes');
    repairAssert($doc['created_by']===null&&$doc['offer_status_snapshot']==='accepted'&&(int)$doc['is_immutable']===1,'Public actor/status/immutability changed');
    repairAssert((fileperms($archiveRoot.'/'.$doc['file_path'])&0777)===0440,'Archive is not read-only');
    repairAssert(preg_match('/^PUBLIC-TEST_accepted_\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d_'.substr(hash('sha256',$bytes),0,12).'_[a-f0-9]{6}\.pdf$/D',$doc['file_name'])===1,'Existing accepted archive naming changed');
    repairAssert(str_starts_with($doc['file_path'],'storage/offer_pdf_archive/'.(new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna')))->format('Y/m').'/9901/'),'Archive folder differs');
    $archiveTime=new DateTimeImmutable($doc['archived_at'],new DateTimeZone('Europe/Vienna'));repairAssert(abs($archiveTime->getTimestamp()-time())<10,'Archive timestamp lost Vienna timezone');
    $audit=$pdo->query("SELECT new_data FROM audit_logs WHERE event_type='offer.pdf.archived' ORDER BY id DESC LIMIT 1")->fetchColumn();$evidence=json_decode($audit,true);
    repairAssert((int)$evidence['customer_action_id']===(int)$receipt['action_id']&&(int)$evidence['tenant_id']===$w&&!str_contains($audit,$token),'Archive audit lost decision binding or exposed bearer');
    $firstReceipt=$receipt;
    repairAssert($service->apply($token,['customer_action'=>'accepted'],$http,$notify)===['done'=>'accepted']&&$archiveCount()===1&&$notices===1&&$renderCalls===1,'Repeated acceptance generated another archive');
    // Compare the legacy writer's metadata/bytes for exactly this PDF, without changing production.
    $_ENV['TENANT_OFFER_READS']='0';$legacy=OfferPdfArchiveService::snapshot($pdo,9901,'accepted',null,$bytes,null,$archiveRoot);$_ENV['TENANT_OFFER_READS']='1';
    $legacyDoc=$pdo->query('SELECT * FROM offer_documents WHERE id='.(int)$legacy['id'])->fetch();
    foreach(['offer_id','document_type','mime_type','file_size','created_by','archive_event','offer_status_snapshot','sha256','is_immutable'] as $field)repairAssert($legacyDoc[$field]===$doc[$field],'Legacy archive field mismatch: '.$field);
    repairAssert(file_get_contents($archiveRoot.'/'.$legacy['file_path'])===$bytes,'Legacy/new archived content differs');
    $out=getenv('WECONNECT_ACCEPTANCE_PDF_EVIDENCE');
    if($out){repairAssert(str_starts_with($out,'/private/tmp/weconnect-acceptance-archive-')&&is_dir($out)&&!is_link($out),'Invalid local evidence destination');file_put_contents($out.'/accepted.pdf',$bytes);file_put_contents($out.'/legacy-same-pdf.pdf',file_get_contents($archiveRoot.'/'.$legacy['file_path']));}

    // Also exercise the default production renderer branch, without an injected renderer.
    $resetAccepted();$before=$archiveCount();
    repairAssert((new TenantOfferCustomerResponse($pdo,$archiveRoot))->apply($token,['customer_action'=>'accepted'],$http,static fn()=>throw new RuntimeException('synthetic mail failure'))===['done'=>'accepted'],'Default renderer/mail failure changed response');
    repairAssert($archiveCount()===$before+1&&$pdo->query('SELECT status FROM offers WHERE id=9901')->fetchColumn()==='accepted','Mail failure lost completed archive');

    // Rejection/change request preserve history and notification, but never create a PDF archive.
    $resetAccepted();$before=$archiveCount();$renderBefore=$renderCalls;$noticeBefore=$notices;
    foreach(['rejected','change_requested'] as $action)repairAssert($service->apply($token,['customer_action'=>$action,'reason'=>'Synthetischer Test'],$http,$notify)===['done'=>$action],'Non-acceptance changed');
    repairAssert($archiveCount()===$before&&$renderCalls===$renderBefore&&$notices===$noticeBefore+2,'Non-acceptance archived a PDF');

    // Post-commit failures keep the accepted decision and still reach the notification.
    foreach(['render','invalid_pdf','content','link','database'] as $failure){
        $resetAccepted();$before=$archiveCount();$beforeFiles=$files();$noticeBefore=$notices;
        if($failure==='database')$pdo->exec("CREATE TRIGGER fail_acceptance_archive BEFORE INSERT ON offer_documents FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic archive failure'");
        $faulty=new TenantOfferCustomerResponse($pdo,$archiveRoot,static function(array $stand)use($pdo,$failure):string{
            if($failure==='render')throw new RuntimeException('synthetic renderer failure');
            if($failure==='invalid_pdf')return 'not a PDF';
            if($failure==='content')$pdo->exec("UPDATE offers SET title='Concurrently updated offer' WHERE id=9901");
            if($failure==='link')$pdo->exec('UPDATE offers SET public_access_enabled=0 WHERE id=9901');
            return '%PDF-1.4 synthetic failure path';
        });
        try{repairAssert($faulty->apply($token,['customer_action'=>'accepted'],$http,$notify)===['done'=>'accepted'],'Archive failure changed decision result');}
        finally{if($failure==='database')$pdo->exec('DROP TRIGGER fail_acceptance_archive');}
        repairAssert($archiveCount()===$before&&$files()===$beforeFiles,'Archive failure left new row/file');
        repairAssert($pdo->query('SELECT status FROM offers WHERE id=9901')->fetchColumn()==='accepted'&&$notices===$noticeBefore+1,'Archive failure undid acceptance or skipped notification');
    }
    // Old/foreign/forged decision receipts never write an archive, even with a valid bearer.
    $pdo->exec('UPDATE offers SET public_access_enabled=1 WHERE id=9901');$before=$archiveCount();
    $rejected=static function(callable $fn):void{try{$fn();}catch(DomainException|PermissionConflict|InvalidArgumentException){return;}throw new RuntimeException('Invalid archive authority accepted');};
    $archiver=new TenantOfferCustomerAcceptanceArchive($pdo,$archiveRoot,static fn()=>'%PDF-1.4');
    $rejected(fn()=>$archiver->capture($token,$http,$firstReceipt));
    $rejected(fn()=>$archiver->capture($token,$http,array_replace($receipt,['action_id'=>999999])));
    $foreign=$receipt;$foreign['offer']['tenant_id']=$g;$rejected(fn()=>$archiver->capture($token,$http,$foreign));
    $rejected(fn()=>$archiver->capture($token,['HTTP_HOST'=>'weconnect.global-mind.at'],$receipt));
    repairAssert($archiveCount()===$before,'Invalid receipt added document');

    foreach($oldRows as $old){$s=$pdo->prepare('SELECT * FROM offer_documents WHERE id=?');$s->execute([$old['id']]);repairAssert($s->fetch()===$old,'Historical archive metadata changed');}
    repairAssert(file_get_contents($archiveRoot.'/'.$historic['file_path'])===$oldFile,'Historical PDF overwritten');
    echo "Customer acceptance archive: real capture/render/write, existing filename/metadata/bytes, nullable public actor, committed receipt, replay suppression, rejected/change paths, render/content/link/DB failures and historic preservation passed. Mail remains a controlled callback.\n";
}finally{
    $_ENV['TENANT_OFFER_READS']='1';
    $cleanup=static function(string $path)use(&$cleanup):void{if(is_dir($path)&&!is_link($path)){foreach(scandir($path) as $entry)if($entry!=='.'&&$entry!=='..')$cleanup($path.'/'.$entry);rmdir($path);}else unlink($path);};$cleanup($archiveRoot);
}
