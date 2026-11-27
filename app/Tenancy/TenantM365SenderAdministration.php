<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;
use Throwable;

/** Explicit technical mail delegation; settings.mail alone cannot grant senders. */
final class TenantM365SenderAdministration
{
    public function __construct(private readonly PDO $pdo) {}

    public function load(int $actor,int $tenant): array
    {
        $authority=new TenantOperationSettings($this->pdo);
        $authority->authorize($actor,$tenant,'mail');
        $contexts=$authority->contexts($actor,'mail');
        $target=array_values(array_filter($contexts,static fn(array $r):bool=>(int)$r['id']===$tenant))[0];
        $s=$this->pdo->prepare('SELECT '.TenantM365SenderAccess::COLUMNS.',
            membership.status membership_status,COALESCE(g.revision,0) revision,
            COALESCE(g.is_allowed,0) is_allowed,g.identity_hash
            FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id
            JOIN users u ON u.id=c.user_id
            LEFT JOIN user_tenant_memberships membership ON membership.user_id=u.id AND membership.tenant_id=?
            LEFT JOIN tenant_m365_sender_grants g ON g.mailbox_id=m.id AND g.tenant_id=?
            WHERE membership.status=\'active\' OR g.mailbox_id IS NOT NULL
            ORDER BY u.name,c.display_name,m.mailbox_address,m.id');
        $s->execute([$tenant,$tenant]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row){
            $row['identity']=TenantM365SenderAccess::identity($row);
            $row['eligible']=$row['membership_status']==='active'&&TenantM365SenderAccess::sendCapable($row);
            $row['effective']=$row['eligible']&&(int)$row['is_allowed']===1&&hash_equals($row['identity'],(string)$row['identity_hash']);
        }unset($row);
        $s=$this->pdo->prepare('SELECT g.mailbox_id id,g.revision,g.is_allowed,g.identity_hash identity
            FROM tenant_m365_sender_grants g LEFT JOIN user_m365_mailboxes m ON m.id=g.mailbox_id
            LEFT JOIN user_m365_connections c ON c.id=m.connection_id LEFT JOIN users u ON u.id=c.user_id
            WHERE g.tenant_id=? AND (m.id IS NULL OR c.id IS NULL OR u.id IS NULL) ORDER BY g.mailbox_id');
        $s->execute([$tenant]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $orphan)$rows[]=$orphan+[
            'user_name'=>'Entferntes Microsoft-Postfach','connection_email'=>'','display_name'=>'',
            'mailbox_address'=>'Postfach #'.$orphan['id'],'eligible'=>false,'effective'=>false,
        ];
        return compact('contexts','target','rows');
    }

    public static function available(PDO $pdo,int $actor,int $tenant): bool
    {
        if($tenant<=0||!TenantM365SenderAccess::ready($pdo))return false;
        try{(new TenantOperationSettings($pdo))->authorize($actor,$tenant,'mail');return true;}
        catch(DomainException){return false;}
    }

    /** Nutzerauftrag 26.11.2026: settings entry only for actors who can open the page for at least one tenant (same rule as the controller without ?tenant). */
    public static function menuVisible(PDO $pdo,int $actor): bool
    {
        if($actor<=0||!TenantM365SenderAccess::ready($pdo))return false;
        return (new TenantOperationSettings($pdo))->contexts($actor,'mail')!==[];
    }

    public function change(int $actor,int $tenant,int $mailbox,int $expected,string $identity,bool $allow): bool
    {
        if($mailbox<=0||$expected<0||!preg_match('/^[a-f0-9]{64}$/D',$identity))throw new \InvalidArgumentException('Ungültige Postfachfreigabe.');
        if($this->pdo->inTransaction())throw new \LogicException('Postfachfreigabe benötigt eine eigene Transaktion.');
        $this->pdo->beginTransaction();
        try {
            // Serialize first insert as well as changes; no long external I/O under locks.
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);
            if(!$s->fetchColumn())throw new DomainException('Mandant nicht gefunden.');
            (new TenantOperationSettings($this->pdo))->authorize($actor,$tenant,'mail',true,true);
            $s=$this->pdo->prepare('SELECT '.TenantM365SenderAccess::COLUMNS.',membership.status membership_status
                FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id JOIN users u ON u.id=c.user_id
                LEFT JOIN user_tenant_memberships membership ON membership.user_id=u.id AND membership.tenant_id=?
                WHERE m.id=? FOR UPDATE');
            $s->execute([$tenant,$mailbox]);$row=$s->fetch(PDO::FETCH_ASSOC);
            $s=$this->pdo->prepare('SELECT * FROM tenant_m365_sender_grants WHERE tenant_id=? AND mailbox_id=? FOR UPDATE');
            $s->execute([$tenant,$mailbox]);$before=$s->fetch(PDO::FETCH_ASSOC)?:null;
            if((int)($before['revision']??0)!==$expected)throw new PermissionConflict('Postfachfreigabe wurde inzwischen geändert. Bitte neu laden.');
            // Revocation remains possible even after disconnect, deletion or identity changes.
            if($allow){
                if(!$row||$row['membership_status']!=='active'||!TenantM365SenderAccess::sendCapable($row))throw new DomainException('Benutzer, Mandantenzugehörigkeit oder Microsoft-Senderecht ist nicht verfügbar.');
                if(!hash_equals(TenantM365SenderAccess::identity($row),$identity))throw new PermissionConflict('Microsoft-Postfach wurde inzwischen geändert. Bitte neu laden.');
            }elseif(!$before)throw new DomainException('Keine bestehende Postfachfreigabe.');
            $hash=$allow?$identity:(string)$before['identity_hash'];
            if($before&&(int)$before['is_allowed']===(int)$allow&&hash_equals((string)$before['identity_hash'],$hash)){$this->pdo->commit();return false;}
            $this->pdo->prepare('INSERT INTO tenant_m365_sender_grants(tenant_id,mailbox_id,identity_hash,is_allowed,revision,updated_by)
                VALUES(?,?,?,?,1,?) ON DUPLICATE KEY UPDATE identity_hash=VALUES(identity_hash),is_allowed=VALUES(is_allowed),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW(6)')
                ->execute([$tenant,$mailbox,$hash,(int)$allow,$actor]);
            $after=['mailbox_id'=>$mailbox,'identity_hash'=>$hash,'is_allowed'=>(int)$allow,'revision'=>$expected+1];
            $this->pdo->prepare('INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,\'mail\',?,?,?,?)')
                ->execute([$tenant,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$allow?'Microsoft-Absenderpostfach ausdrücklich freigegeben':'Microsoft-Absenderpostfach widerrufen']);
            $this->pdo->commit();return true;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
