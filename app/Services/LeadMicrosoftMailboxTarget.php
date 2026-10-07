<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{LeadMicrosoftBindings,PermissionConflict};
use DomainException;
use PDO;

/** A verified mailbox, independent of login identity, alias and selected calendar. */
final class LeadMicrosoftMailboxTarget
{
    public function __construct(private readonly PDO $pdo) {}
    public function installed(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'tenant_lead_microsoft_mailbox_owners')
            && DatabaseSchema::tableExists($this->pdo,'tenant_lead_microsoft_mailbox_contexts')
            && DatabaseSchema::tableExists($this->pdo,'tenant_lead_microsoft_calendar_provision');
    }
    public function resolve(int $user,int $connection,int $mailbox,string $access): array
    {
        $c=(new LeadMicrosoftBindings($this->pdo))->connection($user,$connection);
        $box=M365MailboxService::find($this->pdo,$user,$mailbox);
        if (!$box || (int)$box['connection_id']!==$connection || !M365MailboxService::canRead($box) || $box['verification_status']!=='verified') throw new DomainException('Bitte ein verbundenes und geprüftes Postfach auswählen.');
        $address=mb_strtolower(trim((string)$box['mailbox_address']));
        $shared=$box['mailbox_type']==='shared';
        $scope=$shared?'Calendars.ReadWrite.Shared':'Calendars.ReadWrite';
        if (!M365ScopeService::has($c['granted_scopes'],$scope)) throw new DomainException('Der Microsoft-Verbindung fehlt '.$scope.'. Bitte die Verbindung mit Kalenderberechtigung erneuern.');
        if (!$shared && $address!==mb_strtolower(trim($c['microsoft_email']))) throw new DomainException('Das persönliche Postfach stimmt nicht mit dem verbundenen Konto überein.');
        $graphUser=$shared?$address:'me';
        $primary=GraphClient::request('GET',self::base($graphUser).'/calendar?$select=id,owner',$access);
        $primaryId=trim((string)($primary['id']??''));
        $owner=mb_strtolower(trim((string)($primary['owner']['address']??'')));
        if ($primaryId==='' || !filter_var($owner,FILTER_VALIDATE_EMAIL)) throw new DomainException('Microsoft hat das Kalender-Postfach nicht eindeutig bestätigt.');
        // Direct owner mailbox IDs are stable across its aliases and delegated users.
        return ['mailbox_key'=>hash('sha256',json_encode([$c['tenant_id'],$primaryId],JSON_THROW_ON_ERROR)),
            'provider_tenant_id'=>$c['tenant_id'],'primary_calendar_id'=>$primaryId,'mailbox_address'=>$owner,
            'mailbox_id'=>$mailbox,'source_address'=>$address,'graph_user'=>$shared?$owner:'me'];
    }
    public static function base(string $graphUser): string
    {
        return 'https://graph.microsoft.com/v1.0/'.($graphUser==='me'?'me':'users/'.rawurlencode($graphUser));
    }
    /** Must share the configuration transaction; first claim serializes aliases/users. */
    public function claim(int $actor,int $tenant,array $target): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Postfachzuordnung benötigt eine Transaktion.');
        if (!$this->installed()) throw new DomainException('Die Postfach-Migration 394 ist noch nicht eingerichtet.');
        // Protect pre-existing unscoped calendars and mail sources. Never silently move them.
        $q=$this->pdo->prepare("SELECT b.tenant_id,c.microsoft_email,m.mailbox_address,m.mailbox_type FROM tenant_lead_microsoft_bindings b JOIN user_m365_connections c ON c.id=b.connection_id LEFT JOIN user_m365_mailboxes m ON m.id=b.mailbox_id WHERE b.provider_tenant_id=? AND b.tenant_id<>? AND NOT EXISTS(SELECT 1 FROM tenant_lead_microsoft_mailbox_contexts x WHERE x.binding_id=b.id) FOR UPDATE");
        $q->execute([$target['provider_tenant_id'],$tenant]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $old) {
            $address=mb_strtolower(trim((string)($old['mailbox_address']?:$old['microsoft_email'])));
            if ($old['mailbox_type']==='shared' && !in_array($address,[$target['mailbox_address'],$target['source_address']],true)) throw new DomainException('Eine bestehende freigegebene Postfachzuordnung muss zuerst eindeutig übernommen werden, bevor ein weiteres Mandantenpostfach eingerichtet werden kann.');
            if (in_array($address,[$target['mailbox_address'],$target['source_address']],true)) throw new DomainException('Dieses Postfach ist bereits einem anderen Mandanten zugeordnet. Bitte ein eigenes Mandantenpostfach auswählen.');
        }
        $q=$this->pdo->prepare('INSERT INTO tenant_lead_microsoft_mailbox_owners(mailbox_key,tenant_id,provider_tenant_id,primary_calendar_id,mailbox_address,created_by) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE mailbox_key=VALUES(mailbox_key)');
        $q->execute([$target['mailbox_key'],$tenant,$target['provider_tenant_id'],$target['primary_calendar_id'],$target['mailbox_address'],$actor]);
        $q=$this->pdo->prepare('SELECT tenant_id FROM tenant_lead_microsoft_mailbox_owners WHERE mailbox_key=? FOR UPDATE');$q->execute([$target['mailbox_key']]);
        if ((int)$q->fetchColumn()!==$tenant) throw new DomainException('Dieses Postfach ist bereits einem anderen Mandanten zugeordnet. Bitte ein eigenes Mandantenpostfach auswählen.');
    }
    public function saveContext(int $binding,array $target): void
    {
        $q=$this->pdo->prepare('INSERT INTO tenant_lead_microsoft_mailbox_contexts(binding_id,mailbox_key,mailbox_id,source_address,graph_user) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE binding_id=VALUES(binding_id)');
        $q->execute([$binding,$target['mailbox_key'],$target['mailbox_id'],$target['source_address'],$target['graph_user']]);
        $q=$this->pdo->prepare('SELECT * FROM tenant_lead_microsoft_mailbox_contexts WHERE binding_id=?');$q->execute([$binding]);$saved=$q->fetch(PDO::FETCH_ASSOC);
        foreach (['mailbox_key','mailbox_id','source_address','graph_user'] as $key) if ((string)$saved[$key] !== (string)$target[$key]) throw new PermissionConflict('Der gespeicherte Postfachbezug hat sich geändert.');
    }
    public function context(array $binding): ?array
    {
        if (!$this->installed()) return null;
        $q=$this->pdo->prepare('SELECT x.*,o.tenant_id,o.provider_tenant_id,o.primary_calendar_id FROM tenant_lead_microsoft_mailbox_contexts x JOIN tenant_lead_microsoft_mailbox_owners o ON o.mailbox_key=x.mailbox_key WHERE x.binding_id=?'.($this->pdo->inTransaction()?' FOR UPDATE':''));$q->execute([$binding['id']]);$target=$q->fetch(PDO::FETCH_ASSOC);
        if (!$target) return null;
        $q=$this->pdo->prepare('SELECT m.*,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id WHERE m.id=? AND c.user_id=?'.($this->pdo->inTransaction()?' FOR UPDATE':''));
        $q->execute([$target['mailbox_id'],$binding['user_id']]);$box=$q->fetch(PDO::FETCH_ASSOC);
        if (!$box || !M365MailboxService::canRead($box) || $box['verification_status']!=='verified' || (int)$box['connection_id']!==(int)$binding['connection_id'] || mb_strtolower(trim($box['mailbox_address']))!==$target['source_address'] || (int)$target['tenant_id']!==(int)$binding['tenant_id'] || $target['provider_tenant_id']!==$binding['provider_tenant_id']) throw new DomainException('Das zugeordnete Mandantenpostfach ist nicht mehr verfügbar.');
        return $target;
    }
}
