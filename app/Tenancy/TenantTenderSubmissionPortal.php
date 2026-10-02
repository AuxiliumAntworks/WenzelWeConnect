<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Saves portal access independently of the approved documents and the actual submission. */
final class TenantTenderSubmissionPortal
{
    public function __construct(private PDO $pdo) {}

    public function version(int $actor, int $tenant, int $tender): string
    {
        $parent = (new TenantTenderWorkspace($this->pdo))->find($actor, $tenant, $tender);
        $portal = (new TenantTenderPortalLink($this->pdo))->read($actor, $tenant, $tender);
        return hash('sha256', json_encode([$parent, $portal['expected']], JSON_THROW_ON_ERROR));
    }

    public function save(int $actor, int $tenant, int $tender, string $expected, string $request, array $input): int
    {
        $input = array_intersect_key($input, array_flip(['tender_link', 'portal_username', 'portal_password', 'clear_portal_password']));
        foreach ($input as $value) if (!is_string($value)) throw new \InvalidArgumentException('Ungültige Portalangabe.');
        if (trim($input['tender_link'] ?? '') === '') throw new \InvalidArgumentException('Bitte den Link zum ausschreibungsspezifischen Portal eingeben.');
        $links = new TenantTenderPortalLink($this->pdo);
        $payload = $links->fingerprint([$tender, $expected, $input]);
        return (new TenantTenderPortalAccess($actor, $tenant))->writeOnce($this->pdo, $request, $payload, 'index', function () use ($actor, $tenant, $tender, $expected, $input, $links): int {
            $workspace = new TenantTenderWorkspace($this->pdo);
            $workspace->requireWrite($actor, $tenant);
            $workspace->find($actor, $tenant, $tender, true);
            if (!hash_equals($this->version($actor, $tenant, $tender), $expected)) throw new PermissionConflict('Ausschreibung oder Portalangaben wurden geändert. Bitte neu laden.');
            $current = $links->read($actor, $tenant, $tender);
            $links->save($actor, $tenant, $tender, $current['expected'], $input + ['portal_id' => '0'], false, true);
            $workspace->requireWrite($actor, $tenant);
            return $links->read($actor, $tenant, $tender)['portal_id'];
        });
    }
}
