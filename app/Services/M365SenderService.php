<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class M365SenderService
{
    public static function options(PDO $pdo,int $userId): array {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);\App\Services\M365ConnectionService::migrateLegacy($pdo,$userId);
        $st=$pdo->prepare('SELECT m.*,c.microsoft_email connection_email,c.display_name connection_name,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id WHERE c.user_id=:user_id AND c.connection_status="connected" AND m.is_enabled=1 AND m.can_send=1 ORDER BY m.is_default_sender DESC,c.is_default_mail DESC,c.display_name,m.mailbox_type="personal" DESC,m.display_name,m.mailbox_address');
        $st->execute([':user_id'=>$userId]);$rows=$st->fetchAll()?:[];
        return array_values(array_filter($rows,static function(array $row): bool {
            $scopes=(string)($row['granted_scopes']??'');
            if(!\App\Services\M365ScopeService::has($scopes,'Mail.Send'))return false;
            return (string)($row['mailbox_type']??'personal')!=='shared'||\App\Services\M365ScopeService::has($scopes,'Mail.Send.Shared');
        }));
    }

    public static function selection(PDO $pdo,int $userId,int $mailboxId=0,bool $withToken=false): ?array {
        $options=\App\Services\M365SenderService::options($pdo,$userId);$pref=\App\Services\M365SelectionService::preferences($pdo,$userId);
        if($mailboxId<1)$mailboxId=(int)($pref['last_sender_mailbox_id']??$pref['default_sender_mailbox_id']??0);
        $sender=null;foreach($options as $option){if((int)$option['id']===$mailboxId){$sender=$option;break;}}
        if(!$sender){foreach($options as $option){if(!empty($option['is_default_sender'])){$sender=$option;break;}}}
        if(!$sender&&$options)$sender=$options[0];
        if(!$sender)return null;
        if($withToken){$sender['access_token']=\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,(int)$sender['connection_id']);}
        return $sender;
    }

    public static function saveLast(PDO $pdo,int $userId,int $mailboxId): void {
        $pdo->prepare('INSERT INTO user_m365_mail_preferences (user_id,last_sender_mailbox_id,created_at,updated_at) VALUES (:user_id,:mailbox_id,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_sender_mailbox_id=VALUES(last_sender_mailbox_id),updated_at=NOW()')->execute([':user_id'=>$userId,':mailbox_id'=>$mailboxId]);
    }

    public static function context(PDO $pdo,int $userId,int $mailboxId,array $user=[]): array {
        $sender=\App\Services\M365SenderService::selection($pdo,$userId,$mailboxId,true);
        if(!$sender&&$mailboxId>0)throw new RuntimeException('Der ausgewählte Microsoft-Absender ist nicht verfügbar oder nicht zum Versand freigegeben.');
        if(!$sender){[$email,$name,$reply]=\App\Services\MailSenderService::context($user);return [$email,$name,$reply,null];}
        $email=(string)$sender['mailbox_address'];$name=trim((string)($sender['display_name']??''))?:$email;
        $reply=\App\Services\MailAddressService::validOrEmpty((string)($sender['reply_to_address']??''));if($reply==='')$reply=\App\Services\MailSenderService::replyTo($user);
        \App\Services\M365SenderService::saveLast($pdo,$userId,(int)$sender['id']);return [$email,$name,$reply,$sender];
    }
}
