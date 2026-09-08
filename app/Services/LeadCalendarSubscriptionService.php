<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTime;
use DateTimeZone;
use App\Services\OfferSettingStore;

final class LeadCalendarSubscriptionService
{
    public static function webhookUrl(PDO $pdo, array $server): string {
        $base=trim((string)OfferSettingStore::get($pdo, 'app_url',OfferSettingStore::get($pdo, 'app_base_url','')));
        if($base===''){$scheme=(!empty($server['HTTPS'])&&$server['HTTPS']!=='off')?'https':'http';$base=$scheme.'://'.($server['HTTP_HOST']??'localhost');}
        return rtrim($base,'/').'/webhooks/microsoft/lead-calendar';
    }

    public static function ensure(?int $actorId, array $server, \PDO $pdo,int $userId,bool $force=false): array {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $calendarId=\App\Services\LeadCalendarProvisionService::main($actorId, $pdo,$userId); $access=\App\Services\M365LegacyCalendarConnectionService::accessToken($pdo,$userId);
        $st=$pdo->prepare('SELECT * FROM lead_calendar_subscriptions WHERE user_id=:uid LIMIT 1');$st->execute([':uid'=>$userId]);$row=$st->fetch()?:null;
        if(!$force && $row && (string)$row['status']==='active' && !empty($row['expiration_at']) && strtotime((string)$row['expiration_at'])>time()+86400) return $row;
        $expiration=(new DateTime('now',new DateTimeZone('UTC')))->modify('+2 days')->format('Y-m-d\\TH:i:s\\Z');
        $clientState=$row && !empty($row['client_state'])?(string)$row['client_state']:bin2hex(random_bytes(24));
        try{
            if($row && !empty($row['subscription_id'])){
                $res=\App\Services\GraphClient::request('PATCH','https://graph.microsoft.com/v1.0/subscriptions/'.rawurlencode((string)$row['subscription_id']),$access,['expirationDateTime'=>$expiration]);
                $subId=(string)($res['id']??$row['subscription_id']);
            }else{
                $res=\App\Services\GraphClient::request('POST','https://graph.microsoft.com/v1.0/subscriptions',$access,[
                    'changeType'=>'created,updated,deleted','notificationUrl'=>\App\Services\LeadCalendarSubscriptionService::webhookUrl($pdo, $server),
                    'resource'=>'/me/calendars/'.$calendarId.'/events','expirationDateTime'=>$expiration,'clientState'=>$clientState,
                    'latestSupportedTlsVersion'=>'v1_2'
                ]);$subId=(string)($res['id']??'');
            }
            if($subId==='')throw new RuntimeException('Microsoft hat keine Subscription-ID geliefert.');
            $expDb=\App\Services\LeadCalendarDateService::isoToDatabase((string)($res['expirationDateTime']??$expiration));
            $sql='INSERT INTO lead_calendar_subscriptions (user_id,subscription_id,calendar_id,client_state,expiration_at,status,last_renewed_at,last_error,created_at,updated_at) VALUES (:uid,:sid,:cid,:state,:exp,"active",NOW(),NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE subscription_id=VALUES(subscription_id),calendar_id=VALUES(calendar_id),client_state=VALUES(client_state),expiration_at=VALUES(expiration_at),status="active",last_renewed_at=NOW(),last_error=NULL,updated_at=NOW()';
            $pdo->prepare($sql)->execute([':uid'=>$userId,':sid'=>$subId,':cid'=>$calendarId,':state'=>$clientState,':exp'=>$expDb]);
        }catch(Throwable $e){
            $sql='INSERT INTO lead_calendar_subscriptions (user_id,subscription_id,calendar_id,client_state,status,last_error,created_at,updated_at) VALUES (:uid,:sid,:cid,:state,"error",:err,NOW(),NOW()) ON DUPLICATE KEY UPDATE status="error",last_error=VALUES(last_error),updated_at=NOW()';
            $pdo->prepare($sql)->execute([':uid'=>$userId,':sid'=>$row['subscription_id']??null,':cid'=>$calendarId,':state'=>$clientState,':err'=>$e->getMessage()]); throw $e;
        }
        $st->execute([':uid'=>$userId]);return $st->fetch()?:[];
    }
}
