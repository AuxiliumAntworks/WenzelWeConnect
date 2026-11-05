<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Explicit, validated PDF design snapshot. No global settings or implicit Wenzel fallback. */
final class TenantOfferPdfDesign
{
    public function __construct(private readonly PDO $pdo) {}

    public function forOffer(int $actor, int $tenant, int $offerId, string $action = 'pdf.open'): array
    {
        if (!in_array($action, ['pdf.open','pdf.download','pdf.send','link.send','approval.request','approval.approve','internal.send','cooperation.open'], true)) {
            throw new \InvalidArgumentException('Ungültige PDF-Aktion.');
        }
        (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, $action);
        return $this->forTenant($tenant);
    }

    public function forPublicOffer(string|TenantOfferLinkGrant $token,string $host):array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Public PDF design requires snapshot transaction.');
        $offer=TenantPublicOfferAccess::offer($this->pdo,$token,$host);
        return $this->forTenant((int)$offer['tenant_id']);
    }

    private function forTenant(int $tenant):array
    {
        // One statement prevents mixing base/profile revisions from different reads.
        $query = $this->pdo->prepare('SELECT p.values_json profile_values,p.revision profile_revision,b.values_json base_values,b.revision base_revision FROM tenant_design_profiles p JOIN tenant_design_profiles b ON b.scope_id=0 AND b.tenant_id IS NULL WHERE p.scope_id=? AND p.tenant_id=?');
        $query->execute([$tenant, $tenant]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new DomainException('Das Mandantendesign oder Grunddesign ist nicht eingerichtet.'); }
        $base = TenantDesignCatalog::validate(json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR),true);
        $own = TenantDesignCatalog::validate(json_decode($row['profile_values'],true,512,JSON_THROW_ON_ERROR));
        $values = TenantDesignCatalog::validate(array_replace($base,$own),true);
        $snapshot = [
            'tenant_id'=>$tenant,
            'profile_revision'=>(int)$row['profile_revision'],
            'base_revision'=>(int)$row['base_revision'],
            'values'=>$values,
        ];
        $snapshot['sha256'] = hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR));
        return $snapshot;
    }
}
