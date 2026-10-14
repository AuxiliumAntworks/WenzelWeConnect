<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferPdfDownloadService;
use PDO;

/** One read snapshot for the offer, its action rights and historical PDF accesses. */
final class TenantOfferDownloadLog
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $offerId): array
    {
        if (!OfferReadMode::enabled()) throw new \DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($this->pdo->inTransaction()) throw new \LogicException('Download log requires a fresh read snapshot.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $access->offer($actor, $tenant, $offerId, 'download_log.view');
            $canOpenPdf = true;
            try { $access->offer($actor, $tenant, $offerId, 'pdf.open'); }
            catch (\DomainException) { $canOpenPdf = false; }
            $data = OfferPdfDownloadService::pageData($this->pdo, $offerId, $tenant);
            $this->pdo->commit();
            return $data + ['tenantId'=>$tenant, 'canOpenPdf'=>$canOpenPdf];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
