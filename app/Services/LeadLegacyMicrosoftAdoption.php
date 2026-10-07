<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Tenancy\{LeadMicrosoftBindings,LeadTenantOwnership,PermissionConflict};
use DomainException;
use PDO;

/** Explicit, reviewed source adoption. No guessed account, Graph call or content rewrite. */
final class LeadLegacyMicrosoftAdoption
{
    private const TABLES=[
        'lead'=>['leads','outlook_binding_id','outlook_calendar_id'],
        'follow_up'=>['lead_follow_up_outlook_events','binding_id','calendar_id'],
        'inbox'=>['lead_outlook_inbox','binding_id','calendar_id'],
        'cursor'=>['lead_calendar_sync_states','binding_id','calendar_id'],
        'subscription'=>['lead_calendar_subscriptions','binding_id','calendar_id'],
        'mail'=>['lead_email_imports','source_binding_id',null],
    ];
    public function __construct(private readonly PDO $pdo){}

    /** The operator must verify the historical account separately; this is only a stale-state guard. */
    public function proposal(int $actor,string $kind,int $id,int $binding): array
    {
        $this->authorize($actor);
        [$row,$source,$parent]=$this->state($kind,$id,$binding);
        return ['version'=>1,'kind'=>$kind,'id'=>$id,'binding_id'=>$binding,
            'tenant_id'=>(int)$source['tenant_id'],'source_user_id'=>(int)$source['user_id'],
            'fingerprint'=>$this->fingerprint($row,$source,$parent),
            'historical_source_verified'=>false];
    }

    /** One row per transaction, restartable; conflicts never merge or delete history. */
    public function apply(int $actor,array $proposal,string $reason): array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Übernahme benötigt eine eigene kurze Transaktion.');
        if(($proposal['version']??null)!==1 || ($proposal['historical_source_verified']??null)!==true
            || !is_string($proposal['fingerprint']??null) || !preg_match('/^[a-f0-9]{64}$/D',$proposal['fingerprint'])
            || trim($reason)==='' || mb_strlen($reason)>1000)throw new DomainException('Geprüfte Quellenzuordnung und Begründung erforderlich.');
        foreach(['id','binding_id','tenant_id','source_user_id']as$field)
            if(!is_int($proposal[$field]??null)||$proposal[$field]<1)throw new DomainException('Ungültiger Übernahmebezug.');
        $kind=$proposal['kind']??null;
        if(!is_string($kind)||!isset(self::TABLES[$kind]))throw new DomainException('Ungültige Quellenart.');
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor);
            [$row,$source,$parent]=$this->state($kind,$proposal['id'],$proposal['binding_id']);
            if((int)$source['tenant_id']!==$proposal['tenant_id']||(int)$source['user_id']!==$proposal['source_user_id'])throw new PermissionConflict('Quellenzuordnung geändert.');
            [$table,$column]=self::TABLES[$kind];
            if((int)$row[$column]===$proposal['binding_id']){
                $this->pdo->commit();return ['state'=>'already_bound','kind'=>$kind,'id'=>$proposal['id']];
            }
            if(!hash_equals($proposal['fingerprint'],$this->fingerprint($row,$source,$parent)))throw new PermissionConflict('Bestandsdatensatz seit Prüfung geändert.');
            $sql='UPDATE '.$table.' SET '.$column.'=?';$params=[$proposal['binding_id']];
            if($kind==='inbox'){$sql.=',tenant_id=?';$params[]=$proposal['tenant_id'];}
            $sql.=' WHERE id=? AND '.$column.'=0';$params[]=$proposal['id'];
            $s=$this->pdo->prepare($sql);$s->execute($params);
            if($s->rowCount()!==1)throw new PermissionConflict('Bestandszuordnung wurde gleichzeitig geändert.');
            $before=['kind'=>$kind,'id'=>$proposal['id'],'binding_id'=>0,'fingerprint'=>$proposal['fingerprint']];
            $after=['kind'=>$kind,'id'=>$proposal['id'],'binding_id'=>$proposal['binding_id'],'tenant_id'=>$proposal['tenant_id'],'reason'=>trim($reason),'operation'=>'verified_legacy_source_adoption'];
            $this->pdo->prepare('INSERT INTO tenant_lead_microsoft_audit(user_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')
                ->execute([$source['user_id'],$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return ['state'=>'adopted','kind'=>$kind,'id'=>$proposal['id']];
        } catch(\Throwable $error) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;
        }
    }

    private function authorize(int $actor):void
    {
        if(!SysadminAccess::allows($this->pdo,$actor,$this->pdo->inTransaction()))throw new DomainException('Bestandsübernahme erfordert einen aktiven globalen Sysadmin.');
    }

    private function state(string $kind,int $id,int $binding):array
    {
        [$table,$column,$calendar]=self::TABLES[$kind]??throw new DomainException('Unbekannte Bestandsquelle.');
        if($id<1||$binding<1)throw new DomainException('Bestands- und Quellen-ID erforderlich.');
        $lock=$this->pdo->inTransaction()?' FOR UPDATE':'';
        $s=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=?'.$lock);$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row||!in_array((int)$row[$column],[0,$binding],true))throw new DomainException('Bestandsdatensatz fehlt oder ist anders zugeordnet.');
        $legacy=(new LeadTenantOwnership($this->pdo))->legacyTenant();
        $source=(new LeadMicrosoftBindings($this->pdo))->requireBinding($binding,$legacy);
        $expectedKind=match($kind){'inbox','cursor','subscription'=>'appointments','follow_up'=>'leads','mail'=>'mailbox',default=>null};
        if($expectedKind!==null&&$source['source_kind']!==$expectedKind)throw new DomainException('Quellenart passt nicht zum Bestandsdatensatz.');
        $event=match($kind){'lead','inbox','follow_up'=>'outlook_event_id','mail'=>'graph_message_id',default=>null};
        if($event!==null&&trim((string)($row[$event]??''))==='')throw new DomainException('Gespeicherte Microsoft-Objektkennung fehlt.');
        if($calendar!==null){
            if(!in_array($source['source_kind'],['appointments','leads'],true) || (string)$row[$calendar]==='' || (string)$row[$calendar]!==$source['source_id'])
                throw new DomainException('Kalenderbezug stimmt nicht mit der geprüften Quelle überein.');
            if(!M365ScopeService::has((string)$source['granted_scopes'],'Calendars.ReadWrite'))throw new DomainException('Kalenderzugriff der bestätigten Quelle fehlt.');
        } else {
            if($source['source_kind']!=='mailbox'||(int)$row['source_connection_id']!==(int)$source['connection_id']||(int)$row['source_mailbox_id']!==(int)$source['mailbox_id'])
                throw new DomainException('Gespeichertes Mailkonto/Postfach stimmt nicht mit der Quelle überein.');
            $mailbox=$this->pdo->prepare('SELECT mailbox_address,mailbox_type FROM user_m365_mailboxes WHERE id=? AND connection_id=? AND is_enabled=1 AND can_read=1'.$lock);
            $mailbox->execute([$source['mailbox_id'],$source['connection_id']]);$mailbox=$mailbox->fetch(PDO::FETCH_ASSOC);
            if(!$mailbox||mb_strtolower(trim($mailbox['mailbox_address']))!==$source['source_id']
                || !M365ScopeService::has((string)$source['granted_scopes'],$mailbox['mailbox_type']==='shared'?'Mail.Read.Shared':'Mail.Read'))throw new DomainException('Bestätigtes Postfach ist nicht mehr lesbar.');
        }
        if(isset($row['user_id'])&&(int)$row['user_id']!==(int)$source['user_id'])throw new DomainException('Gespeicherter Quellenbenutzer stimmt nicht überein.');
        if(($kind==='lead'&&(int)($row['tenant_id']??0)!==$legacy)
            || ($kind==='inbox'&&$row['tenant_id']!==null&&(int)$row['tenant_id']!==$legacy))
            throw new DomainException('Nur Wenzel-Bestandsdaten dürfen übernommen werden.');
        $lead=$kind==='lead'?$id:(int)($row['lead_id']??$row['converted_lead_id']??0);$parent=null;
        if(in_array($kind,['mail','follow_up'],true)&&$lead<1)throw new DomainException('Zugehöriger Bestandslead fehlt.');
        if($lead>0){
            $s=$this->pdo->prepare('SELECT id,tenant_id FROM leads WHERE id=?'.$lock);$s->execute([$lead]);$parent=$s->fetch(PDO::FETCH_ASSOC);
            if(!$parent||(int)$parent['tenant_id']!==$legacy)throw new DomainException('Wenzel-Zuordnung des zugehörigen Leads fehlt.');
        }
        // A mutable responsible_user_id is deliberately not treated as original source identity.
        return [$row,$source,$parent];
    }

    private function fingerprint(array $row,array $source,?array $parent):string
    {
        return hash('sha256',json_encode([$row,$source,$parent],JSON_THROW_ON_ERROR));
    }
}
