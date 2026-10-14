<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferEditLockService;
use DomainException;
use PDO;

/** Authorize a read-only refresh of an old unsigned removal link, never a removal. */
final class TenantOfferBlockRemovalRefresh
{
    public function __construct(private readonly PDO $pdo) {}

    public function authorize(int $actor,int $tenant,int $offer,int $block): void
    {
        if(!OfferReadMode::enabled())throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if(min($actor,$tenant,$offer,$block)<1)throw new DomainException('Ungültiger Entfernen-Link.');
        if($this->pdo->inTransaction())throw new \LogicException('Removal refresh requires a fresh read snapshot.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);
            $row=$access->offer($actor,$tenant,$offer,'edit');
            // Same lock rule as the writer; no additional approval-status condition.
            if(OfferEditLockService::isLocked($row))throw new DomainException('Das Angebot ist für die Bearbeitung gesperrt.');
            $access->child($actor,$tenant,$offer,'block',$block,'edit');
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
