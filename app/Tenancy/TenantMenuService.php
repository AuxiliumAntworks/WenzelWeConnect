<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use Throwable;

final class TenantMenuService
{
    public function __construct(private PDO $pdo) {}
    public function authorize(int $actor,bool $lock=false): void
    {
        if(!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,$lock))throw new DomainException('Menüverwaltung ist SYSADMIN vorbehalten.');
    }
    public function tenants(int $actor): array
    {
        $this->authorize($actor);
        return $this->pdo->query('SELECT id,name FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function load(int $actor,int $tenant): array
    {
        $this->authorize($actor);
        $s=$this->pdo->prepare('SELECT id,name FROM app_tenants WHERE id=?');$s->execute([$tenant]);$target=$s->fetch(PDO::FETCH_ASSOC);
        if(!$target)throw new DomainException('Mandant nicht gefunden.');
        return ['target'=>$target]+$this->read($tenant);
    }
    /** Read presentation preferences only; never grants access to the contained destinations. */
    public function read(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT values_json,revision FROM tenant_menu_profiles WHERE tenant_id=?');$s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        return ['values'=>$row?json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR):[], 'revision'=>$row?(int)$row['revision']:0];
    }
    public function save(int $actor,int $tenant,int $expected,array $values,array $catalog): void
    {
        $values=TenantMenuStructure::validate($values,$catalog);
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor,true);
            $this->load($actor,$tenant);
            $this->pdo->prepare("INSERT IGNORE INTO tenant_menu_profiles(tenant_id,values_json) VALUES(?,'{}')")->execute([$tenant]);
            $s=$this->pdo->prepare('SELECT revision,values_json FROM tenant_menu_profiles WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if((int)$row['revision']!==$expected)throw new PermissionConflict('Die Menüstruktur wurde inzwischen geändert. Bitte neu laden.');
            $json=json_encode($values,JSON_THROW_ON_ERROR);
            $this->pdo->prepare('UPDATE tenant_menu_profiles SET values_json=?,revision=revision+1 WHERE tenant_id=?')->execute([$json,$tenant]);
            $this->pdo->prepare('INSERT INTO tenant_menu_history(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$tenant,$actor,$row['values_json'],$json]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
