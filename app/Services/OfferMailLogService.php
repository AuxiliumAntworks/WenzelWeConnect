<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class OfferMailLogService
{
    public static function record(PDO $pdo, int $offerId, ?int $actorId, array $values, ?array $sender = null): void
    {
        $values += ['to_email'=>'', 'cc_email'=>'', 'bcc_email'=>'', 'reply_to_email'=>'', 'subject'=>'', 'body'=>'', 'attachment_filename'=>null, 'status'=>'failed', 'error_message'=>'', 'from_email'=>null];
        $params = [':offer_id'=>$offerId, ':sent_by'=>$actorId, ':sender_connection_id'=>(int)($sender['connection_id'] ?? 0) ?: null, ':sender_mailbox_id'=>(int)($sender['id'] ?? 0) ?: null];
        foreach (['to_email','cc_email','bcc_email','reply_to_email','subject','body','attachment_filename','status','error_message','from_email'] as $key) { $params[':'.$key] = $values[$key]; }
        $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,:bcc_email,:reply_to_email,:subject,:body,:attachment_filename,:status,:error_message,:sender_connection_id,:sender_mailbox_id,:from_email,NOW())')->execute($params);
    }
}
