<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\LeadTenantOwnership;
use PDO;

/** Read-only rollout inventory. A candidate is never proof of historical ownership. */
final class LeadLegacyMicrosoftInventory
{
    private const SOURCES=[
        'lead'=>['leads','outlook_binding_id','outlook_calendar_id','outlook_event_id'],
        'follow_up'=>['lead_follow_up_outlook_events','binding_id','calendar_id','outlook_event_id'],
        'inbox'=>['lead_outlook_inbox','binding_id','calendar_id','outlook_event_id'],
        'cursor'=>['lead_calendar_sync_states','binding_id','calendar_id',null],
        'subscription'=>['lead_calendar_subscriptions','binding_id','calendar_id',null],
        'mail'=>['lead_email_imports','source_binding_id',null,'graph_message_id'],
    ];

    public function __construct(private readonly PDO $pdo){}

    public function page(string $kind,int $after=0,int $limit=100):array
    {
        [$table,$bindingColumn,$calendarColumn,$eventColumn]=self::SOURCES[$kind]??throw new \InvalidArgumentException('Unbekannte Microsoft-Bestandsquelle.');
        $limit=max(1,min(200,$limit));$after=max(0,$after);
        $where=$bindingColumn.'=0'.($eventColumn!==null?' AND '.$eventColumn.' IS NOT NULL AND '.$eventColumn.'<>\'\'':'');
        $total=(int)$this->pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE '.$where)->fetchColumn();
        $columns=['id',$bindingColumn];
        if($calendarColumn)$columns[]=$calendarColumn;
        if($eventColumn)$columns[]=$eventColumn;
        $columns=array_merge($columns,match($kind){
            'lead'=>['tenant_id','responsible_user_id'],
            'follow_up'=>['lead_id','responsible_user_id'],
            'inbox'=>['tenant_id','user_id','converted_lead_id'],
            'mail'=>['lead_id','user_id','source_connection_id','source_mailbox_id'],
            default=>['user_id'],
        });
        $s=$this->pdo->prepare('SELECT '.implode(',',$columns).' FROM '.$table.' WHERE '.$where.' AND id>? ORDER BY id LIMIT '.$limit);
        $s->execute([$after]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        $legacy=(new LeadTenantOwnership($this->pdo))->legacyTenant();$items=[];
        foreach($rows as$row){
            $owner=in_array($kind,['lead','inbox'],true)?(int)($row['tenant_id']??0):0;
            $leadId=$kind==='lead'?(int)$row['id']:(int)($row['lead_id']??$row['converted_lead_id']??0);
            if($leadId>0 && $kind!=='lead'){
                $parent=$this->pdo->prepare('SELECT tenant_id FROM leads WHERE id=?');$parent->execute([$leadId]);$parentTenant=$parent->fetchColumn();
                if($parentTenant===false){$items[]=['id'=>(int)$row['id'],'state'=>'missing_lead','candidates'=>[]];continue;}
                $parentTenant=(int)$parentTenant;
                if($owner && $parentTenant!==$owner){$items[]=['id'=>(int)$row['id'],'state'=>'conflicting_lead_tenant','candidates'=>[]];continue;}
                $owner=$parentTenant;
            }
            if($owner && $owner!==$legacy){$items[]=['id'=>(int)$row['id'],'state'=>'foreign_tenant','candidates'=>[]];continue;}
            if($leadId>0 && !$owner){$items[]=['id'=>(int)$row['id'],'state'=>'lead_owner_missing','candidates'=>[]];continue;}
            // Only the old inbox/connection rows retain a source-user field.
            // A lead's current responsible person is deliberately not used as origin evidence.
            $origin=in_array($kind,['inbox','cursor','subscription','mail'],true)?(int)$row['user_id']:null;
            $originEvidence=$origin?'stored_source_user':'unknown';
            if($kind==='lead'){
                $inbox=$this->pdo->prepare('SELECT DISTINCT user_id FROM lead_outlook_inbox WHERE converted_lead_id=? AND calendar_id=? AND outlook_event_id=?');
                $inbox->execute([$row['id'],$row[$calendarColumn],$row[$eventColumn]]);$origins=$inbox->fetchAll(PDO::FETCH_COLUMN);
                if(count($origins)===1){$origin=(int)$origins[0];$originEvidence='converted_inbox';}
                elseif(count($origins)>1)$originEvidence='ambiguous_inbox';
            }
            $predicate=$kind==='mail'?"b.source_kind='mailbox' AND b.connection_id=? AND b.mailbox_id=?":"b.source_kind IN ('appointments','leads') AND b.source_id=?";
            $params=$kind==='mail'?[$legacy,(int)$row['source_connection_id'],(int)$row['source_mailbox_id']]:[$legacy,(string)$row[$calendarColumn]];
            if($origin!==null){$predicate.=' AND b.user_id=?';$params[]=$origin;}
            // Opaque account IDs use the same exact match as requireBinding(), regardless of table collations.
            $candidates=$this->pdo->prepare('SELECT b.id,b.user_id,b.connection_id,b.source_kind FROM tenant_lead_microsoft_bindings b JOIN user_m365_connections c ON c.id=b.connection_id AND c.user_id=b.user_id AND HEX(c.tenant_id)=HEX(b.provider_tenant_id) AND HEX(c.microsoft_user_id)=HEX(b.provider_user_id) WHERE b.tenant_id=? AND b.is_enabled=1 AND c.connection_status=\'connected\' AND '.$predicate.' ORDER BY b.id');
            $candidates->execute($params);
            $items[]=['id'=>(int)$row['id'],'lead_id'=>$leadId?:null,'origin_user_id'=>$origin,'origin_evidence'=>$originEvidence,
                'state'=>in_array($kind,['cursor','subscription'],true)?'source_state_requires_verification':'requires_source_verification',
                'candidates'=>$candidates->fetchAll(PDO::FETCH_ASSOC)];
        }
        return ['kind'=>$kind,'total'=>$total,'after'=>$after,'next_after'=>$rows?(int)$rows[array_key_last($rows)]['id']:$after,'items'=>$items];
    }

    public static function kinds():array{return array_keys(self::SOURCES);}
}
