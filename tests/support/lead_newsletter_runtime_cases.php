<?php
// Continue in the same disposable DB with the real newsletter table definitions.
$pdo->exec('DROP TABLE newsletter_campaigns');$pdo->exec('DELETE FROM tenant_lead_newsletter_campaigns');
// The old lead-only fixture predates the unsigned shared-contact schema.
$pdo->exec('ALTER TABLE customer_contacts MODIFY id INT UNSIGNED NOT NULL');
foreach(['276_newsletter_system.sql','278_newsletter_signature_block.sql','279_newsletter_scheduled_delivery.sql','282_newsletter_excel_custom_fields.sql','283_newsletter_excel_list_management.sql','284_newsletter_queue_cancellation.sql','286_newsletter_attachment_links.sql','287_newsletter_campaign_feedback.sql','289_newsletter_feedback_customer.sql','291_newsletter_system_source_links.sql','292_newsletter_campaign_cc_bcc.sql','294_newsletter_campaign_soft_delete.sql'] as $file){
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$file)) as $sql){
        // Permission/settings seed rows are outside this fixture; install actual table DDL only.
        if(preg_match('/(ALTER TABLE \w+)\s+DROP FOREIGN KEY (\w+),\s*(ADD CONSTRAINT.*)/si',$sql,$replace)){
            // MariaDB 10.11 requires dropping/readding an identically named FK separately.
            $pdo->exec($replace[1].' DROP FOREIGN KEY '.$replace[2]);$pdo->exec($replace[1].' '.$replace[3]);
        }elseif(preg_match('/\b(?:CREATE TABLE|ALTER TABLE)\b/i',$sql))$pdo->exec($sql);
    }
}
$pdo->exec("ALTER TABLE customers ADD COLUMN IF NOT EXISTS country_code CHAR(2),ADD COLUMN IF NOT EXISTS language_code VARCHAR(8)");
$pdo->exec("UPDATE customers SET email='synthetic-company@example.test',country_code='AT',language_code='de' WHERE id=1");
$wNewsletter=new App\Services\NewsletterService($pdo,$wAccess);$gNewsletter=new App\Services\NewsletterService($pdo,$gAccess);
$templateInput=['name'=>'Synthetic Global draft template','category'=>'presentation','design_style'=>'info_mail','subject'=>'Synthetic tenant presentation','content_json'=>'[{"type":"text","text":"<p>Synthetic content</p>"}]'];
$template=$gNewsletter->createCampaignTemplate($templateInput,1);
$draftInput=['title'=>'Synthetic Global draft','subject'=>'Synthetic draft subject','recipient_mode'=>'system','system_customer_id'=>1,'system_customer_contact_id'=>0,'preset'=>'company_presentation','presentation_template_id'=>$template['id'],'design_style'=>'info_mail','sender_mode'=>'weconnect','content_json'=>$templateInput['content_json']];
$draft=$gNewsletter->saveCampaign($draftInput,1);$draftId=(int)$draft['id'];
repairAssert($policy->tenant($draft)===$g && (int)$draft['system_lead_id']===0,'New draft owner or deferred lead creation changed');
repairAssert($refused(fn()=>$wNewsletter->findCampaign($draftId)),'Direct campaign read crossed tenant');
repairAssert($refused(fn()=>$wNewsletter->saveCampaign(['id'=>$draftId]+$draftInput,1)),'Draft update crossed tenant');
repairAssert(array_column($wNewsletter->dashboard()['campaigns'],'id')===[],'Dashboard exposed Global presentation');
repairAssert(array_map('intval',array_column($gNewsletter->dashboard()['campaigns'],'id'))===[$draftId],'Dashboard omitted own presentation');
$pdo->exec("INSERT INTO newsletter_recipient_lists(name,source_type,created_at,updated_at) VALUES('Synthetic shared list','customers',NOW(),NOW())");
$countList=(int)$pdo->lastInsertId();
$pdo->exec('UPDATE newsletter_campaigns SET list_id='.$countList.' WHERE id='.$draftId);
repairAssert((int)$wNewsletter->dashboard()['lists'][0]['campaign_count']===0 && (int)$gNewsletter->dashboard()['lists'][0]['campaign_count']===1,'Recipient list count exposed another tenant campaign');
$pdo->exec('UPDATE newsletter_campaigns SET list_id=NULL WHERE id='.$draftId);
$changed=$gNewsletter->saveCampaign(['id'=>$draftId,'subject'=>'Revised synthetic subject']+$draftInput,1);
repairAssert($changed['subject']==='Revised synthetic subject' && $policy->tenant($changed)===$g,'Draft update/reload changed source tenant');
$gNewsletter->applyCampaignTemplate($draftId,(int)$template['id'],1);
repairAssert($gNewsletter->findCampaign($draftId)['subject']===$templateInput['subject'],'Own template was not applied');
$legacyTemplate=(int)$wNewsletter->campaignTemplates('presentation')[0]['id'];
repairAssert($refused(fn()=>$gNewsletter->applyCampaignTemplate($draftId,$legacyTemplate,1)),'Cross-tenant template application permitted');
$savedTemplate=$gNewsletter->saveCampaignAsTemplate($draftId,'Synthetic saved general template','','general',1);
repairAssert($policy->templateTenant($savedTemplate)===$g,'Saving a lead campaign as generic template erased ownership');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");
repairAssert($refused(fn()=>$gNewsletter->saveCampaign(['id'=>$draftId]+$draftInput,1)),'Read-only actor changed a campaign');
repairAssert($refused(fn()=>$gNewsletter->applyCampaignTemplate($draftId,(int)$template['id'],1)),'Read-only actor applied a template');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");
$before=(int)$pdo->query('SELECT COUNT(*) FROM newsletter_campaigns')->fetchColumn();
$pdo->exec("CREATE TRIGGER reject_campaign_binding BEFORE INSERT ON tenant_lead_newsletter_campaigns FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic owner failure'");
repairAssert($refused(fn()=>$gNewsletter->saveCampaign($draftInput,1)),'Campaign binding failure not raised');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM newsletter_campaigns')->fetchColumn()===$before,'Failed owner write left a draft');
$pdo->exec('DROP TRIGGER reject_campaign_binding');
// Exercise the actual deferred lead creation while the browser points at Wenzel.
$sessionBefore=$_SESSION??[];$getBefore=$_GET;$serverBefore=$_SERVER;
try{
    $_SESSION=['user_id'=>1];$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$w];
    $pdo->beginTransaction();$policy->bind($draftId,$gAccess,true);
    $create=new ReflectionMethod(App\Services\NewsletterService::class,'createCompanyPresentationLead');
    $createdLead=(int)$create->invoke($gNewsletter,$gNewsletter->findCampaign($draftId));
    $pdo->commit();
    repairAssert((int)$pdo->query('SELECT tenant_id FROM leads WHERE id='.$createdLead)->fetchColumn()===$g,'Deferred lead followed another tab instead of saved campaign');
    repairAssert((int)$gNewsletter->findCampaign($draftId)['system_lead_id']===$createdLead,'Deferred source lead link not persisted');
}finally{if($pdo->inTransaction())$pdo->rollBack();$_SESSION=$sessionBefore;$_GET=$getBefore;$_SERVER=$serverBefore;}
$pdo->exec('UPDATE newsletter_campaigns SET status="cancelled" WHERE id='.$draftId);
repairAssert($refused(fn()=>$wNewsletter->duplicateCancelledCampaign($draftId,1)),'Foreign cancelled campaign reopened');
$reopened=$gNewsletter->duplicateCancelledCampaign($draftId,1);
repairAssert((int)$reopened['id']===$draftId && $reopened['status']==='draft' && $policy->tenant($reopened)===$g,'Reopening changed lead campaign identity or tenant');
$pdo->exec('UPDATE newsletter_campaigns SET status="sent" WHERE id='.$draftId);
$copy=$gNewsletter->duplicateCampaignForAnotherSystemContact($draftId,1);$copyId=(int)$copy['id'];
repairAssert($policy->tenant($copy)===$g && (int)$copy['system_lead_id']===0 && $copy['status']==='draft','Recipient-change copy lost owner or retained old lead');
repairAssert($refused(fn()=>$wNewsletter->deleteDraftCampaign($copyId,1)),'Foreign draft deletion permitted');
$pdo->exec('UPDATE newsletter_campaigns SET status="queued" WHERE id='.$copyId);
$pdo->prepare('INSERT INTO newsletter_deliveries(campaign_id,email,company_name,status,created_at,updated_at) VALUES(?,?,?,"pending",NOW(),NOW())')->execute([$copyId,'synthetic-recipient@example.test','Synthetic feedback company']);
$deliveryId=(int)$pdo->lastInsertId();
repairAssert($refused(fn()=>$wNewsletter->saveDeliveryFeedback($copyId,$deliveryId,'positive','Synthetic note',1)),'Foreign delivery feedback writable');
repairAssert($refused(fn()=>$wNewsletter->customerPrefillForDelivery($copyId,$deliveryId,1)),'Foreign delivery exposed customer prefill');
repairAssert($refused(fn()=>$wNewsletter->cancelCampaignQueue($copyId,1)),'Foreign queue could be cancelled');
$feedback=$gNewsletter->saveDeliveryFeedback($copyId,$deliveryId,'positive','Synthetic note',1);
repairAssert($feedback['feedback_note']==='Synthetic note','Own feedback did not reload');
$cancelled=$gNewsletter->cancelCampaignQueue($copyId,1);
repairAssert($cancelled['campaign']['status']==='cancelled' && $cancelled['cancelled_deliveries']===1,'Own queue cancellation changed behavior');
$cancelCopy=$gNewsletter->duplicateCancelledCampaign($copyId,1);
repairAssert($policy->tenant($cancelCopy)===$g && $cancelCopy['status']==='draft','Cancelled copy lost tenant');
$gNewsletter->deleteDraftCampaign((int)$cancelCopy['id'],1);
repairAssert($gNewsletter->findCampaign((int)$cancelCopy['id'])===null,'Soft-deleted draft remained visible');
$fileDraft=$gNewsletter->saveCampaign($draftInput,1);$fileDraftId=(int)$fileDraft['id'];
$upload=tempnam(sys_get_temp_dir(),'lead-newsletter-test-');$storedFile=null;
try{
    file_put_contents($upload,$heads['global']['bytes']);
    $file=['name'=>'Synthetic attachment.pdf','type'=>'application/pdf','tmp_name'=>$upload,'error'=>UPLOAD_ERR_OK,'size'=>filesize($upload)];
    repairAssert($refused(fn()=>$wNewsletter->saveAttachments($fileDraftId,$file,[],1)),'Foreign attachment upload permitted');
    $gNewsletter->saveAttachments($fileDraftId,$file,[],1);
    $loaded=$gNewsletter->findCampaign($fileDraftId);$attachment=$loaded['attachments'][0];$attachmentId=(int)$attachment['id'];
    $storedFile=dirname(__DIR__,2).'/storage/'.$attachment['storage_path'];
    repairAssert(count($loaded['attachments'])===1 && file_get_contents($storedFile)===$heads['global']['bytes'],'Own attachment storage/reload failed');
    repairAssert($refused(fn()=>$wNewsletter->saveAttachments($fileDraftId,[],[$attachmentId],1)) && is_file($storedFile),'Foreign attachment removed');
    $pdo->exec("CREATE TRIGGER reject_attachment_delete BEFORE DELETE ON newsletter_campaign_attachments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic delete failure'");
    repairAssert($refused(fn()=>$gNewsletter->saveAttachments($fileDraftId,[],[$attachmentId],1)) && is_file($storedFile),'Failed database delete removed the file');
    $pdo->exec('DROP TRIGGER reject_attachment_delete');
    $gNewsletter->saveAttachments($fileDraftId,[],[$attachmentId],1);
    repairAssert(!is_file($storedFile) && $gNewsletter->findCampaign($fileDraftId)['attachments']===[],'Own attachment deletion not persisted');
}finally{if(is_file($upload))unlink($upload);if($storedFile && is_file($storedFile))unlink($storedFile);if($storedFile && is_dir(dirname($storedFile)) && count(scandir(dirname($storedFile)))===2)rmdir(dirname($storedFile));}
$ordinaryInput=['title'=>'Synthetic generic draft','subject'=>'Synthetic generic subject','recipient_mode'=>'direct','direct_recipients'=>'synthetic@example.test','design_style'=>'info_mail','sender_mode'=>'weconnect','content_json'=>$templateInput['content_json']];
$ordinary=$gNewsletter->saveCampaign($ordinaryInput,1);
repairAssert($policy->tenant($ordinary)===null && $wNewsletter->findCampaign((int)$ordinary['id'])!==null,'Unrelated newsletter acquired lead ownership');
$originalMetadata=$pdo->query('SELECT metadata_json FROM leads WHERE id='.$createdLead)->fetchColumn();
$pdo->exec('UPDATE newsletter_campaigns SET system_lead_id=NULL WHERE id='.$draftId);
$pdo->prepare('UPDATE leads SET metadata_json=? WHERE id=?')->execute([json_encode(['newsletter_campaign_id'=>(int)$ordinary['id']]),$createdLead]);
repairAssert($gNewsletter->campaignForSystemLead($createdLead)===null,'Legacy metadata attached an unowned global newsletter to Global lead');
$foreignDraft=$wNewsletter->saveCampaign(['presentation_template_id'=>$legacyTemplate]+$draftInput,1);
$pdo->prepare('UPDATE leads SET metadata_json=? WHERE id=?')->execute([json_encode(['newsletter_campaign_id'=>(int)$foreignDraft['id']]),$createdLead]);
repairAssert($gNewsletter->campaignForSystemLead($createdLead)===null,'Legacy metadata exposed a Wenzel campaign through a Global lead');
$pdo->prepare('UPDATE leads SET metadata_json=? WHERE id=?')->execute([$originalMetadata,$createdLead]);
$pdo->prepare('UPDATE newsletter_campaigns SET system_lead_id=? WHERE id=?')->execute([$createdLead,$draftId]);
$gNewsletter->applyCampaignTemplate((int)$ordinary['id'],(int)$template['id'],1);
repairAssert($policy->tenant($gNewsletter->findCampaign((int)$ordinary['id']))===$g,'Applying bound template to ordinary draft left contents global');
$fromTemplate=$gNewsletter->saveCampaign(['source_template_id'=>$template['id']]+$ordinaryInput,1);
repairAssert($policy->tenant($fromTemplate)===$g,'New draft from bound template lost owner');
// The unchanged form uses the same signed tenant binding as lead forms.
$sessionBefore=$_SESSION??[];$getBefore=$_GET;$postBefore=$_POST;$serverBefore=$_SERVER;
try{
    $_SESSION=['user_id'=>1];$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$g];
    $fields=App\Tenancy\LeadRequestContext::formFields($pdo);preg_match_all('/name="([^"]+)" value="([^"]*)"/',$fields,$matches,PREG_SET_ORDER);
    $signed=[];foreach($matches as $match)$signed[$match[1]]=html_entity_decode($match[2],ENT_QUOTES,'UTF-8');
    $_SERVER['REQUEST_METHOD']='POST';$_GET=['tenant'=>$w];$_POST=$signed+['id'=>$fileDraftId]+$draftInput;
    $requestService=new App\Services\NewsletterService($pdo);
    $saved=$requestService->saveCampaign($_POST,1);
    repairAssert($policy->tenant($saved)===$g,'Signed newsletter form followed another tab');
    $url=App\Services\LeadNewsletterNavigation::url('/system/newsletters/campaigns/edit?id='.$fileDraftId.'#details',$requestService->requestContext());
    repairAssert(str_contains($url,'tenant='.$g) && str_ends_with($url,'#details'),'Newsletter redirect lost original tenant or anchor');
    $_POST=['id'=>$fileDraftId]+$draftInput;
    repairAssert($refused(fn()=>$requestService->saveCampaign($_POST,1)),'Old unsigned Wenzel form reached Global draft');
}finally{$_SESSION=$sessionBefore;$_GET=$getBefore;$_POST=$postBefore;$_SERVER=$serverBefore;}
$pdo->exec('UPDATE newsletter_campaigns SET status="queued",scheduled_at=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id='.$fileDraftId);
$pdo->prepare('INSERT INTO newsletter_deliveries(campaign_id,email,status,created_at,updated_at) VALUES(?,?,"pending",NOW(),NOW())')->execute([$fileDraftId,'synthetic-future@example.test']);
repairAssert($wNewsletter->queueOverview()['pending']===0 && $gNewsletter->queueOverview()['pending']===1,'Queue overview crossed tenant');
$queue=$wNewsletter->processQueue();
repairAssert($queue['processed']===0 && empty($queue['campaign_id']),'Manual queue selected another tenant');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$queue=$gNewsletter->processQueue(true);
repairAssert($queue['pending']===0 && $queue['processed']===0,'Background queue counted or processed locked actors');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
// A second connection edits the draft after sender preparation, before the queue transaction.
// No transport is reached: both cases must abort before inserting delivery rows.
$racePdo=new class('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]) extends PDO {
    public mixed $beforeBegin=null;
    public function beginTransaction():bool { $hook=$this->beforeBegin;$this->beforeBegin=null;if($hook)$hook();return parent::beginTransaction(); }
};
$raceService=new App\Services\NewsletterService($racePdo,new App\Tenancy\LeadRecordAccess($racePdo,1,$g));
foreach(['subject','direct_recipients_json']as$changedField){
    $raceDraft=$gNewsletter->saveCampaign($draftInput,1);$raceId=(int)$raceDraft['id'];
    // Freeze a fully synthetic identity to avoid unrelated signature-schema setup.
    $snapshot=json_encode(['name'=>'Synthetic sender','email'=>'sender@example.test','phone'=>'','signature'=>'Synthetic','signature_html'=>'<p>Synthetic</p>','mail_from_email'=>'sender@example.test','signature_values'=>[]]);
    $pdo->prepare('UPDATE newsletter_campaigns SET sender_snapshot_json=? WHERE id=?')->execute([$snapshot,$raceId]);
    $newValue=$changedField==='subject'?'Concurrent subject':json_encode([['email'=>'changed@example.test','workflow'=>'company_presentation']]);
    $racePdo->beforeBegin=static function()use($pdo,$raceId,$changedField,$newValue):void{$pdo->prepare('UPDATE newsletter_campaigns SET '.$changedField.'=? WHERE id=?')->execute([$newValue,$raceId]);};
    $failure=null;try{$raceService->queueCampaign($raceId);}catch(Throwable $e){$failure=$e;}
    repairAssert($failure && str_contains($failure->getMessage(),'inzwischen geändert'),'Queue did not reject a concurrent '.$changedField.' edit: '.($failure?->getMessage()??'no error'));
    repairAssert($pdo->query('SELECT status FROM newsletter_campaigns WHERE id='.$raceId)->fetchColumn()==='draft' && (int)$pdo->query('SELECT COUNT(*) FROM newsletter_deliveries WHERE campaign_id='.$raceId)->fetchColumn()===0,'Concurrent draft edit left queue side effects');
}
$racePdo=null;
echo "Lead newsletter runtime: actual draft save/reload, list/direct access, template application/copy, rollback and deferred lead creation across tab switch passed.\n";
