<?php
namespace App\Services;
use PDO;
use Throwable;

final class TenderPublicRequestActionService
{
    public static function apply(PDO $pdo, array $r, string $token, array $input, ?array $files): string
    {
        $rid=(int)$r['id']; $tid=(int)$r['tender_id'];

            $action=trim((string)($input['action'] ?? 'answer')); $name=trim((string)($input['sender_name'] ?? ($r['contact_name'] ?? ''))); $email=trim((string)($input['sender_email'] ?? ($r['contact_email'] ?? '')));
            if($action==='decline'){
                if((string)$r['status_code']==='declined'){ return '/tender/request?token='.rawurlencode($token).'&declined=1'; }
                $reason=trim((string)($input['decline_reason'] ?? ''));
                if(mb_strlen($reason)<3 || mb_strlen($reason)>1000){ return '/tender/request?token='.rawurlencode($token).'&error=decline_reason'; }
                $messageText='Preisanfrage abgelehnt: '.$reason;
                $pdo->beginTransaction();
                try{
                    $ins=$pdo->prepare('INSERT INTO tender_price_request_messages (request_id,sender_contact_id,sender_name,sender_email,message_text,is_result,created_at) VALUES (:rid,:cid,:name,:email,:text,0,NOW())');
                    $ins->execute([':rid'=>$rid,':cid'=>(int)($r['assigned_contact_id']??0) ?: null,':name'=>$name,':email'=>$email,':text'=>$messageText]);
                    $mid=(int)$pdo->lastInsertId();
                    $pdo->prepare('UPDATE tender_price_requests SET status_code="declined",updated_at=NOW() WHERE id=:id')->execute([':id'=>$rid]);
                    \App\Services\TenderRepository::activity($pdo,$tid,'price_request.declined','Preisanfrage vom Empfänger abgelehnt',['request_id'=>$rid,'message_id'=>$mid,'reason'=>$reason]);
                    $pdo->commit();
                }catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
                return '/tender/request?token='.rawurlencode($token).'&declined=1';
            }
            if((string)$r['status_code']==='declined'){ return '/tender/request?token='.rawurlencode($token).'&error=closed'; }
            $text=trim((string)($input['message_text'] ?? '')); $hasFiles=\App\Services\TenderDocumentService::fileUploadHasFiles($files);
            if($text!=='' || $hasFiles){ $messageText=$text!==''?$text:'Dokument(e) hochgeladen.'; $ins=$pdo->prepare('INSERT INTO tender_price_request_messages (request_id,sender_contact_id,sender_name,sender_email,message_text,is_result,created_at) VALUES (:rid,:cid,:name,:email,:text,0,NOW())'); $ins->execute([':rid'=>$rid,':cid'=>(int)($r['assigned_contact_id']??0) ?: null,':name'=>$name,':email'=>$email,':text'=>$messageText]); $mid=(int)$pdo->lastInsertId(); $upload=\App\Services\TenderDocumentService::storeMessageAttachments($pdo,$tid,$rid,$mid,$files); $pdo->prepare('UPDATE tender_price_requests SET status_code="answered",updated_at=NOW() WHERE id=:id AND status_code<>"accepted"')->execute([':id'=>$rid]); \App\Services\TenderRepository::activity($pdo,$tid,'price_request.answered','Antwort zur Preisanfrage erhalten',['request_id'=>$rid,'message_id'=>$mid,'attachments'=>(int)$upload['count']]); return '/tender/request?token='.rawurlencode($token).'&saved=1&attachments='.(int)$upload['count']; }
            return '/tender/request?token='.rawurlencode($token).'&error=empty';
            }
}
