<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use PDOException;
use RuntimeException;

/** An explicit mail-only release never grants workspace or module access. */
final class TenantMailRelease
{
    public function __construct(private readonly PDO $pdo) {}

    public function record(int $tenant, bool $lock=false): ?array
    {
        try {
            $s=$this->pdo->prepare('SELECT * FROM tenant_mail_releases WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
            $s->execute([$tenant]);
            return $s->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (PDOException $e) {
            // During additive rollout, existing active tenants retain their old path.
            if ($e->getCode()==='42S02') return null;
            throw $e;
        }
    }

    public function requireEnabled(int $tenant, bool $lock=false): void
    {
        $s=$this->pdo->prepare('SELECT access_enabled FROM app_tenants WHERE id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant]);$active=$s->fetchColumn();
        if ($active!==false && (int)$active===1) return;
        $release=$this->record($tenant,$lock);
        if ($active===false || !$release || (int)$release['is_enabled']!==1) {
            throw new RuntimeException('Mailversand für diesen Mandanten ist nicht eingerichtet oder nicht freigeschaltet.');
        }
        $this->adminDomain($release,$lock);
    }

    public function callbackDomain(int $tenant): ?string
    {
        $release=$this->record($tenant);
        return $release ? TenantDomain::normalize((string)$release['callback_domain']) : null;
    }

    private function adminDomain(array $release, bool $lock=false): string
    {
        $s=$this->pdo->prepare('SELECT t.entry_domain,t.access_enabled FROM app_tenants t JOIN tenant_operation_primary p ON p.tenant_id=t.id AND p.id=1 WHERE t.id=?'.($lock?' FOR UPDATE':''));
        $s->execute([(int)$release['admin_tenant_id']]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['access_enabled']!==1 || $row['entry_domain']!==$release['callback_domain']) {
            throw new RuntimeException('Die Verwaltungsdomain der Mailfreigabe wurde geändert oder gesperrt. Mailfreigabe bitte erneut prüfen.');
        }
        $domain=TenantDomain::normalize($row['entry_domain']);
        if (!$domain) throw new RuntimeException('Verwaltungsdomain für Microsoft-Rücksprung fehlt.');
        return $domain;
    }
}
