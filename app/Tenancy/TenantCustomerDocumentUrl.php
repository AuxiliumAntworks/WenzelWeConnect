<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use DomainException;
use PDO;

final class TenantCustomerDocumentUrl
{
    public static function internal(PDO $pdo,int $document): string
    {
        $q=$pdo->prepare('SELECT d.id,d.tenant_id,t.entry_domain FROM customer_documents d JOIN app_tenants t ON t.id=d.tenant_id AND t.access_enabled=1 JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1 WHERE d.id=?');
        $q->execute([$document]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Dokumentdomain nicht verfügbar.');
        $domain=TenantDomain::normalize((string)$row['entry_domain']);
        if (!$domain) throw new DomainException('Dokumentdomain nicht verfügbar.');
        $base=Env::get('APP_ENV')==='local'?'http://127.0.0.1:8088':'https://'.$domain;
        return $base.'/system/documents/show?'.http_build_query(['id'=>$document,'tenant'=>(int)$row['tenant_id']]);
    }
}
