<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadMailAccountService
{
    public function handle(string $path): void
    {
    require_login();Auth::requirePermission('customers.edit');$pdo=Database::pdo();$userId=(int)current_user_id();wenzel_m365_mail_schema_ensure($pdo);wenzel_m365_mail_migrate_legacy($pdo,$userId);
    if($path==='/admin/leads/mail-accounts/add-mailbox'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        csrf_check();$connectionId=(int)($_POST['connection_id']??0);$address=mb_strtolower(trim((string)($_POST['mailbox_address']??'')),'UTF-8');$name=trim((string)($_POST['display_name']??''));$canRead=!empty($_POST['can_read']);$canSend=!empty($_POST['can_send']);$sendMode=(string)($_POST['send_mode']??'send_as');if(!in_array($sendMode,['send_as','send_on_behalf'],true))$sendMode='send_as';
        try{
            if(!filter_var($address,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Bitte eine gültige Shared-Mailbox-Adresse eingeben.');
            if(!$canRead&&!$canSend)throw new RuntimeException('Bitte mindestens Lesen oder Senden aktivieren.');
            $c=wenzel_m365_mail_connection($pdo,$userId,$connectionId);if(!$c)throw new RuntimeException('Microsoft-Konto nicht gefunden.');
            $granted=(string)($c['granted_scopes']??'');
            if($canRead&&!wenzel_m365_scope_has($granted,'Mail.Read.Shared'))throw new RuntimeException('Für das Lesen einer Shared Mailbox fehlt die optionale Freigabe Mail.Read.Shared. Bitte zuerst „Shared-Mailbox-Funktionen freigeben“ verwenden.');
            if($canSend&&!wenzel_m365_scope_has($granted,'Mail.Send.Shared'))throw new RuntimeException('Für den Versand über eine Shared Mailbox fehlt die optionale Freigabe Mail.Send.Shared. Bitte zuerst „Shared-Mailbox-Funktionen freigeben“ verwenden.');
            $verification='configured';$verifiedAt=null;$graphMailboxId=null;$resolved=[];$lastError=null;
            if($canRead){
                $access=wenzel_m365_mail_access_token($pdo,$userId,$connectionId);
                try{$resolved=wenzel_m365_shared_mailbox_verify_read($access,$address);$graphMailboxId=trim((string)($resolved['id']??''))?:null;$verification='verified';$verifiedAt=date('Y-m-d H:i:s');}
                catch(Throwable $e){if(!$canSend)throw $e;$canRead=false;$lastError='Lesen deaktiviert: '.$e->getMessage();}
            }
            if($name==='')$name=trim((string)($resolved['displayName']??''))?:$address;
            $st=$pdo->prepare('INSERT INTO user_m365_mailboxes (connection_id,mailbox_address,graph_mailbox_id,display_name,mailbox_type,can_read,can_read_attachments,can_mark_read,can_send,send_mode,is_enabled,verification_status,verified_at,last_error,created_at,updated_at) VALUES (:connection_id,:address,:graph_mailbox_id,:display_name,"shared",:can_read,:can_read_attachments,0,:can_send,:send_mode,1,:verification,:verified_at,:last_error,NOW(),NOW()) ON DUPLICATE KEY UPDATE graph_mailbox_id=VALUES(graph_mailbox_id),display_name=VALUES(display_name),mailbox_type="shared",can_read=VALUES(can_read),can_read_attachments=VALUES(can_read_attachments),can_send=VALUES(can_send),send_mode=VALUES(send_mode),is_enabled=1,verification_status=VALUES(verification_status),verified_at=VALUES(verified_at),last_error=VALUES(last_error),updated_at=NOW()');
            $st->execute([':connection_id'=>$connectionId,':address'=>$address,':graph_mailbox_id'=>$graphMailboxId,':display_name'=>$name,':can_read'=>$canRead?1:0,':can_read_attachments'=>$canRead?1:0,':can_send'=>$canSend?1:0,':send_mode'=>$sendMode,':verification'=>$verification,':verified_at'=>$verifiedAt,':last_error'=>$lastError]);
            Audit::log('m365.mailbox.added',$userId,'user',(string)$userId,['connection_id'=>$connectionId,'mailbox'=>$address,'can_read'=>$canRead,'can_send'=>$canSend,'send_mode'=>$sendMode]);redirect('/admin/leads/mail-accounts?mailbox_added=1');
        }catch(Throwable $e){redirect('/admin/leads/mail-accounts?error='.urlencode($e->getMessage()));}
    }
    if($path==='/admin/leads/mail-accounts/update-mailbox'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        csrf_check();$mailboxId=(int)($_POST['mailbox_id']??0);$mb=wenzel_m365_mailbox($pdo,$userId,$mailboxId);if(!$mb)redirect('/admin/leads/mail-accounts?error='.urlencode('Postfach nicht gefunden.'));
        $canRead=!empty($_POST['can_read']);$canSend=!empty($_POST['can_send']);$sendMode=(string)($_POST['send_mode']??((string)$mb['send_mode']?:'send_as'));if(!in_array($sendMode,['own','send_as','send_on_behalf'],true))$sendMode=(string)$mb['mailbox_type']==='personal'?'own':'send_as';
        if((string)$mb['mailbox_type']==='personal'){$granted=(string)($mb['granted_scopes']??'');$canRead=wenzel_m365_scope_has($granted,'Mail.Read');$canSend=wenzel_m365_scope_has($granted,'Mail.Send');$sendMode='own';}
        if(!$canRead&&!$canSend)redirect('/admin/leads/mail-accounts?error='.urlencode('Mindestens Lesen oder Senden muss aktiviert bleiben.'));
        try{
            $granted=(string)($mb['granted_scopes']??'');
            if((string)$mb['mailbox_type']==='shared'&&$canRead&&!wenzel_m365_scope_has($granted,'Mail.Read.Shared'))throw new RuntimeException('Für das Lesen einer Shared Mailbox fehlt Mail.Read.Shared. Bitte die Shared-Mailbox-Funktionen für dieses Konto freigeben.');
            if((string)$mb['mailbox_type']==='shared'&&$canSend&&!wenzel_m365_scope_has($granted,'Mail.Send.Shared'))throw new RuntimeException('Für den Versand über eine Shared Mailbox fehlt Mail.Send.Shared. Bitte die Shared-Mailbox-Funktionen für dieses Konto freigeben.');
            $graphMailboxId=(string)($mb['graph_mailbox_id']??'');$lastError=null;
            if($canRead&&(string)$mb['mailbox_type']==='shared'){
                $access=wenzel_m365_mail_access_token($pdo,$userId,(int)$mb['connection_id']);
                try{$resolved=wenzel_m365_shared_mailbox_verify_read($access,(string)$mb['mailbox_address']);$graphMailboxId=trim((string)($resolved['id']??''))?:$graphMailboxId;}
                catch(Throwable $e){if(!$canSend)throw $e;$canRead=false;$lastError='Lesen deaktiviert: '.$e->getMessage();}
            }
            $pdo->prepare('UPDATE user_m365_mailboxes SET graph_mailbox_id=:graph_mailbox_id,can_read=:can_read,can_read_attachments=:can_read_attachments,can_send=:can_send,send_mode=:send_mode,verification_status=:verification,verified_at=:verified_at,last_error=:last_error,updated_at=NOW() WHERE id=:id')->execute([':graph_mailbox_id'=>$graphMailboxId!==''?$graphMailboxId:null,':can_read'=>$canRead?1:0,':can_read_attachments'=>$canRead?1:0,':can_send'=>$canSend?1:0,':send_mode'=>$sendMode,':verification'=>$canRead?'verified':'configured',':verified_at'=>$canRead?date('Y-m-d H:i:s'):null,':last_error'=>$lastError,':id'=>$mailboxId]);
            Audit::log('m365.mailbox.permissions_updated',$userId,'user',(string)$userId,['mailbox_id'=>$mailboxId,'can_read'=>$canRead,'can_send'=>$canSend,'send_mode'=>$sendMode]);redirect('/admin/leads/mail-accounts?mailbox_updated=1');
        }catch(Throwable $e){redirect('/admin/leads/mail-accounts?error='.urlencode($e->getMessage()));}
    }
    if($path==='/admin/leads/mail-accounts/remove-mailbox'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        csrf_check();$mailboxId=(int)($_POST['mailbox_id']??0);$mb=wenzel_m365_mailbox($pdo,$userId,$mailboxId);if($mb&&(string)$mb['mailbox_type']==='shared'){$pdo->prepare('DELETE FROM user_m365_mailboxes WHERE id=:id')->execute([':id'=>$mailboxId]);Audit::log('m365.mailbox.removed',$userId,'user',(string)$userId,['mailbox'=>(string)$mb['mailbox_address']]);}redirect('/admin/leads/mail-accounts');
    }
    if($path==='/admin/leads/mail-accounts/set-default'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        csrf_check();$connectionId=(int)($_POST['connection_id']??0);$mailboxId=(int)($_POST['mailbox_id']??0);$mb=wenzel_m365_mailbox($pdo,$userId,$mailboxId);if(!$mb||(int)$mb['connection_id']!==$connectionId||empty($mb['can_read']))redirect('/admin/leads/mail-accounts?error='.urlencode('Ungültige Standardauswahl für den E-Mail-Eingang.'));
        $pdo->prepare('UPDATE user_m365_connections SET is_default_mail=(id=:connection_id) WHERE user_id=:user_id')->execute([':connection_id'=>$connectionId,':user_id'=>$userId]);
        $pdo->prepare('INSERT INTO user_m365_mail_preferences (user_id,default_connection_id,default_mailbox_id,default_folder_id,default_folder_name,remember_last_selection,last_connection_id,last_mailbox_id,last_folder_id,last_folder_name,created_at,updated_at) VALUES (:user_id,:default_connection_id,:default_mailbox_id,"inbox","Posteingang",1,:last_connection_id,:last_mailbox_id,"inbox","Posteingang",NOW(),NOW()) ON DUPLICATE KEY UPDATE default_connection_id=VALUES(default_connection_id),default_mailbox_id=VALUES(default_mailbox_id),last_connection_id=VALUES(last_connection_id),last_mailbox_id=VALUES(last_mailbox_id),last_folder_id=VALUES(last_folder_id),last_folder_name=VALUES(last_folder_name),updated_at=NOW()')->execute([':user_id'=>$userId,':default_connection_id'=>$connectionId,':default_mailbox_id'=>$mailboxId,':last_connection_id'=>$connectionId,':last_mailbox_id'=>$mailboxId]);redirect('/admin/leads/mail-accounts?default_saved=1');
    }
    if($path==='/admin/leads/mail-accounts/set-default-sender'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        csrf_check();$mailboxId=(int)($_POST['mailbox_id']??0);$mb=wenzel_m365_mailbox($pdo,$userId,$mailboxId);if(!$mb||empty($mb['can_send']))redirect('/admin/leads/mail-accounts?error='.urlencode('Ungültiger Standardabsender.'));
        $ids=array_map(static fn($r)=>(int)$r['id'],wenzel_m365_mailboxes($pdo,$userId));if($ids){$pdo->prepare('UPDATE user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id SET m.is_default_sender=0 WHERE c.user_id=:user_id')->execute([':user_id'=>$userId]);}
        $pdo->prepare('UPDATE user_m365_mailboxes SET is_default_sender=1 WHERE id=:id')->execute([':id'=>$mailboxId]);
        $pdo->prepare('INSERT INTO user_m365_mail_preferences (user_id,default_sender_mailbox_id,last_sender_mailbox_id,created_at,updated_at) VALUES (:user_id,:default_sender_mailbox_id,:last_sender_mailbox_id,NOW(),NOW()) ON DUPLICATE KEY UPDATE default_sender_mailbox_id=VALUES(default_sender_mailbox_id),last_sender_mailbox_id=VALUES(last_sender_mailbox_id),updated_at=NOW()')->execute([':user_id'=>$userId,':default_sender_mailbox_id'=>$mailboxId,':last_sender_mailbox_id'=>$mailboxId]);redirect('/admin/leads/mail-accounts?sender_default_saved=1');
    }
    if($path==='/admin/leads/mail-accounts/disconnect'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        csrf_check();$connectionId=(int)($_POST['connection_id']??0);$c=wenzel_m365_mail_connection($pdo,$userId,$connectionId);if($c){$pdo->prepare('DELETE FROM user_m365_mailboxes WHERE connection_id=:id')->execute([':id'=>$connectionId]);$pdo->prepare('DELETE FROM user_m365_connections WHERE id=:id AND user_id=:user_id')->execute([':id'=>$connectionId,':user_id'=>$userId]);Audit::log('m365.mail_connection.disconnected',$userId,'user',(string)$userId,['connection_id'=>$connectionId,'email'=>(string)$c['microsoft_email']]);}redirect('/admin/leads/mail-accounts?disconnected=1');
    }
    $connections=wenzel_m365_mail_connections($pdo,$userId);$mailboxes=wenzel_m365_mailboxes($pdo,$userId);$pref=wenzel_m365_mail_preferences($pdo,$userId);$mailStatus=wenzel_m365_mail_status($pdo,$userId,false);$byConnection=[];foreach($mailboxes as $mb)$byConnection[(int)$mb['connection_id']][]=$mb;
        echo (new \App\Views\ViewRenderer())->render('leads/mail-accounts', get_defined_vars());
    }
}
