<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use RuntimeException;
use InvalidArgumentException;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class LeadMailImportService
{
    public static function import(?int $actorId, \PDO $pdo,int $leadId,string $messageId,bool $withAttachments=true,int $connectionId=0,int $mailboxId=0,string $folderId='inbox',string $importMode='', ?string $projectRoot=null, bool $notify=true, int $customerContactId=0): array
    {
        $importMode=\App\Services\LeadMailMessageService::importMode($importMode,$withAttachments);
        $importEml=$importMode==='eml';
        $importMail=in_array($importMode,['mail_with_attachments','mail_only'],true);
        $importAttachments=in_array($importMode,['mail_with_attachments','attachments_only'],true);
        \App\Services\LeadMailImportSchemaService::ensure($pdo);
        $mailContext=LeadMailTenantContext::resolve($pdo,(int)$actorId,$connectionId,$mailboxId);
        $lead=\App\Services\LeadDataService::find($pdo,$leadId,$mailContext?->access);
        LeadMailContactService::validate($pdo,(int)$lead['customer_id'],$customerContactId);
        $userId=(int)($actorId ?: 0);
        $mailbox=null;
        if($connectionId>0&&$mailboxId>0){
            $mailbox=\App\Services\M365MailboxService::find($pdo,$userId,$mailboxId);
            if(!$mailbox||(int)$mailbox['connection_id']!==$connectionId||empty($mailbox['can_read']))throw new RuntimeException('Das ausgewählte Postfach ist nicht lesbar.');
            $access=$mailContext?->token()??\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,$connectionId);
            $base=\App\Services\M365MailboxService::graphBase($mailbox);
        }else{
            $access=\App\Services\M365LegacyCalendarConnectionService::accessToken($pdo,$userId);$base='https://graph.microsoft.com/v1.0/me';
        }
        $select='id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments';
        $message=\App\Services\GraphClient::request('GET',$base.'/messages/'.rawurlencode($messageId).'?%24select='.rawurlencode($select),$access);
        if($importMode==='attachments_only'&&empty($message['hasAttachments'])){throw new InvalidArgumentException('Diese E-Mail enthält keine Anhänge.');}
        $emlBinary='';
        if($importEml){
            $emlBinary=\App\Services\GraphClient::raw($base.'/messages/'.rawurlencode((string)($message['id']??$messageId)).'/$value',$access,'message/rfc822');
            if($emlBinary==='')throw new RuntimeException('Die vollständige Originalmail konnte nicht geladen werden.');
        }
        $body=is_array($message['body']??null)?$message['body']:[];
        $content=(string)($body['content']??'');$contentType=strtolower((string)($body['contentType']??''));
        $bodyText=$contentType==='html'?\App\Services\LeadMailMessageService::plainText($content):trim($content);$bodyHtml=$contentType==='html'?$content:'';
        if ($importMail && $bodyHtml !== '') {
            $bodyHtml = WeMailAttachmentService::embedMessageInlineImagesForPreview($mailbox ?? ['mailbox_type'=>'personal'], (string)($message['id'] ?? $messageId), $bodyHtml, $access);
        }
        $storedBodyText=$importMail?$bodyText:'';$storedBodyHtml=$importMail?$bodyHtml:'';$storedBodyPreview=$importMail?(string)($message['bodyPreview']??''):'';
        $mailDate=\App\Services\GraphMailMessageService::dateToDatabase((string)($message['receivedDateTime']??''));
        $mailboxAddress=$mailbox?(string)$mailbox['mailbox_address']:'';
        $cols=DatabaseSchema::columns($pdo,'lead_email_imports');
        if($mailContext && !isset($cols['source_binding_id']))throw new RuntimeException('Die Mandantenzuordnung für Mailimporte benötigt Migration 387.');
        $bindingId=(int)($mailContext?->binding['id']??0);
        $bindingColumn=isset($cols['source_binding_id'])?',source_binding_id':'';
        $bindingValue=isset($cols['source_binding_id'])?','.$bindingId:'';
        $bindingWhere=isset($cols['source_binding_id'])?' AND source_binding_id='.$bindingId:'';
        $bodyUpdates = $importMail ? ',body_preview=VALUES(body_preview),body_html=VALUES(body_html),body_text=VALUES(body_text)' : '';
        $emlSaved=0;
        $pdo->beginTransaction();
        try{
            if($mailContext){$mailContext->revalidate();$lead=$mailContext->access->requireRecord($leadId,true);LeadMailContactService::validate($pdo,(int)$lead['customer_id'],$customerContactId);}
            if(isset($cols['source_connection_id'],$cols['source_mailbox_id'],$cols['source_folder_id'],$cols['source_mailbox_address'],$cols['conversation_id'])){
                $st=$pdo->prepare('INSERT INTO lead_email_imports (lead_id'.$bindingColumn.',user_id,source_connection_id,source_mailbox_id,source_folder_id,source_mailbox_address,graph_message_id,internet_message_id,conversation_id,mail_subject,mail_from,mail_to,mail_cc,mail_date,body_preview,body_html,body_text,attachment_count,imported_at) VALUES (:lead_id'.$bindingValue.',:user_id,:source_connection_id,:source_mailbox_id,:source_folder_id,:source_mailbox_address,:graph_message_id,:internet_message_id,:conversation_id,:mail_subject,:mail_from,:mail_to,:mail_cc,:mail_date,:body_preview,:body_html,:body_text,0,NOW()) ON DUPLICATE KEY UPDATE imported_at=VALUES(imported_at)'.$bodyUpdates.',source_connection_id=VALUES(source_connection_id),source_mailbox_id=VALUES(source_mailbox_id),source_folder_id=VALUES(source_folder_id),source_mailbox_address=VALUES(source_mailbox_address),conversation_id=VALUES(conversation_id)');
                $params=[':lead_id'=>$leadId,':user_id'=>$userId?:null,':source_connection_id'=>$connectionId?:null,':source_mailbox_id'=>$mailboxId?:null,':source_folder_id'=>$folderId,':source_mailbox_address'=>$mailboxAddress,':graph_message_id'=>(string)($message['id']??$messageId),':internet_message_id'=>(string)($message['internetMessageId']??''),':conversation_id'=>(string)($message['conversationId']??''),':mail_subject'=>(string)($message['subject']??''),':mail_from'=>\App\Services\GraphMailMessageService::addressText(is_array($message['from']??null)?$message['from']:null),':mail_to'=>\App\Services\GraphMailMessageService::recipientsText(is_array($message['toRecipients']??null)?$message['toRecipients']:[]),':mail_cc'=>\App\Services\GraphMailMessageService::recipientsText(is_array($message['ccRecipients']??null)?$message['ccRecipients']:[]),':mail_date'=>$mailDate,':body_preview'=>$storedBodyPreview,':body_html'=>$storedBodyHtml,':body_text'=>$storedBodyText];
            }else{
                $st=$pdo->prepare('INSERT INTO lead_email_imports (lead_id'.$bindingColumn.',user_id,graph_message_id,internet_message_id,mail_subject,mail_from,mail_to,mail_cc,mail_date,body_preview,body_html,body_text,attachment_count,imported_at) VALUES (:lead_id'.$bindingValue.',:user_id,:graph_message_id,:internet_message_id,:mail_subject,:mail_from,:mail_to,:mail_cc,:mail_date,:body_preview,:body_html,:body_text,0,NOW()) ON DUPLICATE KEY UPDATE imported_at=VALUES(imported_at)'.$bodyUpdates);
                $params=[':lead_id'=>$leadId,':user_id'=>$userId?:null,':graph_message_id'=>(string)($message['id']??$messageId),':internet_message_id'=>(string)($message['internetMessageId']??''),':mail_subject'=>(string)($message['subject']??''),':mail_from'=>\App\Services\GraphMailMessageService::addressText(is_array($message['from']??null)?$message['from']:null),':mail_to'=>\App\Services\GraphMailMessageService::recipientsText(is_array($message['toRecipients']??null)?$message['toRecipients']:[]),':mail_cc'=>\App\Services\GraphMailMessageService::recipientsText(is_array($message['ccRecipients']??null)?$message['ccRecipients']:[]),':mail_date'=>$mailDate,':body_preview'=>$storedBodyPreview,':body_html'=>$storedBodyHtml,':body_text'=>$storedBodyText];
            }
            $st->execute($params);
            $q=$pdo->prepare('SELECT id FROM lead_email_imports WHERE lead_id=:lead_id AND graph_message_id=:graph_message_id'.$bindingWhere.' LIMIT 1');$q->execute([':lead_id'=>$leadId,':graph_message_id'=>(string)($message['id']??$messageId)]);$emailImportId=(int)($q->fetchColumn()?:0);
            if ($emailImportId < 1) { throw new RuntimeException('Mailimport konnte nicht eindeutig ermittelt werden.'); }
            if($importMail){$entryText=\App\Services\LeadMailMessageService::entryText($message);if($mailboxAddress!=='')$entryText="Postfach: ".$mailboxAddress."\n".$entryText;
            $entry=$pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())');$entry->execute([':lead_id'=>$leadId,':user_id'=>$userId?:null,':entry_text'=>$entryText]);}
            if($importEml){
                $emlSubject=trim((string)($message['subject']??''));$emlSubject=preg_replace('/[^A-Za-z0-9._-]+/u','_',$emlSubject)??'';$emlSubject=trim($emlSubject,'._-')?:'Outlook-Mail';
                $emlDate=$mailDate?date('Ymd-His',strtotime($mailDate)):date('Ymd-His');
                \App\Services\LeadDocumentStorageService::storeBytes($pdo,$leadId,$emlDate.'-'.substr($emlSubject,0,100).'.eml','message/rfc822',$emlBinary,$userId?:null,$emailImportId,['graph_message_id'=>(string)($message['id']??$messageId),'internet_message_id'=>(string)($message['internetMessageId']??''),'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'mailbox_address'=>$mailboxAddress,'contains_attachments'=>!empty($message['hasAttachments'])],'outlook_mail',$projectRoot);
                $emlSaved=1;
            }
            $pdo->prepare('UPDATE leads SET updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([':updated_by'=>$userId?:null,':lead_id'=>$leadId]);LeadMailContactService::apply($pdo,$leadId,(int)$lead['customer_id'],$customerContactId,$userId?:null);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        $attachmentsSaved=0;$attachmentErrors=[];
        if($importAttachments&&!empty($message['hasAttachments'])){
            try{$mailContext?->revalidate();$attList=\App\Services\GraphClient::request('GET',$base.'/messages/'.rawurlencode((string)($message['id']??$messageId)).'/attachments?%24top=50',$access);foreach(($attList['value']??[]) as $att){
                if((string)($att['@odata.type']??'')!=='#microsoft.graph.fileAttachment'||!empty($att['isInline']))continue;$attId=(string)($att['id']??'');$full=$att;
                if(empty($full['contentBytes'])&&$attId!==''){$mailContext?->revalidate();$full=\App\Services\GraphClient::request('GET',$base.'/messages/'.rawurlencode((string)($message['id']??$messageId)).'/attachments/'.rawurlencode($attId),$access);}
                $bytes=(string)($full['contentBytes']??'');if($bytes==='')continue;$binary=base64_decode($bytes,true);if($binary===false)continue;
                try{$mailContext?->revalidate();\App\Services\LeadDocumentStorageService::storeBytes($pdo,$leadId,(string)($full['name']??'outlook_anhang'),(string)($full['contentType']??'application/octet-stream'),$binary,$userId,$emailImportId,['graph_attachment_id'=>$attId,'graph_message_id'=>(string)($message['id']??$messageId),'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'mailbox_address'=>$mailboxAddress],'outlook_mail_attachment',$projectRoot);$attachmentsSaved++;}catch(Throwable $e){$attachmentErrors[]=$e->getMessage();}
            }$pdo->beginTransaction();try{if($mailContext){$mailContext->revalidate();$mailContext->access->requireRecord($leadId,true);}$pdo->prepare('UPDATE lead_email_imports SET attachment_count=:cnt WHERE id=:id')->execute([':cnt'=>$attachmentsSaved,':id'=>$emailImportId]);$pdo->commit();}catch(Throwable $countError){if($pdo->inTransaction())$pdo->rollBack();throw $countError;}}catch(Throwable $e){$attachmentErrors[]=$e->getMessage();}
        }
        Audit::log('lead.email_imported',$userId?:null,'lead',(string)$leadId,['message_id'=>$messageId,'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'mailbox_address'=>$mailboxAddress,'subject'=>(string)($message['subject']??''),'import_mode'=>$importMode,'eml'=>$emlSaved,'attachments'=>$attachmentsSaved,'errors'=>$attachmentErrors]);
        if ($notify) \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$userId,($importMode==='attachments_only'?'Outlook-Anhänge importiert: ':'Outlook-E-Mail importiert: ').(string)($message['subject']??''));
        return ['eml'=>$emlSaved,'attachments'=>$attachmentsSaved,'errors'=>$attachmentErrors,'subject'=>(string)($message['subject']??''),'import_mode'=>$importMode];
    }
}
