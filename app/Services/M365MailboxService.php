<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class M365MailboxService
{
    public static function ensurePersonal(PDO $pdo,int $userId): void {
        $st=$pdo->prepare('SELECT id,microsoft_email,display_name,granted_scopes FROM user_m365_connections WHERE user_id=:user_id AND connection_status="connected"');
        $st->execute([':user_id'=>$userId]);
        $save=$pdo->prepare('INSERT INTO user_m365_mailboxes (connection_id,mailbox_address,display_name,mailbox_type,can_read,can_read_attachments,can_mark_read,can_send,send_mode,is_enabled,verification_status,verified_at,last_error,created_at,updated_at) VALUES (:connection_id,:address,:display_name,"personal",:can_read,:can_read_attachments,0,:can_send,"own",1,:verification,NOW(),NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),mailbox_type="personal",can_read=VALUES(can_read),can_read_attachments=VALUES(can_read_attachments),can_send=VALUES(can_send),send_mode="own",is_enabled=1,verification_status=VALUES(verification_status),verified_at=NOW(),last_error=NULL,updated_at=NOW()');
        foreach($st->fetchAll()?:[] as $connection){
            $email=mb_strtolower(trim((string)($connection['microsoft_email']??'')),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;
            $scopes=(string)($connection['granted_scopes']??'');$canRead=\App\Services\M365ScopeService::has($scopes,'Mail.Read');$canSend=\App\Services\M365ScopeService::has($scopes,'Mail.Send');
            if(!$canRead&&!$canSend)continue;
            $display=trim((string)($connection['display_name']??''));if($display==='')$display=$email;
            $save->execute([':connection_id'=>(int)$connection['id'],':address'=>$email,':display_name'=>$display,':can_read'=>$canRead?1:0,':can_read_attachments'=>$canRead?1:0,':can_send'=>$canSend?1:0,':verification'=>($canRead||$canSend)?'verified':'connected']);
        }
    }

    public static function all(PDO $pdo,int $userId,int $connectionId=0): array {
        \App\Services\M365ConnectionService::migrateLegacy($pdo,$userId);
        \App\Services\M365MailboxService::ensurePersonal($pdo,$userId);
        $sql='SELECT m.*,c.user_id,c.microsoft_email connection_email,c.display_name connection_name,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id WHERE c.user_id=:user_id';$params=[':user_id'=>$userId];
        if($connectionId>0){$sql.=' AND c.id=:connection_id';$params[':connection_id']=$connectionId;}
        $sql.=' ORDER BY c.is_default_mail DESC,c.display_name,m.mailbox_type="personal" DESC,m.display_name,m.mailbox_address';
        $st=$pdo->prepare($sql);$st->execute($params);return $st->fetchAll()?:[];
    }

    public static function find(PDO $pdo,int $userId,int $mailboxId): ?array {
        $st=$pdo->prepare('SELECT m.*,c.user_id,c.microsoft_email connection_email,c.display_name connection_name,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id WHERE m.id=:id AND c.user_id=:user_id LIMIT 1');$st->execute([':id'=>$mailboxId,':user_id'=>$userId]);$r=$st->fetch();return $r?:null;
    }

    public static function canRead(array $mailbox): bool {
        if((string)($mailbox['connection_status']??'')!=='connected'||empty($mailbox['is_enabled'])||empty($mailbox['can_read']))return false;
        $scopes=(string)($mailbox['granted_scopes']??'');$type=(string)($mailbox['mailbox_type']??'personal');
        if($type==='shared')return \App\Services\M365ScopeService::has($scopes,'Mail.Read.Shared');
        return \App\Services\M365ScopeService::has($scopes,'Mail.Read');
    }

    public static function graphBase(array $mailbox): string {
        $type=(string)($mailbox['mailbox_type']??'personal');$address=trim((string)($mailbox['graph_mailbox_id']??''));if($address==='')$address=trim((string)($mailbox['mailbox_address']??''));
        return $type==='personal'?'https://graph.microsoft.com/v1.0/me':'https://graph.microsoft.com/v1.0/users/'.rawurlencode($address);
    }

    public static function messageUrl(array $mailbox,string $messageId,string $suffix=''): string {
        return \App\Services\M365MailboxService::graphBase($mailbox).'/messages/'.rawurlencode($messageId).$suffix;
    }
}
