<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Contact records have one tenant; the same person can have independent records. */
final class TenantContactScope
{
    public static function enabled(?PDO $pdo=null): bool
    {
        $pdo ??= \App\Core\Database::optionalPdo();
        if (!$pdo || !\App\Core\DatabaseSchema::cachedTableExists($pdo,'tenant_contact_rollout')) return false;
        return (int)$pdo->query('SELECT enabled FROM tenant_contact_rollout WHERE id=1')->fetchColumn()===1;
    }

    /** Short serialization of contact settings requests and final adoption; no site-wide maintenance. */
    public static function lockRollout(PDO $pdo): void
    {
        if ((int)$pdo->query("SELECT GET_LOCK('weconnect_contact_rollout',30)")->fetchColumn()!==1)
            throw new DomainException('Die Kontaktpflege wird gerade aktualisiert. Bitte erneut speichern.');
    }

    public static function unlockRollout(PDO $pdo): void
    {
        $pdo->query("SELECT RELEASE_LOCK('weconnect_contact_rollout')");
    }

    public static function forOffer(PDO $pdo,int $offer): ?int
    {
        if (!self::enabled($pdo)) return null;
        $s=$pdo->prepare('SELECT tenant_id FROM offers WHERE id=?');$s->execute([$offer]);
        $tenant=(int)$s->fetchColumn();
        if ($tenant<1) throw new DomainException('Angebotsmandant für Ansprechpartner fehlt.');
        return $tenant;
    }

    /** Derivation is from stored ownership, never from a browser workspace. */
    public static function forContacts(PDO $pdo,array $ids,?int $tenant=null): ?int
    {
        if (!self::enabled($pdo) && $tenant===null) return null;
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id):bool=>$id>0)));
        if (!$ids) return $tenant;
        $s=$pdo->prepare('SELECT contact_id,tenant_id FROM tenant_contact_settings WHERE contact_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $s->execute($ids);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        $tenants=array_values(array_unique(array_map('intval',array_column($rows,'tenant_id'))));
        if (count($rows)!==count($ids)||count($tenants)!==1||($tenant!==null&&$tenant!==$tenants[0])) throw new DomainException('Ansprechpartner gehören nicht zum selben Mandanten.');
        return $tenants[0];
    }

    public static function requireContact(PDO $pdo,int $tenant,int $contact,bool $active=true,bool $lock=false): array
    {
        $s=$pdo->prepare('SELECT c.*,s.revision,s.signature_text AS tenant_signature_text FROM tenant_contact_settings s JOIN wenzel_contacts c ON c.id=s.contact_id WHERE s.tenant_id=? AND s.contact_id=?'.($active?' AND c.is_active=1 AND c.deleted_at IS NULL':'').($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$contact]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Ansprechpartner ist für diesen Mandanten nicht verfügbar.');
    }

    public static function legacyTenant(PDO $pdo): int
    {
        $tenant=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
        if($tenant<1)throw new DomainException('Wenzel-Mandant fehlt.');
        return $tenant;
    }

    public static function optionPredicate(PDO $pdo,?int $tenant=null): string
    {
        if(!self::enabled($pdo))return '';
        $tenant??=self::legacyTenant($pdo);
        return ' AND wc.deleted_at IS NULL AND EXISTS(SELECT 1 FROM tenant_contact_settings cs WHERE cs.contact_id=wc.id AND cs.tenant_id='.(int)$tenant.')';
    }

    public static function requireAsset(PDO $pdo,int $actor,int $contact): void
    {
        $s=$pdo->prepare("SELECT cs.contact_id FROM users u JOIN tenant_contact_settings cs ON cs.contact_id=? JOIN app_tenants t ON t.id=cs.tenant_id WHERE u.id=? AND u.status='active' AND (".\App\Auth\SysadminAccess::USER_SQL." OR (t.access_enabled=1 AND EXISTS(SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.tenant_id=t.id AND m.status='active')))");
        $s->execute([$contact,$actor]);if(!$s->fetchColumn())throw new DomainException('Kontaktdatei nicht verfügbar.');
    }

    public static function audit(PDO $pdo,int $actor,int $tenant,string $action,int $id,?array $before,array $after): void
    {
        $json=static fn($v)=>$v===null?null:json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $pdo->prepare('INSERT INTO tenant_contact_settings_audit(tenant_id,actor_id,action_code,record_id,before_values,after_values) VALUES(?,?,?,?,?,?)')->execute([$tenant,$actor,$action,$id,$json($before),$json($after)]);
    }
}
