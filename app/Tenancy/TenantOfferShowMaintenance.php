<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockReadinessService;
use App\Services\OfferEditLockService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Internal show preparation; caller must load fresh display data AFTER this returns. */
final class TenantOfferShowMaintenance
{
    public function __construct(private readonly PDO $pdo) {}

    public function run(int $actor,int $tenant,int $offer): array
    {
        if(!OfferReadMode::enabled())throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if($this->pdo->inTransaction())throw new LogicException('Offer show maintenance requires a fresh connection transaction.');
        $result=['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>'','errors'=>[]];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'view');
            $eligible=empty($row['hidden_at']) && OfferBlockReadinessService::blocks($this->pdo)
                && !OfferEditLockService::isLocked($row)
                && (new OfferObjectPermission($this->pdo))->permits($actor,$tenant,$offer,'action.offers.edit');
            $editor=$eligible && OfferBlockReadinessService::editor($this->pdo);
            $this->pdo->commit();
        }catch(Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $error;
        }
        // Lack of edit rights skips automatic writes, without denying an authorized view.
        if(!$eligible)return $result;
        // Each existing writer owns its transaction and rechecks current rights/locks.
        // Retain order and per-step failure isolation; never initialize global catalogs here.
        if($editor){
            try{(new TenantOfferAutomaticStructure($this->pdo))->apply($actor,$tenant,$offer);}
            catch(Throwable $error){$result['errors'][]='Automatische Bausteinstruktur: '.$error->getMessage();}
        }
        try{
            $intro=(new TenantOfferAutomaticIntro($this->pdo))->applyForDisplay($actor,$tenant,$offer);
            $result['automaticIntroTemplateApplied']=$intro['automaticIntroTemplateApplied'];
            $result['automaticIntroTemplateTitle']=$intro['automaticIntroTemplateTitle'];
        }catch(Throwable $error){$result['errors'][]='Automatische Einleitung: '.$error->getMessage();}
        return $result;
    }
}
