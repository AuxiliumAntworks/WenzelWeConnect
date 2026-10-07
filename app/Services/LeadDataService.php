<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;

final class LeadDataService
{
    public static function find(\PDO $pdo, int $leadId, ?\App\Tenancy\LeadRecordAccess $access = null): array
    {
        $access ??= \App\Tenancy\LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
        $offerJoin=$access?->offerJoin() ?? ['sql'=>'','params'=>[]];
        // v1133: Lead-Details dürfen nicht an einem fehlenden/gelöschten Kunden-Datensatz scheitern.
        // Öffentliche Anfragen werden zunächst auf einem Sammelkunden erfasst; ist diese Verknüpfung
        // beschädigt, muss der Lead trotzdem geöffnet und korrigiert werden können.
        $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,c.main_customer_number,c.email customer_email,c.phone customer_phone,o.offer_number,u.name user_name,u.email user_email,cc.id contact_id,cc.salutation contact_salutation,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,cc.position contact_position,cc.department contact_department,TRIM(CONCAT_WS(" ",NULLIF(cc.title,""),NULLIF(cc.first_name,""),NULLIF(cc.last_name,""))) contact_name,cc.email contact_email,cc.phone contact_phone,cc.mobile contact_mobile FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id'.$offerJoin['sql'].' LEFT JOIN users u ON u.id=l.responsible_user_id LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id WHERE l.id=:lead_id AND '.$scope['where'].' LIMIT 1');
        $st->execute([':lead_id'=>$leadId]+$scope['params']+$offerJoin['params']);
        $lead=$st->fetch();
        if(!$lead){ throw new RuntimeException('Lead nicht gefunden.'); }
        return $access ? $access->protect($lead) : $lead;
    }

    public static function entries(\PDO $pdo, int $leadId, bool $newestFirst = false, ?\App\Tenancy\LeadRecordAccess $access = null): array
    {
        $access ??= \App\Tenancy\LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
        $st=$pdo->prepare('SELECT le.*,u.name user_name FROM lead_entries le JOIN leads l ON l.id=le.lead_id LEFT JOIN users u ON u.id=le.user_id WHERE le.lead_id=:lead_id AND '.$scope['where'].' ORDER BY le.created_at '.($newestFirst ? 'DESC' : 'ASC').',le.id '.($newestFirst ? 'DESC' : 'ASC'));
        $st->execute([':lead_id'=>$leadId]+$scope['params']);
        return array_values(array_filter($st->fetchAll() ?: [], 'App\\Services\\LeadDataService::entryVisible'));
    }

    public static function comments(\PDO $pdo, int $leadId, ?\App\Tenancy\LeadRecordAccess $access = null): array
    {
        $access ??= \App\Tenancy\LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
        try {
            $st=$pdo->prepare('SELECT lec.*,u.name user_name FROM lead_entry_comments lec JOIN leads l ON l.id=lec.lead_id LEFT JOIN users u ON u.id=lec.user_id WHERE lec.lead_id=:lead_id AND '.$scope['where'].' ORDER BY lec.created_at ASC,lec.id ASC');
            $st->execute([':lead_id'=>$leadId]+$scope['params']);
            $rows=$st->fetchAll()?:[];
        } catch (Throwable $e) {
            error_log('Lead entry comments could not be loaded: '.$e->getMessage());
            return [];
        }
        $grouped=[];
        foreach($rows as $row){$grouped[(int)$row['lead_entry_id']][]=$row;}
        return $grouped;
    }

    public static function entryVisible(array $entry): bool
    {
        $text=trim((string)($entry['entry_text'] ?? ''));
        if($text!=='' && preg_match('/^Intern gesendet an:\s*/iu',$text)){
            return false;
        }
        return true;
    }
}
