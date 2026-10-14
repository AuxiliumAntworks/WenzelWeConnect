<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Internal snapshot for already authorized workflows. Reads saved content without repairing or rendering it. */
final class TenantOfferContentSnapshot
{
    private const DIRECT_TABLES = [
        'offer_contact_assignments','offer_customer_contacts','offer_approvals',
        'offer_sections','offer_items','offer_block_instances','offer_freight_tariff_lines',
        'offer_freight_matrices','offer_freight_price_adjustments','offer_locations',
    ];
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant, int $offerId): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $this->pdo->beginTransaction();
        }
        try {
            $query = $this->pdo->prepare('SELECT * FROM offers WHERE tenant_id=? AND id=?');
            $query->execute([$tenant,$offerId]);
            $offer = $query->fetch(PDO::FETCH_ASSOC);
            if (!$offer) { throw new DomainException('Angebot nicht verfügbar.'); }
            $snapshot = ['offer'=>\App\Services\OfferCreationTemplateCatalog::snapshotOffer($offer)];
            foreach (self::DIRECT_TABLES as $table) {
                $snapshot[$table] = null;
                if (!DatabaseSchema::tableExists($this->pdo,$table)) { continue; }
                $query = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE offer_id=? ORDER BY id');
                $query->execute([$offerId]);
                $snapshot[$table] = $query->fetchAll(PDO::FETCH_ASSOC);
                if($table==='offer_block_instances')$snapshot[$table]=array_map([\App\Services\OfferServiceGroupPolicy::class,'snapshotRow'],$snapshot[$table]);
            }
            foreach (['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table) {
                $snapshot[$table] = null;
                if (!DatabaseSchema::tableExists($this->pdo,$table)) { continue; }
                if ($snapshot['offer_freight_matrices'] === null) { throw new DomainException('Unvollständiges Kalkulationsschema.'); }
                $query = $this->pdo->prepare('SELECT child.* FROM '.$table.' child JOIN offer_freight_matrices m ON m.id=child.offer_matrix_id WHERE m.offer_id=? ORDER BY child.id');
                $query->execute([$offerId]);
                $snapshot[$table] = $query->fetchAll(PDO::FETCH_ASSOC);
                if($table==='offer_block_instances')$snapshot[$table]=array_map([\App\Services\OfferServiceGroupPolicy::class,'snapshotRow'],$snapshot[$table]);
            }
            if ($ownsTransaction) { $this->pdo->commit(); }
            return $snapshot;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    public function fingerprint(int $tenant,int $offerId): string
    {
        return hash('sha256',json_encode($this->capture($tenant,$offerId),JSON_THROW_ON_ERROR));
    }
}
