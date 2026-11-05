<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/** Global master-data administration requires its own explicit grant. */
final class TenantRegistry
{
    public function __construct(private PDO $pdo) {}

    public function authorize(int $actor, bool $lock=false): void
    {
        if((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,$lock))return;
        $s=$this->pdo->prepare("SELECT u.id FROM users u JOIN tenant_registry_administrators a ON a.user_id=u.id WHERE u.id=? AND u.status='active'".($lock?' FOR UPDATE':''));
        $s->execute([$actor]);
        if(!$s->fetchColumn())throw new DomainException('Keine Berechtigung zur zentralen Mandantenpflege.');
    }

    public function load(int $actor, int $id=0): array
    {
        $this->authorize($actor);
        $tenants=$this->pdo->query('SELECT id,code,name,entry_domain,access_enabled,revision FROM app_tenants ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
        $target=['id'=>0,'code'=>'','name'=>'','entry_domain'=>null,'access_enabled'=>0,'revision'=>0];
        if($id) {
            $matches=array_values(array_filter($tenants,static fn($t)=>(int)$t['id']===$id));
            if(!$matches)throw new DomainException('Mandant nicht gefunden.');
            $target=$matches[0];
        }
        $s=$this->pdo->prepare('SELECT actor_id,before_values,after_values,occurred_at FROM tenant_registry_audit WHERE tenant_id=? ORDER BY id DESC LIMIT 20');
        $s->execute([$id]);
        return ['tenants'=>$tenants,'target'=>$target,'history'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function save(int $actor, int $id, int $expected, string $code, string $name, ?string $entryDomain=null, int $template=0, string $templateHash=''): int
    {
        $name=trim($name);
        if ($template < 0 || ($id > 0 && $template !== 0)) throw new InvalidArgumentException('Einrichtungsvorlagen können nur bei der Anlage übernommen werden.');
        $domainProvided=$entryDomain!==null;
        $entryDomain=TenantDomain::normalize($entryDomain??'');
        if($name==='' || mb_strlen($name)>190 || preg_match('/[\x00-\x1f\x7f]/u',$name))throw new InvalidArgumentException('Bitte einen Namen mit höchstens 190 Zeichen eingeben.');
        if(!preg_match('/^[a-z][a-z0-9_-]{1,31}$/D',$code))throw new InvalidArgumentException('Das Kürzel benötigt 2–32 Zeichen: Kleinbuchstaben, Ziffern, Bindestrich oder Unterstrich; Beginn mit Buchstabe.');
        if($id<0 || $expected<0)throw new InvalidArgumentException('Ungültiger Mandantenbezug.');
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor,true);
            $before=null;
            $setup=null;
            if($id) {
                $s=$this->pdo->prepare('SELECT code,name,entry_domain,access_enabled,revision FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$id]);$before=$s->fetch(PDO::FETCH_ASSOC);
                if(!$before)throw new DomainException('Mandant nicht gefunden.');
                if(!$domainProvided)$entryDomain=$before['entry_domain'];
                if((int)$before['revision']!==$expected)throw new PermissionConflict('Der Mandant wurde inzwischen geändert. Bitte neu laden.');
                if($before['code']!==$code)throw new InvalidArgumentException('Das Mandantenkürzel ist nach der Anlage unveränderlich.');
                if($before['name']===$name && $before['entry_domain']===$entryDomain){$this->pdo->commit();return $id;}
                $s=$this->pdo->prepare('UPDATE app_tenants SET name=?,entry_domain=?,revision=revision+1 WHERE id=?');$s->execute([$name,$entryDomain,$id]);
            } else {
                if($expected!==0)throw new InvalidArgumentException('Ungültiger Anlagebezug.');
                $s=$this->pdo->prepare('INSERT INTO app_tenants (code,name,entry_domain,access_enabled) VALUES (?,?,?,0)');$s->execute([$code,$name,$entryDomain]);
                // AuditedPDO can insert its own audit row after the tenant insert.
                $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE code=?');$s->execute([$code]);$id=(int)$s->fetchColumn();
                if ($template > 0) $setup=(new TenantSetupTemplates($this->pdo))->applyToNewTenant($actor,$id,$template,$templateHash);
                // Decision S1 (2026-11-04): a new tenant starts with its own copy of the legacy owner's start values.
                $startValues=(new TenantStartValues($this->pdo))->copyForNewTenant($actor,$id);
            }
            $after=['code'=>$code,'name'=>$name,'entry_domain'=>$entryDomain,'access_enabled'=>(int)($before['access_enabled']??0),'revision'=>$before?((int)$before['revision']+1):0];
            if ($setup !== null) $after['setup_template']=$setup;
            if (isset($startValues)) $after['start_values']=$startValues;
            $s=$this->pdo->prepare('INSERT INTO tenant_registry_audit (tenant_id,actor_id,before_values,after_values) VALUES (?,?,?,?)');
            $s->execute([$id,$actor,$before?json_encode($before,JSON_THROW_ON_ERROR):null,json_encode($after,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return $id;
        } catch(Throwable $e) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if($e instanceof PDOException && ($e->errorInfo[1]??null)===1062)throw new InvalidArgumentException('Mandantenkürzel ist bereits vergeben.');
            throw $e;
        }
    }
}
