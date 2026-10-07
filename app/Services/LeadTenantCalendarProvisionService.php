<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\Audit;
use App\Tenancy\{LeadMicrosoftBindings,UserTenantAssignment,PermissionConflict};
use DomainException;
use PDO;
use Throwable;

/** Only the explicit POST action may provision; GET catalogs never create calendars. */
final class LeadTenantCalendarProvisionService
{
    public function __construct(private readonly PDO $pdo) {}
    public function ensure(int $actor,int $user,int $tenant,int $connection,int $mailbox,string $expected): array
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Kalenderanlage benötigt einen eigenen Vorgang.');
        if (!(new LeadMicrosoftMailboxTarget($this->pdo))->installed()) throw new DomainException('Die Postfach-Migration 394 ist noch nicht eingerichtet.');
        $this->pdo->beginTransaction();
        try { $names=$this->authorize($actor,$user,$tenant,$connection,$mailbox,$expected);$this->pdo->commit(); }
        catch(Throwable $e){$this->pdo->rollBack();throw $e;}
        $service=new UserMicrosoftAssignmentService($this->pdo);
        $catalog=$service->catalog($actor,$user,$connection,$mailbox);$target=$catalog['target'];
        $lock='lead-mailbox:'.substr($target['mailbox_key'],0,48);
        $q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new DomainException('Dieses Postfach wird gerade eingerichtet. Bitte erneut laden.');
        try {
            // Re-read under the shared mailbox lock, including after partial earlier attempts.
            $catalog=$service->catalog($actor,$user,$connection,$mailbox);
            if ($catalog['target']!==$target) throw new PermissionConflict('Das ausgewählte Postfach hat sich geändert.');
            $this->pdo->beginTransaction();
            try {
                $this->authorize($actor,$user,$tenant,$connection,$mailbox,$expected);
                (new LeadMicrosoftMailboxTarget($this->pdo))->claim($actor,$tenant,$target);
                $this->pdo->commit();
            } catch(Throwable $e){$this->pdo->rollBack();throw $e;}
            $selected=[];$created=[];
            // Resolve the whole pair before any create; ambiguous names never pick an arbitrary ID.
            foreach ($names as $kind=>$name) {
                $aliases=[$name];
                if ($name==='Gobal WeLead') $aliases[]='Global WeLead';
                $matches=array_values(array_filter($catalog['all_calendars'],static fn(array $c):bool=>in_array(mb_strtolower(trim((string)($c['name']??''))),array_map('mb_strtolower',$aliases),true)));
                if(count($matches)>1)throw new DomainException('Der Kalender „'.$name.'“ ist mehrfach vorhanden. Bitte die Kalenderzuordnung eindeutig klären.');
                if ($matches && empty($matches[0]['canEdit'])) throw new DomainException('Der vorhandene Kalender „'.$name.'“ ist nicht bearbeitbar.');
                if ($matches) $selected[$kind]=(string)$matches[0]['id'];
            }
            foreach ($names as $kind=>$name) {
                if (isset($selected[$kind])) continue;
                $q=$this->pdo->prepare('SELECT calendar_id FROM tenant_lead_microsoft_calendar_provision WHERE mailbox_key=? AND source_kind=?');
                $q->execute([$target['mailbox_key'],$kind]);
                if ($q->fetch(PDO::FETCH_ASSOC)) throw new DomainException('Eine frühere Anlage von „'.$name.'“ ist noch nicht eindeutig bestätigt. Bitte erneut laden; solange Microsoft den Kalender nicht liefert, wird kein Duplikat angelegt.');
                // Persist intent before POST: an interrupted/uncertain response must not duplicate a calendar.
                $q=$this->pdo->prepare('INSERT INTO tenant_lead_microsoft_calendar_provision(mailbox_key,source_kind,calendar_name) VALUES(?,?,?)');
                $q->execute([$target['mailbox_key'],$kind,$name]);
                $sent=false;
                // Locked live authorization immediately before each external write.
                $this->pdo->beginTransaction();
                try {
                    $this->authorize($actor,$user,$tenant,$connection,$mailbox,$expected);
                    $c=(new LeadMicrosoftBindings($this->pdo))->connection($user,$connection,true);
                    $access=M365ConnectionTokenService::pinned($this->pdo,$user,$connection,$c['tenant_id'],$c['microsoft_user_id']);
                    $fresh=(new LeadMicrosoftMailboxTarget($this->pdo))->resolve($user,$connection,$mailbox,$access);
                    if($fresh!==$target)throw new PermissionConflict('Das ausgewählte Postfach hat sich geändert.');
                    $sent=true;
                    $result=GraphClient::request('POST',LeadMicrosoftMailboxTarget::base($target['graph_user']).'/calendars',$access,['name'=>$name]);
                    if (empty($result['id'])) throw new DomainException('Microsoft hat die Anlage von „'.$name.'“ nicht bestätigt. Bitte erneut laden.');
                    $selected[$kind]=(string)$result['id'];$created[]=$name;
                    $q=$this->pdo->prepare('UPDATE tenant_lead_microsoft_calendar_provision SET calendar_id=? WHERE mailbox_key=? AND source_kind=?');$q->execute([$selected[$kind],$target['mailbox_key'],$kind]);
                    Audit::log('lead.outlook.tenant_calendar_created',$actor,'tenant',(string)$tenant,['user_id'=>$user,'mailbox_id'=>$mailbox,'calendar_id'=>$selected[$kind],'name'=>$name]);
                    $this->pdo->commit();
                } catch(Throwable $e){
                    if($this->pdo->inTransaction())$this->pdo->rollBack();
                    if(!$sent){$q=$this->pdo->prepare('DELETE FROM tenant_lead_microsoft_calendar_provision WHERE mailbox_key=? AND source_kind=?');$q->execute([$target['mailbox_key'],$kind]);}
                    throw $e;
                }
            }
            $catalog=$service->catalog($actor,$user,$connection,$mailbox);
            if ($catalog['target']!==$target) throw new PermissionConflict('Das ausgewählte Postfach hat sich geändert.');
            foreach ($selected as $id) if(!in_array($id,array_column($catalog['calendars'],'id'),true))throw new DomainException('Die angelegten Kalender sind noch nicht vollständig verfügbar. Bitte erneut laden.');
            return $catalog+['selection'=>$selected,'created'=>$created];
        } finally { $q=$this->pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]); }
    }
    private function authorize(int $actor,int $user,int $tenant,int $connection,int $mailbox,string $expected): array
    {
        (new UserTenantAssignment($this->pdo))->authorizeWrite($actor,$user);
        $q=$this->pdo->prepare("SELECT t.code,t.name FROM users u JOIN app_tenants t ON t.id=? LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id WHERE u.id=? AND u.status='active' AND (m.status='active' OR ".SysadminAccess::USER_SQL.') FOR UPDATE');$q->execute([$tenant,$user]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Bitte zuerst einen zulässigen Mandanten für diesen Benutzer speichern.');
        $bindings=new LeadMicrosoftBindings($this->pdo);
        if(!hash_equals(UserTenantAssignment::version($bindings->snapshot($user)),$expected))throw new PermissionConflict('Die Microsoft-Zuordnung wurde inzwischen geändert. Bitte neu laden.');
        $bindings->connection($user,$connection,true);
        $q=$this->pdo->prepare('SELECT id FROM user_m365_mailboxes WHERE id=? AND connection_id=? AND is_enabled=1 AND can_read=1 AND verification_status="verified" FOR UPDATE');$q->execute([$mailbox,$connection]);
        if(!$q->fetchColumn())throw new DomainException('Bitte ein geprüftes Postfach für diesen Mandanten auswählen.');
        return match($row['code']){
            'wenzel'=>['appointments'=>'Wenzel WeConnect','leads'=>'Wenzel WeLead'],
            'globalmind'=>['appointments'=>'Global WeConnect','leads'=>'Gobal WeLead'],
            default=>['appointments'=>$row['name'].' WeConnect','leads'=>$row['name'].' WeLead'],
        };
    }
}
