<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadRecordAccess,LeadTenantOwnership};
use PDO;

/** Resolve the old lastInsertId defect without borrowing another tenant's inbox row. */
final class LeadOutlookLegacyLinkRepairService
{
    public static function resolve(PDO $pdo,int $badId,?LeadRecordAccess $access=null): int
    {
        if($badId<1)return 0;
        if($access && $access->tenant!==(new LeadTenantOwnership($pdo))->legacyTenant())return 0;
        $where=$access?' AND binding_id=0 AND (tenant_id IS NULL OR tenant_id=:tenant)':'';
        $params=[':bad'=>$badId]+($access?[':tenant'=>$access->tenant]:[]);
        $s=$pdo->prepare('SELECT * FROM lead_outlook_inbox WHERE converted_lead_id=:bad'.$where.' ORDER BY id LIMIT 2');
        $s->execute($params);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)return 0;
        $inbox=$rows[0];
        $reference=trim((string)$inbox['outlook_event_id'])?:'outlook_inbox:'.(int)$inbox['id'];
        $filter=$access?->filter()??['where'=>'1=1','params'=>[]];
        $s=$pdo->prepare('SELECT l.id,l.created_by,l.metadata_json FROM leads l WHERE l.source="outlook_import" AND l.source_reference=:ref AND '.$filter['where'].' LIMIT 2');
        $s->execute([':ref'=>$reference]+$filter['params']);$leads=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($leads)!==1)return 0;
        $lead=$leads[0];$id=(int)$lead['id'];
        if($access){
            $metadata=json_decode((string)$lead['metadata_json'],true);
            if((int)$lead['created_by']!==(int)$inbox['user_id'] || (isset($metadata['inbox_id']) && (int)$metadata['inbox_id']!==(int)$inbox['id']))return 0;
            // Readers can still follow the repaired link; only writers persist the repair.
            if(!$access->allowed(true))return $id;
        }
        $owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();
        try{
            $access?->requireRecord($id,true);
            $s=$pdo->prepare('UPDATE lead_outlook_inbox SET converted_lead_id=:actual,updated_at=NOW() WHERE id=:inbox AND converted_lead_id=:bad AND user_id=:owner AND outlook_event_id=:event'.$where);
            $s->execute([':actual'=>$id,':inbox'=>$inbox['id'],':owner'=>$inbox['user_id'],':event'=>$inbox['outlook_event_id']]+$params);
            if($owns)$pdo->commit();
            return $id;
        }catch(\Throwable $error){if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
    }
}
