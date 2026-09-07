<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class M365SelectionService
{
    public static function preferences(PDO $pdo,int $userId): array {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);$st=$pdo->prepare('SELECT * FROM user_m365_mail_preferences WHERE user_id=:user_id LIMIT 1');$st->execute([':user_id'=>$userId]);$r=$st->fetch();return $r?:[];
    }

    public static function selection(PDO $pdo,int $userId,int $connectionId=0,int $mailboxId=0,string $folderId=''): array {
        $connections=\App\Services\M365ConnectionService::all($pdo,$userId);$mailboxes=\App\Services\M365MailboxService::all($pdo,$userId);$pref=\App\Services\M365SelectionService::preferences($pdo,$userId);
        if($connectionId<1)$connectionId=(int)(($pref['remember_last_selection']??1)?($pref['last_connection_id']??0):($pref['default_connection_id']??0));
        if($connectionId<1){foreach($connections as $c){if(!empty($c['is_default_mail'])){$connectionId=(int)$c['id'];break;}}}
        if($connectionId<1&&$connections)$connectionId=(int)$connections[0]['id'];
        if($mailboxId<1)$mailboxId=(int)(($pref['remember_last_selection']??1)?($pref['last_mailbox_id']??0):($pref['default_mailbox_id']??0));
        $selectedMailbox=null;foreach($mailboxes as $m){if((int)$m['id']===$mailboxId&&(int)$m['connection_id']===$connectionId&&\App\Services\M365MailboxService::canRead($m)){$selectedMailbox=$m;break;}}
        if(!$selectedMailbox){foreach($mailboxes as $m){if((int)$m['connection_id']===$connectionId&&\App\Services\M365MailboxService::canRead($m)){$selectedMailbox=$m;$mailboxId=(int)$m['id'];break;}}}
        if(!$selectedMailbox){foreach($mailboxes as $m){if(\App\Services\M365MailboxService::canRead($m)){$selectedMailbox=$m;$mailboxId=(int)$m['id'];$connectionId=(int)$m['connection_id'];break;}}}
        if($folderId==='')$folderId=(string)(($pref['remember_last_selection']??1)?($pref['last_folder_id']??''):($pref['default_folder_id']??''));
        if($folderId==='')$folderId='inbox';
        return ['connections'=>$connections,'mailboxes'=>$mailboxes,'preferences'=>$pref,'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'folder_id'=>$folderId,'mailbox'=>$selectedMailbox];
    }

    public static function status(PDO $pdo,int $userId,bool $verifyToken=false): array {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);\App\Services\M365ConnectionService::migrateLegacy($pdo,$userId);
        $connections=\App\Services\M365ConnectionService::all($pdo,$userId);
        if(!$connections)return ['ok'=>false,'reason'=>'missing','message'=>'Für Ihr Benutzerkonto ist noch kein Microsoft-Mailkonto verbunden. Bitte verbinden Sie Ihr Microsoft-Konto, damit E-Mail-Eingang und Versand funktionieren.'];
        $connected=[];$errorConnections=[];
        foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected')$connected[]=$connection;else $errorConnections[]=$connection;}
        if(!$connected){
            $lastError='';foreach($errorConnections as $connection){$lastError=trim((string)($connection['last_error']??''));if($lastError!=='')break;}
            return ['ok'=>false,'reason'=>'reconnect','message'=>'Ihre Microsoft-Mailverbindung ist nicht aktiv und muss erneuert werden.'.($lastError!==''?' Letzter Fehler: '.$lastError:'')];
        }
        $hasMailScope=false;
        foreach($connected as $connection){
            $scopes=(string)($connection['granted_scopes']??'');
            if(\App\Services\M365ScopeService::has($scopes,'Mail.Read')||\App\Services\M365ScopeService::has($scopes,'Mail.Send')||\App\Services\M365ScopeService::has($scopes,'Mail.Read.Shared')||\App\Services\M365ScopeService::has($scopes,'Mail.Send.Shared')){$hasMailScope=true;break;}
        }
        if(!$hasMailScope)return ['ok'=>false,'reason'=>'permissions','message'=>'Die Microsoft-Verbindung ist vorhanden, aber die Mail-Berechtigungen fehlen. Bitte geben Sie das Mailkonto erneut frei.'];
        $mailboxes=\App\Services\M365MailboxService::all($pdo,$userId);$readableMailbox=null;
        foreach($mailboxes as $mailbox){
            if(!\App\Services\M365MailboxService::canRead($mailbox))continue;
            $readableMailbox=$mailbox;break;
        }
        if(!$readableMailbox)return ['ok'=>false,'reason'=>'mailbox','message'=>'Die Verbindung ist vorhanden, aber es ist kein lesbares Postfach eingerichtet. Bitte verbinden oder aktivieren Sie ein Postfach für den E-Mail-Eingang.'];
        if($verifyToken){
            try{\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,(int)$readableMailbox['connection_id']);}
            catch(Throwable $e){return ['ok'=>false,'reason'=>'reconnect','message'=>'Ihre Microsoft-Mailverbindung muss erneuert werden. '.$e->getMessage()];}
        }
        return ['ok'=>true,'reason'=>'ok','message'=>'Microsoft-Mailverbindung ist aktiv.'];
    }

    public static function saveLast(PDO $pdo,int $userId,int $connectionId,int $mailboxId,string $folderId,string $folderName): void {
        $st=$pdo->prepare('INSERT INTO user_m365_mail_preferences (user_id,remember_last_selection,last_connection_id,last_mailbox_id,last_folder_id,last_folder_name,created_at,updated_at) VALUES (:user_id,1,:connection_id,:mailbox_id,:folder_id,:folder_name,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_connection_id=VALUES(last_connection_id),last_mailbox_id=VALUES(last_mailbox_id),last_folder_id=VALUES(last_folder_id),last_folder_name=VALUES(last_folder_name),updated_at=NOW()');
        $st->execute([':user_id'=>$userId,':connection_id'=>$connectionId,':mailbox_id'=>$mailboxId,':folder_id'=>$folderId,':folder_name'=>$folderName]);
    }
}
