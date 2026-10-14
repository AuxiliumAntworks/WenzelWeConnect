<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{OfferContactRoleService,OfferEditLockService,OfferStructureLayout};
use PDO;

/** Preserve library/manual intro content; retain authorized daily-price status maintenance. */
final class TenantOfferAutomaticIntro
{
    public function __construct(private readonly PDO $pdo) {}

    public function apply(int $actor,int $tenant,int $offer): int
    {
        return $this->applyForDisplay($actor,$tenant,$offer)['automaticIntroTemplateApplied'];
    }

    /** Count and display title from the same authorized write transaction. */
    public function applyForDisplay(int $actor,int $tenant,int $offer): array
    {
        $result=['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>''];
        if(!OfferReadMode::enabled())throw new \DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if($this->pdo->inTransaction())throw new \LogicException('Automatic intro owns its transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try{
            $access=new TenantOfferAccess($this->pdo);
            $row=$access->offer($actor,$tenant,$offer,'edit',true);
            if(OfferEditLockService::isLocked($row)){$this->pdo->commit();return $result;}
            // Current operational behavior: even historical/disabled service groups
            // prevent automatic replacement of an offer-wide introduction.
            if(\App\Services\OfferServiceGroupPolicy::offerHasGroups($this->pdo,$offer)){$this->pdo->commit();return $result;}
            $s=$this->pdo->prepare('SELECT obi.*,ob.name library_name,ob.code library_code,ob.block_type,ob.config_json,ob.group_code library_group_code,ob.structure_area_key library_structure_area_key FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=? AND obi.is_enabled=1 ORDER BY obi.sort_order,obi.id FOR UPDATE');
            $s->execute([$offer]);$blocks=$s->fetchAll(PDO::FETCH_ASSOC);
            if(!$blocks){$this->pdo->commit();return ['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>'Einleitung * Standard'];}
            $resources=new TenantOfferResources($this->pdo);
            foreach($blocks as $block)if((int)($block['block_id']??0)>0)$resources->require($tenant,'block',(int)$block['block_id']);
            $rules=(new TenantOfferPdfRules($this->pdo))->capture($tenant);
            $layout=new OfferStructureLayout(array_column($rules,null,'area_key'));
            $daily=false;
            foreach($blocks as $block){
                if(OfferContactRoleService::isPrimaryDailyPriceBlock($block)){$daily=true;continue;}
                if(OfferContactRoleService::countsAgainstPureDailyPrice($block,$layout)){$daily=false;break;}
            }
            $title=$daily?'Einleitung * Tagespreis':'Einleitung * Standard';
            // Classification uses the same SQL predicates as the existing automatic intro path.
            if($daily){
                foreach(['(obi.block_code="intro.signature" OR ob.group_code="intro" OR ob.block_type="intro_text")','(obi.block_code="wenzel.contact_persons_placeholder" OR ob.code="wenzel.contact_persons_placeholder" OR ob.group_code IN ("contact_persons","ansprechpartner") OR LOWER(COALESCE(ob.name,"")) LIKE "%ansprechpartner%")'] as $predicate){
                    $s=$this->pdo->prepare('UPDATE offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id SET obi.edit_status="complete",obi.updated_by=?,obi.updated_at=NOW() WHERE obi.offer_id=? AND obi.is_enabled=1 AND obi.edit_status<>"complete" AND '.$predicate);
                    $s->execute([$actor,$offer]);
                }
            }
            // Library content is copied on create/reload. Opening an offer or
            // changing its service profile must never replace content or metadata.
            $access->offer($actor,$tenant,$offer,'edit',true);
            $this->pdo->commit();return ['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>$title];
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
