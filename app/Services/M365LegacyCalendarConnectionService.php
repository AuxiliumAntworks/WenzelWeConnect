<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

use Throwable;
use RuntimeException;

final class M365LegacyCalendarConnectionService
{
    public static function find(\PDO $pdo,int $userId): ?array {
        \App\Services\M365CalendarSchemaService::ensure($pdo);
        $st=$pdo->prepare('SELECT * FROM user_m365_calendar_connections WHERE user_id=:user_id LIMIT 1');
        $st->execute([':user_id'=>$userId]); $r=$st->fetch(); return $r?:null;
    }

    public static function save(\PDO $pdo,int $userId,array $token,array $me): void {
        $email=trim((string)($me['mail']??$me['userPrincipalName']??''));
        $access=(string)($token['access_token']??''); $refresh=(string)($token['refresh_token']??'');
        $expires=time()+(int)($token['expires_in']??3600)-120;
        $sql='INSERT INTO user_m365_calendar_connections (user_id,microsoft_email,access_token,refresh_token,token_expires_at,connection_status,last_error,connected_at,created_at,updated_at) VALUES (:user_id,:email,:access,:refresh,:expires,"connected",NULL,NOW(),NOW(),NOW()) ON DUPLICATE KEY UPDATE microsoft_email=VALUES(microsoft_email),access_token=VALUES(access_token),refresh_token=IF(VALUES(refresh_token)<>"",VALUES(refresh_token),refresh_token),token_expires_at=VALUES(token_expires_at),connection_status="connected",last_error=NULL,connected_at=NOW(),updated_at=NOW()';
        $pdo->prepare($sql)->execute([':user_id'=>$userId,':email'=>$email,':access'=>$access,':refresh'=>$refresh,':expires'=>$expires]);
    }

    public static function accessToken(\PDO $pdo,int $userId): string {
        if(\App\Core\DatabaseSchema::tableExists($pdo,'user_m365_connections')){
            try{$st=$pdo->prepare('SELECT id FROM user_m365_connections WHERE user_id=:user_id AND is_default_calendar=1 AND connection_status IN ("connected","error") ORDER BY id ASC LIMIT 1');$st->execute([':user_id'=>$userId]);$connectionId=(int)($st->fetchColumn()?:0);if($connectionId>0)return \App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,$connectionId);}catch(Throwable $e){error_log('Unified Microsoft token fallback: '.$e->getMessage());}
        }
        $c=\App\Services\M365LegacyCalendarConnectionService::find($pdo,$userId);
        if(!$c) throw new RuntimeException('Für diesen Benutzer besteht keine Microsoft-Kalenderverbindung.');
        if((string)$c['access_token']!=='' && (int)$c['token_expires_at']>time()+60) return (string)$c['access_token'];
        $clientId=\App\Services\M365UserOAuthConfig::clientId(); $secret=\App\Services\M365UserOAuthConfig::clientSecret(); $refresh=(string)($c['refresh_token']??'');
        if($clientId===''||$secret===''||$refresh==='') throw new RuntimeException('Microsoft-Kalenderverbindung muss erneut hergestellt werden.');
        // Scope bewusst nicht mitsenden: Microsoft erneuert damit nur die beim
        // ursprünglichen Consent gewährten Berechtigungen und erweitert sie nicht.
        $token=\App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.\App\Services\M365UserOAuthConfig::tenant().'/oauth2/v2.0/token',[
            'client_id'=>$clientId,'client_secret'=>$secret,'grant_type'=>'refresh_token','refresh_token'=>$refresh
        ]);
        $access=(string)($token['access_token']??''); if($access==='') throw new RuntimeException('Microsoft hat kein neues Access Token geliefert.');
        $newRefresh=(string)($token['refresh_token']??$refresh); $expires=time()+(int)($token['expires_in']??3600)-120;
        $pdo->prepare('UPDATE user_m365_calendar_connections SET access_token=:access,refresh_token=:refresh,token_expires_at=:expires,connection_status="connected",last_error=NULL,updated_at=NOW() WHERE user_id=:user_id')->execute([':access'=>$access,':refresh'=>$newRefresh,':expires'=>$expires,':user_id'=>$userId]);
        return $access;
    }
    public static function disconnect(PDO $pdo, int $userId): void
    {
        \App\Services\M365CalendarSchemaService::ensure($pdo);
        $pdo->prepare('DELETE FROM user_m365_calendar_connections WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
    }
}
