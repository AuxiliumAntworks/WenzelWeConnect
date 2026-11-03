<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Tenant customer actions: live global Sysadmin or tenant role/user grants in scope 'customers', workspace released. */
final class CustomerActionPermissionResolver
{
    public function __construct(private readonly PDO $pdo) {}

    public function resolve(int $actor, int $tenant, string $action): ActionPermissionDecision
    {
        return (new TenantAddressMapAccess($this->pdo))->resolveCustomerScope($actor, $tenant, $action, CustomerActionCatalog::requiredLevel($action));
    }

    public function require(int $actor, int $tenant, string $action): void
    {
        if (!$this->resolve($actor, $tenant, $action)->permissionGranted) {
            throw new DomainException('Diese Kundenaktion ist im Mandanten nicht freigegeben.');
        }
    }
}
