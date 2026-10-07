<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Explicit integration ownership, independent of email domains and login defaults. */
final class LeadMicrosoftBindings
{
    public const KINDS=['appointments','leads','mailbox'];
    public function __construct(private readonly PDO $pdo) {}

    public function installed(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'tenant_lead_microsoft_defaults');
    }

    public function snapshot(int $user): array
    {
        $s=$this->pdo->prepare('SELECT d.tenant_id,d.source_kind,d.binding_id,b.connection_id,b.provider_tenant_id,b.provider_user_id,b.source_id,b.source_name,b.source_hash,b.mailbox_id,b.is_enabled FROM tenant_lead_microsoft_defaults d JOIN tenant_lead_microsoft_bindings b ON b.id=d.binding_id WHERE d.user_id=? ORDER BY d.tenant_id,d.source_kind'.($this->pdo->inTransaction()?' FOR UPDATE':''));
        $s->execute([$user]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function page(int $actor,int $user): ?array
    {
        if (!$this->installed() || $user<1) return null;
        if (!(new UserTenantAssignment($this->pdo))->page($actor,$user)) return null;
        $rows=$this->snapshot($user);
        $s=$this->pdo->prepare('SELECT id,microsoft_email,display_name,connection_status FROM user_m365_connections WHERE user_id=? ORDER BY display_name,microsoft_email,id');
        $s->execute([$user]);
        return ['rows'=>$rows,'expected'=>UserTenantAssignment::version($rows),'connections'=>$s->fetchAll(PDO::FETCH_ASSOC),'user'=>$user];
    }

    public function connection(int $user,int $connection,bool $lock=false): array
    {
        $s=$this->pdo->prepare('SELECT id,user_id,tenant_id,microsoft_user_id,microsoft_email,connection_status,granted_scopes FROM user_m365_connections WHERE id=? AND user_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$connection,$user]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['connection_status']!=='connected') throw new DomainException('Das ausgewählte Microsoft-Konto ist nicht verbunden.');
        return $row;
    }

    /** Called inside the user editor transaction, with server-verified source metadata. */
    public function save(int $actor,int $user,string $expected,array $sources): void
    {
        (new UserTenantAssignment($this->pdo))->authorizeWrite($actor,$user);
        // User lock serializes even the initially empty default set.
        $s=$this->pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$s->execute([$user]);
        if (!$s->fetchColumn()) throw new DomainException('Benutzer nicht gefunden.');
        $before=$this->snapshot($user);
        if (!hash_equals(UserTenantAssignment::version($before),$expected)) throw new PermissionConflict('Die Microsoft-Zuordnung wurde inzwischen geändert. Bitte neu laden.');
        $keys=[];$selected=[];
        foreach ($sources as $source) {
            $tenant=(int)$source['tenant_id'];$kind=(string)$source['source_kind'];
            if (!in_array($kind,self::KINDS,true) || $tenant<1 || trim((string)$source['source_id'])==='') throw new DomainException('Ungültige Microsoft-Zuordnung.');
            $key=$tenant.':'.$kind;
            if (isset($keys[$key])) throw new DomainException('Mehrdeutige Microsoft-Zuordnung.');
            $keys[$key]=true;
            if (isset($source['retained_binding_id'])) {
                $matches=array_filter($before,static fn(array $old):bool=>(int)$old['binding_id']===(int)$source['retained_binding_id'] && (int)$old['tenant_id']===$tenant && $old['source_kind']===$kind);
                if (!$matches) throw new PermissionConflict('Die Microsoft-Zuordnung wurde inzwischen geändert.');
                $old=reset($matches);
                if (isset($selected[$old['source_hash']])) throw new DomainException('Termine und übrige Leads benötigen getrennte Kalender.');
                $selected[$old['source_hash']]=true;
                continue;
            }
            $s=$this->pdo->prepare("SELECT u.id FROM users u JOIN app_tenants t ON t.id=? LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id WHERE u.id=? AND u.status='active' AND (m.status='active' OR ".SysadminAccess::USER_SQL.') FOR UPDATE');
            $s->execute([$tenant,$user]);
            if (!$s->fetchColumn()) throw new DomainException('Microsoft-Zuordnung nur für einen zulässigen Mandanten möglich.');
            $c=$this->connection($user,(int)$source['connection_id'],true);
            if ($c['tenant_id']!==$source['provider_tenant_id'] || $c['microsoft_user_id']!==$source['provider_user_id']) throw new PermissionConflict('Das Microsoft-Konto wurde inzwischen geändert.');
            if ((new \App\Services\LeadMicrosoftMailboxTarget($this->pdo))->installed() && empty($source['mailbox_context'])) throw new DomainException('Bitte das Mandantenpostfach erneut laden und zuordnen.');
            if (!empty($source['mailbox_context'])) (new \App\Services\LeadMicrosoftMailboxTarget($this->pdo))->claim($actor,$tenant,$source['mailbox_context']);
            $physicalKind=$kind==='mailbox'?'mailbox':'calendar';
            $hash=hash('sha256',json_encode([$c['tenant_id'],$physicalKind,$source['owner'],(string)$source['source_id']],JSON_THROW_ON_ERROR));
            // This small ownership row also serializes first assignment across users.
            $s=$this->pdo->prepare('INSERT INTO tenant_lead_microsoft_sources(source_hash,tenant_id) VALUES(?,?) ON DUPLICATE KEY UPDATE source_hash=VALUES(source_hash)');$s->execute([$hash,$tenant]);
            $s=$this->pdo->prepare('SELECT tenant_id FROM tenant_lead_microsoft_sources WHERE source_hash=? FOR UPDATE');$s->execute([$hash]);
            if ((int)$s->fetchColumn()!==$tenant) throw new DomainException('Dieses Microsoft-Postfach oder dieser Kalender ist bereits einem anderen Mandanten zugeordnet.');
            if (isset($selected[$hash])) throw new DomainException('Termine und übrige Leads benötigen getrennte Kalender.');
            $selected[$hash]=true;
            $bindingHash=hash('sha256',json_encode([$user,$tenant,$c['id'],$c['tenant_id'],$c['microsoft_user_id'],$kind,$hash],JSON_THROW_ON_ERROR));
            $s=$this->pdo->prepare('INSERT INTO tenant_lead_microsoft_bindings(binding_hash,tenant_id,user_id,connection_id,provider_tenant_id,provider_user_id,source_kind,source_id,source_name,source_hash,mailbox_id,is_enabled,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,1,?) ON DUPLICATE KEY UPDATE is_enabled=1,source_name=VALUES(source_name)');
            $s->execute([$bindingHash,$tenant,$user,$c['id'],$c['tenant_id'],$c['microsoft_user_id'],$kind,$source['source_id'],$source['source_name'],$hash,$source['mailbox_id']??$source['mailbox_context']['mailbox_id']??null,$actor]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_lead_microsoft_bindings WHERE binding_hash=?');$s->execute([$bindingHash]);$binding=(int)$s->fetchColumn();
            if (!empty($source['mailbox_context'])) (new \App\Services\LeadMicrosoftMailboxTarget($this->pdo))->saveContext($binding,$source['mailbox_context']);
            $s=$this->pdo->prepare('INSERT INTO tenant_lead_microsoft_defaults(user_id,tenant_id,source_kind,binding_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE binding_id=VALUES(binding_id)');$s->execute([$user,$tenant,$kind,$binding]);
        }
        foreach ($before as $old) {
            if (isset($keys[$old['tenant_id'].':'.$old['source_kind']])) continue;
            $this->pdo->prepare('DELETE FROM tenant_lead_microsoft_defaults WHERE user_id=? AND tenant_id=? AND source_kind=?')->execute([$user,$old['tenant_id'],$old['source_kind']]);
            // Clearing a mapping also suspends historical associations of that kind.
            $this->pdo->prepare('UPDATE tenant_lead_microsoft_bindings SET is_enabled=0 WHERE user_id=? AND tenant_id=? AND source_kind=?')->execute([$user,$old['tenant_id'],$old['source_kind']]);
        }
        $after=$this->snapshot($user);
        if ($after!==$before) $this->pdo->prepare('INSERT INTO tenant_lead_microsoft_audit(user_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$user,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
    }

    /** Runtime: live account, membership, tenant release and lead-write permission. */
    public function requireBinding(int $id,?int $tenant=null,?int $user=null,?string $kind=null): array
    {
        $s=$this->pdo->prepare('SELECT * FROM tenant_lead_microsoft_bindings WHERE id=? AND is_enabled=1'.($this->pdo->inTransaction()?' FOR UPDATE':''));$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($tenant!==null && (int)$row['tenant_id']!==$tenant) || ($user!==null && (int)$row['user_id']!==$user) || ($kind!==null && $row['source_kind']!==$kind)) throw new DomainException('Microsoft-Zuordnung nicht verfügbar.');
        $c=$this->connection((int)$row['user_id'],(int)$row['connection_id'],$this->pdo->inTransaction());
        if ($c['tenant_id']!==$row['provider_tenant_id'] || $c['microsoft_user_id']!==$row['provider_user_id']) throw new DomainException('Das zugeordnete Microsoft-Konto hat sich geändert.');
        if (!(new LeadRecordAccess($this->pdo,(int)$row['user_id'],(int)$row['tenant_id']))->allowed(true)) throw new DomainException('Die Microsoft-Zuordnung ist für diesen Benutzer und Mandanten nicht freigegeben.');
        $mailboxContext=(new \App\Services\LeadMicrosoftMailboxTarget($this->pdo))->context($row);
        if (in_array($row['source_kind'],['appointments','leads'],true) && !empty($row['mailbox_id']) && !$mailboxContext) throw new DomainException('Der gespeicherte Postfachbezug für diesen Kalender fehlt.');
        return $row+['mailbox_context'=>$mailboxContext,'microsoft_email'=>$c['microsoft_email'],'granted_scopes'=>$c['granted_scopes']];
    }

    public function current(int $user,int $tenant,string $kind): array
    {
        $s=$this->pdo->prepare('SELECT binding_id FROM tenant_lead_microsoft_defaults WHERE user_id=? AND tenant_id=? AND source_kind=?');$s->execute([$user,$tenant,$kind]);
        return $this->requireBinding((int)$s->fetchColumn(),$tenant,$user,$kind);
    }

    public function calendarImports(?int $tenant=null,?int $user=null): array
    {
        return array_values(array_filter($this->calendarJobs($tenant,$user),static fn(array $row):bool=>$row['source_kind']==='appointments'));
    }

    /** Keep historical appointments reachable; a leads-only mapping still needs reminder repairs. */
    public function calendarJobs(?int $tenant=null,?int $user=null): array
    {
        $sql="SELECT b.user_id,b.id binding_id,b.tenant_id,b.source_kind FROM tenant_lead_microsoft_bindings b
            WHERE b.is_enabled=1 AND b.source_kind IN ('appointments','leads') AND (
                EXISTS(SELECT 1 FROM tenant_lead_microsoft_defaults d WHERE d.binding_id=b.id)
                OR (b.source_kind='appointments' AND (
                    EXISTS(SELECT 1 FROM leads l WHERE l.tenant_id=b.tenant_id AND l.outlook_binding_id=b.id AND l.outlook_event_id IS NOT NULL AND l.outlook_event_id<>'')
                    OR EXISTS(SELECT 1 FROM lead_outlook_inbox i WHERE i.binding_id=b.id AND i.tenant_id=b.tenant_id AND i.status='pending')
                ))
            )";
        $params=[];
        if($tenant!==null){$sql.=' AND b.tenant_id=?';$params[]=$tenant;}
        if($user!==null){$sql.=' AND b.user_id=?';$params[]=$user;}
        $s=$this->pdo->prepare($sql.' ORDER BY b.user_id,b.tenant_id,b.id');$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
}
