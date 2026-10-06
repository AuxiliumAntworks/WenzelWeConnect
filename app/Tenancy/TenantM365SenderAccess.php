<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Services\{M365ScopeService,M365ConnectionTokenService};
use DomainException;
use PDO;

/** Personal Microsoft account ownership AND explicit WeConnect tenant grant.
 * Does not migrate accounts, create grants, refresh tokens during reads or send mail.
 * The caller still enforces the operation permission and technical mail release.
 */
final class TenantM365SenderAccess
{
    public function __construct(private readonly PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        return \App\Core\DatabaseSchema::tableExists($pdo,'tenant_m365_sender_grants');
    }

    /** No credentials in this projection. Used by the grant editor and sender check. */
    public const COLUMNS = 'm.id,m.connection_id,m.mailbox_address,m.display_name,m.mailbox_type,
        m.graph_mailbox_id,m.can_send,m.is_enabled,m.is_default_sender,m.reply_to_address,
        c.user_id,c.tenant_id microsoft_tenant_id,c.microsoft_user_id,
        c.microsoft_email connection_email,c.display_name connection_name,
        c.connection_status,c.granted_scopes,c.is_default_mail,u.name user_name,u.status user_status';

    public static function identity(array $row): string
    {
        return hash('sha256',json_encode([
            (int)$row['id'],(int)$row['connection_id'],(int)$row['user_id'],
            (string)$row['microsoft_tenant_id'],(string)$row['microsoft_user_id'],
            mb_strtolower(trim((string)$row['mailbox_address']),'UTF-8'),
            (string)($row['graph_mailbox_id']??''),(string)$row['mailbox_type'],
        ],JSON_THROW_ON_ERROR));
    }

    public static function sendCapable(array $row): bool
    {
        return $row['user_status']==='active' && $row['connection_status']==='connected'
            && (int)$row['is_enabled']===1 && (int)$row['can_send']===1
            && filter_var($row['mailbox_address'],FILTER_VALIDATE_EMAIL)!==false
            && in_array($row['mailbox_type'],['personal','shared'],true)
            && M365ScopeService::has((string)$row['granted_scopes'],'Mail.Send')
            && ($row['mailbox_type']!=='shared'||M365ScopeService::has((string)$row['granted_scopes'],'Mail.Send.Shared'));
    }

    public function options(int $actor,int $tenant): array
    {
        return $this->rows($actor,$tenant,0,false);
    }

    /** Explicit unavailable IDs never select another sender. Lock only inside caller transaction. */
    public function requireSender(int $actor,int $tenant,int $mailbox,bool $lock=false): array
    {
        if($mailbox<=0)throw new DomainException('Bitte ein freigegebenes Microsoft-Absenderpostfach auswählen.');
        $rows=$this->rows($actor,$tenant,$mailbox,$lock);
        if(!$rows)throw new DomainException('Das Microsoft-Absenderpostfach ist für diesen Benutzer und Mandanten nicht verfügbar oder nicht freigegeben.');
        return $rows[0];
    }

    /** Refresh outside DB transactions, then recheck live grants, owner, roles and scopes. */
    public function withToken(int $actor,int $tenant,int $mailbox): array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Microsoft-Token vor der Versandtransaktion vorbereiten.');
        $before=$this->requireSender($actor,$tenant,$mailbox);
        $token=M365ConnectionTokenService::accessToken($this->pdo,$actor,(int)$before['connection_id']);
        $after=$this->requireSender($actor,$tenant,$mailbox);
        if(!hash_equals(self::identity($before),self::identity($after)))throw new PermissionConflict('Microsoft-Absender wurde inzwischen geändert. Bitte neu auswählen.');
        $after['access_token']=$token;
        return $after;
    }

    private function rows(int $actor,int $tenant,int $mailbox,bool $lock): array
    {
        if($lock&&!$this->pdo->inTransaction())throw new \LogicException('Gesperrte Absenderprüfung benötigt eine Transaktion.');
        if($actor<=0||$tenant<=0)return [];
        if(!self::ready($this->pdo))throw new DomainException('Die mandantengebundene Postfachfreigabe ist noch nicht eingerichtet.');
        // Inside a transaction use the locking live decision, not an older read snapshot.
        $sysadmin=$lock?(SysadminAccess::allows($this->pdo,$actor,true)?'1=1':'0=1'):SysadminAccess::USER_SQL;
        $s=$this->pdo->prepare('SELECT '.self::COLUMNS.',g.identity_hash,g.is_allowed,
            '.$sysadmin.' AS is_sysadmin
            FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id
            JOIN users u ON u.id=c.user_id JOIN app_tenants t ON t.id=?
            LEFT JOIN user_tenant_memberships membership ON membership.user_id=u.id AND membership.tenant_id=t.id
            LEFT JOIN tenant_m365_sender_grants g ON g.tenant_id=t.id AND g.mailbox_id=m.id
            WHERE u.id=? AND u.status=\'active\' AND ('.$sysadmin.' OR (t.access_enabled=1 AND membership.status=\'active\'))'
            .($mailbox>0?' AND m.id=?':'')
            .' ORDER BY m.is_default_sender DESC,c.is_default_mail DESC,c.display_name,m.mailbox_type=\'personal\' DESC,m.display_name,m.mailbox_address'
            .($lock?' FOR UPDATE':''));
        $s->execute($mailbox>0?[$tenant,$actor,$mailbox]:[$tenant,$actor]);
        return array_values(array_filter($s->fetchAll(PDO::FETCH_ASSOC),static fn(array $row): bool =>
            self::sendCapable($row) && ((int)$row['is_sysadmin']===1 || ((int)$row['is_allowed']===1 && hash_equals(self::identity($row),(string)$row['identity_hash'])))));
    }
}
