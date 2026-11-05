<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Services\CooperationTemplateService;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Tenant-owned KV introduction template; saved agreements keep their own text. */
final class TenantCooperationIntroSettings
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string,mixed>> */
    public function contexts(int $actor): array
    {
        if (!$this->globalBlocksPermission($actor)) return [];
        return array_values(array_filter((new TenantPermissionPage($this->pdo))->contexts($actor),
            static fn(array $row): bool => $row['scope_code']==='offers' && (int)$row['max_access_level']===3));
    }

    /** @return array{tenant_id:int,tenant_name:string,template:string,source:string,version:string} */
    public function load(int $actor, int $tenant): array
    {
        $this->requireContext($actor,$tenant);
        return $this->snapshot($tenant);
    }

    public function templateForOffer(int $tenant): string
    {
        $target=$this->tenant($tenant);
        $stored=$this->stored($tenant);
        if ($stored) return (string)$stored['template_text'];
        if ($target['code']==='wenzel') throw new DomainException('Wenzels KV-Einleitung wurde noch nicht mandantenbezogen übernommen.');
        return CooperationTemplateService::defaultTemplate();
    }

    public function introForOffer(int $tenant,array $offer): string
    {
        return strtr($this->templateForOffer($tenant),[
            '{offer_number}'=>(string)($offer['offer_number']??''),
            '{customer_name}'=>(string)($offer['customer_name']??''),
            '{offer_title}'=>(string)($offer['title']??''),
        ]);
    }

    public function save(int $actor,int $tenant,string $version,string $template): bool
    {
        $this->validate($template);
        if ($this->pdo->inTransaction()) throw new LogicException('Die KV-Einleitung benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $this->requireWrite($actor,$tenant);
            $before=$this->snapshot($tenant,true);
            if (!hash_equals($before['version'],$version)) throw new PermissionConflict('Die KV-Einleitung wurde inzwischen geändert. Bitte neu laden.');
            if ($before['source']==='wenzel_pending') throw new DomainException('Wenzels bisherigen Text zuerst einmalig übernehmen.');
            if ($before['template']===$template) { $this->pdo->commit(); return false; }
            $this->pdo->prepare('INSERT INTO tenant_cooperation_intro_settings(tenant_id,template_text,revision,updated_by) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE template_text=VALUES(template_text),revision=revision+1,updated_by=VALUES(updated_by),updated_at=UTC_TIMESTAMP(6)')->execute([$tenant,$template,$actor]);
            $this->pdo->prepare("INSERT INTO tenant_cooperation_intro_audit(tenant_id,actor_id,before_template,after_template,reason) VALUES(?,?,?,?,'Mandanteneinleitung gespeichert')")->execute([$tenant,$actor,$before['template'],$template]);
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{tenant_id:int,tenant_name:string,template:string,source:string,version:string} */
    public function inspectWenzelSeed(): array
    {
        return $this->snapshot($this->wenzelId());
    }

    public function seedWenzel(int $actor,string $version): bool
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Die KV-Einleitung benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Nur ein aktiver globaler Sysadmin darf Wenzels KV-Text übernehmen.');
            $tenant=$this->wenzelId();
            $before=$this->snapshot($tenant,true);
            if (!hash_equals($before['version'],$version)) throw new PermissionConflict('Wenzels KV-Text hat sich seit der Vorschau geändert.');
            if ($before['source']==='tenant') { $this->pdo->commit(); return false; }
            $this->validate($before['template']);
            $this->pdo->prepare('INSERT INTO tenant_cooperation_intro_settings(tenant_id,template_text,revision,updated_by) VALUES(?,?,1,?)')->execute([$tenant,$before['template'],$actor]);
            $this->pdo->prepare("INSERT INTO tenant_cooperation_intro_audit(tenant_id,actor_id,before_template,after_template,reason) VALUES(?,?,?,?,'Wenzel-Bestandstext übernommen')")->execute([$tenant,$actor,null,$before['template']]);
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /**
     * Start values (decision S5): inside the caller's transaction. Stores the source tenant's previous text for that
     * tenant first (same audit wording as seedWenzel), then returns it as the copy source.
     */
    public function sourceTextWithin(int $actor,int $source): string
    {
        if (!$this->pdo->inTransaction()) throw new LogicException('Die Übernahme der KV-Einleitung benötigt die Transaktion des Aufrufers.');
        $snapshot=$this->snapshot($source,true);
        if ($snapshot['source']==='tenant') return $snapshot['template'];
        $this->validate($snapshot['template']);
        $this->pdo->prepare('INSERT INTO tenant_cooperation_intro_settings(tenant_id,template_text,revision,updated_by) VALUES(?,?,1,?)')->execute([$source,$snapshot['template'],$actor]);
        $this->pdo->prepare("INSERT INTO tenant_cooperation_intro_audit(tenant_id,actor_id,before_template,after_template,reason) VALUES(?,?,?,?,'Wenzel-Bestandstext übernommen')")->execute([$source,$actor,null,$snapshot['template']]);
        return $snapshot['template'];
    }

    /** Start values (decision S5): copies the text only when the tenant has no own text yet. */
    public function copyWithin(int $actor,int $tenant,string $template): bool
    {
        if (!$this->pdo->inTransaction()) throw new LogicException('Die Übernahme der KV-Einleitung benötigt die Transaktion des Aufrufers.');
        $this->validate($template);
        if ($this->stored($tenant,true)) return false;
        $this->pdo->prepare('INSERT INTO tenant_cooperation_intro_settings(tenant_id,template_text,revision,updated_by) VALUES(?,?,1,?)')->execute([$tenant,$template,$actor]);
        $this->pdo->prepare("INSERT INTO tenant_cooperation_intro_audit(tenant_id,actor_id,before_template,after_template,reason) VALUES(?,?,?,?,'Startwerte übernommen')")->execute([$tenant,$actor,null,$template]);
        return true;
    }

    private function requireWrite(int $actor,int $tenant): void
    {
        if (!$this->globalBlocksPermission($actor,true)) throw new DomainException('Keine Berechtigung für Angebotsbausteine.');
        if (SysadminAccess::allows($this->pdo,$actor,true)) {
            $this->tenant($tenant,true);
            return;
        }
        (new TenantAdministrationAuthority($this->pdo))->requireScope($actor,$tenant,'offers',3);
    }

    private function requireContext(int $actor,int $tenant): void
    {
        foreach ($this->contexts($actor) as $context) if ((int)$context['tenant_id']===$tenant) return;
        throw new DomainException('Keine Verwaltungsberechtigung für diesen Mandanten.');
    }

    /** @return array{id:int,code:string,name:string} */
    private function tenant(int $tenant,bool $lock=false): array
    {
        $statement=$this->pdo->prepare('SELECT id,code,name FROM app_tenants WHERE id=?'.($lock?' FOR UPDATE':''));
        $statement->execute([$tenant]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Mandant nicht gefunden.');
    }

    private function wenzelId(): int
    {
        $ids=$this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids)!==1) throw new DomainException('Wenzel-Mandant ist nicht eindeutig vorhanden.');
        return (int)$ids[0];
    }

    /** @return array<string,mixed>|null */
    private function stored(int $tenant,bool $lock=false): ?array
    {
        $statement=$this->pdo->prepare('SELECT template_text,revision FROM tenant_cooperation_intro_settings WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
        $statement->execute([$tenant]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return array{tenant_id:int,tenant_name:string,template:string,source:string,version:string} */
    private function snapshot(int $tenant,bool $lock=false): array
    {
        $target=$this->tenant($tenant,$lock);$row=$this->stored($tenant,$lock);
        $source=$row?'tenant':($target['code']==='wenzel'?'wenzel_pending':'neutral');
        $template=$row?(string)$row['template_text']:($source==='wenzel_pending'?CooperationTemplateService::fromBlock($this->pdo):CooperationTemplateService::defaultTemplate());
        $version=hash('sha256',json_encode([$tenant,$source,$row['revision']??null,$template],JSON_THROW_ON_ERROR));
        return ['tenant_id'=>$tenant,'tenant_name'=>(string)$target['name'],'template'=>$template,'source'=>$source,'version'=>$version];
    }

    private function validate(string $template): void
    {
        if (trim($template)==='' || strlen($template)>65535 || str_contains($template,"\0") || preg_match('//u',$template)!==1) {
            throw new InvalidArgumentException('Ungültiger KV-Einleitungstext.');
        }
    }

    private function globalBlocksPermission(int $actor,bool $lock=false): bool
    {
        if (SysadminAccess::allows($this->pdo,$actor,$lock)) return true;
        $statement=$this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND u.status='active' AND (LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin' OR p.code='offers.blocks') LIMIT 1".($lock?' FOR UPDATE':''));
        $statement->execute([$actor]);
        return (bool)$statement->fetchColumn();
    }
}
