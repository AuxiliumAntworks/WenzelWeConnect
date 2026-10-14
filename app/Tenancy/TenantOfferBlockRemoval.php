<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{OfferServiceGroupPolicy,OfferServiceGroupService};
use DomainException;
use PDO;
use Throwable;

/** Internal adapter for the three existing remove-block branches; no HTTP activation. */
final class TenantOfferBlockRemoval
{
    public function __construct(private readonly PDO $pdo) {}

    /** Revision comes from the authorized caller; never replace a submitted stale version. */
    public function remove(int $actor,int $tenant,int $offerId,string $revision,int $id,?string $ip=null,?string $userAgent=null): array
    {
        $access=new TenantOfferServiceGroupAccess($this->pdo,$tenant);
        $pdo=$this->pdo;
        if($pdo->inTransaction())throw new \LogicException('Removal owns its transaction.');
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $pdo->beginTransaction();
        try {
            $access->authorize($actor,$offerId);
            $stmt=$pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=? ORDER BY id FOR UPDATE');
            $stmt->execute([$offerId]);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if($revision==='' || !hash_equals(OfferServiceGroupService::revision($rows),$revision)) {
                throw new DomainException('Das Angebot wurde inzwischen geändert. Bitte neu laden; Ihre Änderung wurde nicht ausgeführt.');
            }
            $block=null;
            foreach($rows as $row)if((int)$row['id']===$id){$block=$row;break;}
            if(!$block)throw new DomainException('Baustein gehört nicht zum Angebot.');
            if(OfferServiceGroupPolicy::isGroup($block)) {
                // Preserve the existing dialog instead of deleting a managed group here.
                $pdo->commit();return ['action'=>'group_dialog','group_id'=>$id];
            }
            if(OfferServiceGroupPolicy::isLegacyGroup($block) && OfferServiceGroupService::hasAssignedChildren($pdo,$offerId,$id)) {
                // The established group writer owns its transaction and rechecks rights,
                // all rows and the SAME revision. No write occurred in this dispatch transaction.
                $pdo->rollBack();
                (new OfferServiceGroupService($pdo))->removeLegacyForTenant($actor,$tenant,$offerId,$revision,$id,$ip,$userAgent);
                return ['action'=>'removed','instance_id'=>$id];
            }
            $stmt=$pdo->prepare('UPDATE offer_block_instances SET is_enabled=0, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
            $stmt->execute([':uid'=>$actor,':id'=>$id,':offer_id'=>$offerId]);
            (new TenantOfferBlockRemovalEffects($pdo))->applyInTransaction($actor,$tenant,$offerId,$block,['ip'=>$ip,'user_agent'=>$userAgent]);
            $access->authorize($actor,$offerId);
            if(!$pdo->inTransaction())throw new \LogicException('Removal transaction ended unexpectedly.');
            $pdo->commit();return ['action'=>'removed','instance_id'=>$id];
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }
}
