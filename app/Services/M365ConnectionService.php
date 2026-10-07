<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;

final class M365ConnectionService
{
    public static function reconnectProfile(PDO $pdo,int $userId,int $connectionId): array {
        $connection=\App\Services\M365ConnectionService::find($pdo,$userId,$connectionId);
        if(!$connection)throw new RuntimeException('Die ausgewählte Microsoft-Verbindung wurde nicht gefunden.');
        $scopes=['openid profile email offline_access User.Read'];
        $syncLegacyCalendar=!empty($connection['is_default_calendar']);
        // Additional tenant calendars retain their consent without replacing the legacy default.
        $needsCalendar=$syncLegacyCalendar || M365ScopeService::has((string)($connection['granted_scopes']??''),'Calendars.ReadWrite');
        if($needsCalendar)$scopes[]='Mail.Read Calendars.ReadWrite MailboxSettings.ReadWrite';
        if(M365ScopeService::has((string)($connection['granted_scopes']??''),'Calendars.ReadWrite.Shared'))$scopes[]='Calendars.ReadWrite.Shared';
        $st=$pdo->prepare('SELECT mailbox_type,can_read,can_send,is_enabled FROM user_m365_mailboxes WHERE connection_id=:connection_id');
        $st->execute([':connection_id'=>$connectionId]);
        $needsPersonalRead=false;$needsPersonalSend=false;$needsSharedRead=false;$needsSharedSend=false;
        foreach($st->fetchAll()?:[] as $mailbox){
            if(empty($mailbox['is_enabled']))continue;
            $isShared=(string)($mailbox['mailbox_type']??'personal')==='shared';
            if($isShared){
                if(!empty($mailbox['can_read']))$needsSharedRead=true;
                if(!empty($mailbox['can_send']))$needsSharedSend=true;
            }else{
                if(!empty($mailbox['can_read']))$needsPersonalRead=true;
                if(!empty($mailbox['can_send']))$needsPersonalSend=true;
            }
        }
        if($needsPersonalRead||$needsSharedRead)$scopes[]='Mail.Read Mail.ReadWrite';
        if($needsPersonalSend||$needsSharedSend)$scopes[]='Mail.Send';
        if($needsSharedRead)$scopes[]='Mail.Read.Shared Mail.ReadWrite.Shared';
        if($needsSharedSend)$scopes[]='Mail.Send.Shared';
        return [
            'connection'=>$connection,
            'scope'=>\App\Services\M365ScopeService::join($scopes),
            'sync_calendar'=>$syncLegacyCalendar,
            'uses_shared'=>$needsSharedRead||$needsSharedSend,
        ];
    }

    public static function save(PDO $pdo,int $userId,array $token,array $me,bool $makeDefault=false): int {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $access=(string)($token['access_token']??'');$refresh=(string)($token['refresh_token']??'');
        $claims=\App\Services\M365TokenCipher::claims($access);
        $tenant=trim((string)($claims['tid']??\App\Services\M365UserOAuthConfig::tenant()));
        $msId=trim((string)($me['id']??$claims['oid']??''));
        $email=mb_strtolower(trim((string)($me['mail']??$me['userPrincipalName']??$claims['preferred_username']??'')),'UTF-8');
        if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Microsoft hat keine gültige Konto-E-Mail-Adresse geliefert.');
        if($msId==='')$msId='email:'.$email;
        $display=trim((string)($me['displayName']??$email));
        $expires=time()+(int)($token['expires_in']??3600)-120;
        $scope=trim((string)($token['scope']??$claims['scp']??''));
        $find=$pdo->prepare('SELECT id,is_default_mail FROM user_m365_connections WHERE user_id=:user_id AND tenant_id=:tenant_id AND microsoft_user_id=:microsoft_user_id LIMIT 1');
        $find->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$msId]);$existing=$find->fetch();
        if(!$existing){$legacyFind=$pdo->prepare('SELECT id,is_default_mail FROM user_m365_connections WHERE user_id=:user_id AND LOWER(microsoft_email)=:email AND (microsoft_user_id LIKE "legacy:%" OR microsoft_user_id LIKE "email:%") ORDER BY id LIMIT 1');$legacyFind->execute([':user_id'=>$userId,':email'=>$email]);$existing=$legacyFind->fetch();}
        if(!$existing){$countSt=$pdo->prepare('SELECT COUNT(*) FROM user_m365_connections WHERE user_id=:user_id');$countSt->execute([':user_id'=>$userId]);$makeDefault=$makeDefault||((int)$countSt->fetchColumn()===0);}
        if($makeDefault)$pdo->prepare('UPDATE user_m365_connections SET is_default_mail=0 WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
        if($existing){
            $id=(int)$existing['id'];
            $sets=['tenant_id=:tenant_id','microsoft_user_id=:microsoft_user_id','microsoft_email=:email','display_name=:display_name','access_token_cipher=:access','token_expires_at=:expires','granted_scopes=:scopes','connection_status="connected"','last_error=NULL','connected_at=NOW()','updated_at=NOW()'];
            $params=[':tenant_id'=>$tenant,':microsoft_user_id'=>$msId,':email'=>$email,':display_name'=>$display,':access'=>\App\Services\M365TokenCipher::encrypt($pdo, $access),':expires'=>$expires,':scopes'=>$scope,':id'=>$id];
            if($refresh!==''){$sets[]='refresh_token_cipher=:refresh';$params[':refresh']=\App\Services\M365TokenCipher::encrypt($pdo, $refresh);}
            if($makeDefault)$sets[]='is_default_mail=1';
            $pdo->prepare('UPDATE user_m365_connections SET '.implode(',',$sets).' WHERE id=:id')->execute($params);
        }else{
            $st=$pdo->prepare('INSERT INTO user_m365_connections (user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,access_token_cipher,refresh_token_cipher,token_expires_at,granted_scopes,connection_status,is_default_mail,last_error,connected_at,created_at,updated_at) VALUES (:user_id,:tenant_id,:microsoft_user_id,:email,:display_name,:access,:refresh,:expires,:scopes,"connected",:is_default,NULL,NOW(),NOW(),NOW())');
            $st->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$msId,':email'=>$email,':display_name'=>$display,':access'=>\App\Services\M365TokenCipher::encrypt($pdo, $access),':refresh'=>\App\Services\M365TokenCipher::encrypt($pdo, $refresh),':expires'=>$expires,':scopes'=>$scope,':is_default'=>$makeDefault?1:0]);
            $find->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$msId]);
            $id=(int)(($find->fetch() ?: [])['id'] ?? 0);
            if ($id < 1) { throw new RuntimeException('Die gespeicherte Microsoft-Verbindung wurde nicht gefunden.'); }
        }
        $canRead=\App\Services\M365ScopeService::has($scope,'Mail.Read');
        $canSend=\App\Services\M365ScopeService::has($scope,'Mail.Send');
        $verification=($canRead||$canSend)?'verified':'connected';
        $mb=$pdo->prepare('INSERT INTO user_m365_mailboxes (connection_id,mailbox_address,display_name,mailbox_type,can_read,can_read_attachments,can_mark_read,can_send,send_mode,is_enabled,verification_status,verified_at,last_error,created_at,updated_at) VALUES (:connection_id,:address,:display_name,"personal",:can_read,:can_read_attachments,0,:can_send,"own",1,:verification,NOW(),NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),mailbox_type="personal",can_read=VALUES(can_read),can_read_attachments=VALUES(can_read_attachments),can_send=VALUES(can_send),send_mode="own",is_enabled=1,verification_status=VALUES(verification_status),verified_at=NOW(),last_error=NULL,updated_at=NOW()');
        $mb->execute([':connection_id'=>$id,':address'=>$email,':display_name'=>$display,':can_read'=>$canRead?1:0,':can_read_attachments'=>$canRead?1:0,':can_send'=>$canSend?1:0,':verification'=>$verification]);
        return $id;
    }

    public static function migrateLegacy(PDO $pdo,int $userId): void {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $legacy=\App\Services\M365LegacyCalendarConnectionService::find($pdo,$userId);if(!$legacy)return;
        $email=mb_strtolower(trim((string)($legacy['microsoft_email']??'')),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL))return;
        $exists=$pdo->prepare('SELECT id,microsoft_user_id FROM user_m365_connections WHERE user_id=:user_id AND LOWER(microsoft_email)=:email ORDER BY id LIMIT 1');$exists->execute([':user_id'=>$userId,':email'=>$email]);$existing=$exists->fetch();$existingId=(int)($existing['id']??0);
        if($existingId>0){
            if(str_starts_with((string)($existing['microsoft_user_id']??''),'legacy:')){
                // v1352 hat bei der Legacy-Übernahme irrtümlich erweiterte Scopes
                // eingetragen. Legacy-Verbindungen stammen sicher aus dem bewährten
                // Standardprofil und werden hier entsprechend korrigiert.
                $pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=1,granted_scopes=:scopes WHERE id=:id')->execute([':scopes'=>\App\Services\M365ScopeService::standard(),':id'=>$existingId]);
                $pdo->prepare('UPDATE user_m365_mailboxes SET can_read=1,can_read_attachments=1,can_send=0,send_mode="own" WHERE connection_id=:id AND mailbox_type="personal"')->execute([':id'=>$existingId]);
            }else{$pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=1 WHERE id=:id')->execute([':id'=>$existingId]);}
            return;
        }
        $token=['access_token'=>(string)($legacy['access_token']??''),'refresh_token'=>(string)($legacy['refresh_token']??''),'expires_in'=>max(120,(int)($legacy['token_expires_at']??0)-time()+120),'scope'=>\App\Services\M365ScopeService::standard()];
        $me=['id'=>'legacy:'.hash('sha256',$email),'mail'=>$email,'displayName'=>$email];
        try{$id=\App\Services\M365ConnectionService::save($pdo,$userId,$token,$me,false);$pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=1 WHERE id=:id')->execute([':id'=>$id]);}catch(Throwable $e){error_log('M365 legacy mail migration: '.$e->getMessage());}
    }

    public static function all(PDO $pdo,int $userId): array {
        \App\Services\M365ConnectionService::migrateLegacy($pdo,$userId);
        \App\Services\M365MailboxService::ensurePersonal($pdo,$userId);
        $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id ORDER BY is_default_mail DESC,display_name,microsoft_email,id');$st->execute([':user_id'=>$userId]);return $st->fetchAll()?:[];
    }

    public static function find(PDO $pdo,int $userId,int $connectionId): ?array {
        \App\Services\M365ConnectionService::migrateLegacy($pdo,$userId);
        $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE id=:id AND user_id=:user_id LIMIT 1');$st->execute([':id'=>$connectionId,':user_id'=>$userId]);$r=$st->fetch();return $r?:null;
    }
    public static function setDefaultCalendar(PDO $pdo, int $userId, int $connectionId): void
    {
        if (!self::find($pdo, $userId, $connectionId)) { throw new RuntimeException('Microsoft-Konto nicht gefunden.'); }
        $pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=(id=:connection_id) WHERE user_id=:user_id')
            ->execute([':connection_id'=>$connectionId, ':user_id'=>$userId]);
    }

    public static function assertRenewedIdentity(array $oauth, array $me): void
    {
            $expectedId=trim((string)($oauth['expected_microsoft_user_id']??''));$expectedEmail=mb_strtolower(trim((string)($oauth['expected_email']??'')),'UTF-8');$actualId=trim((string)($me['id']??''));$actualEmail=mb_strtolower(trim((string)($me['mail']??$me['userPrincipalName']??'')),'UTF-8');
            if($expectedId!==''&&!str_starts_with($expectedId,'legacy:')&&!str_starts_with($expectedId,'email:')&&$actualId!==''&&!hash_equals($expectedId,$actualId))throw new RuntimeException('Es wurde ein anderes Microsoft-Konto ausgewählt. Bitte die Verbindung mit '.$expectedEmail.' erneuern.');
            if($expectedEmail!==''&&$actualEmail!==''&&!hash_equals($expectedEmail,$actualEmail))throw new RuntimeException('Es wurde ein anderes Microsoft-Konto ausgewählt. Bitte die Verbindung mit '.$expectedEmail.' erneuern.');
    }
}
