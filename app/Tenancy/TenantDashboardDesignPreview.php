<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Read-only visual context. Never selects or releases an operational workspace. */
final class TenantDashboardDesignPreview
{
    public function __construct(private readonly PDO $pdo) {}

    public function available(int $actor): array
    {
        if (!TenantDesignParameters::enabled()) return [];
        $s=$this->pdo->prepare('SELECT t.id,t.code,t.name FROM users u JOIN app_tenants t ON 1=1 WHERE u.id=? AND '.SysadminAccess::USER_SQL.' AND EXISTS (SELECT 1 FROM tenant_design_parameter_profiles WHERE scope_id=0) ORDER BY t.id');
        $s->execute([$actor]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function load(int $actor,mixed $requested): array
    {
        if (!is_string($requested)||!preg_match('/^[1-9][0-9]{0,9}$/D',$requested)||(float)$requested>4294967295) throw new DomainException('Ungültiger Mandant für die Designvorschau.');
        $target=null;
        foreach ($this->available($actor) as $tenant) if ((int)$tenant['id']===(int)$requested) $target=$tenant;
        if (!$target) throw new DomainException('Designvorschau nur für einen aktiven globalen Sysadmin und ein verfügbares Mandantendesign.');
        $panel=(new TenantDesignParameters($this->pdo))->load($actor,(int)$target['id']);
        return ['tenant'=>$target,'values'=>$panel['effective']];
    }

    public function render(int $actor,array $preview,callable $render): mixed
    {
        // Recheck live authority after dashboard loading, before exposing the preview.
        if (!TenantDesignParameters::enabled()||!SysadminAccess::allows($this->pdo,$actor)) throw new DomainException('Die Berechtigung für die Designvorschau ist nicht mehr verfügbar.');
        return TenantDesignParameterContext::within((int)$preview['tenant']['id'],$preview['values'],$render,['dashboard_preview'=>$preview['tenant']]);
    }
}
