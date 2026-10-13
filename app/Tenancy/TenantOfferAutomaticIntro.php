<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{OfferContactRoleService,OfferEditLockService,OfferStructureLayout,OfferTextAlignmentService};
use PDO;

/** Existing automatic intro behavior, confined to the explicitly authorized editable offer. */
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
            $profile=$daily?'daily_price':'standard';
            $title=$daily?'Einleitung * Tagespreis':'Einleitung * Standard';
            // Filter before ordering/limiting: a foreign high-priority template cannot mask the authorized one.
            $template=false;
            if(\App\Core\DatabaseSchema::tableExists($this->pdo,'offer_text_templates')){
            $s=$this->pdo->prepare("SELECT t.* FROM offer_text_templates t JOIN tenant_offer_resources r ON r.resource_kind='text_template' AND r.resource_id=t.id WHERE t.is_active=1 AND LOWER(TRIM(t.title))=LOWER(TRIM(?)) AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?)) ORDER BY (t.block_id IS NOT NULL) DESC,t.is_default DESC,t.sort_order,t.id LIMIT 1");
            $s->execute([$title,$tenant,$tenant]);$template=$s->fetch(PDO::FETCH_ASSOC);
            }
            if($template&&(int)($template['block_id']??0)>0)$resources->require($tenant,'block',(int)$template['block_id']);
            // Classification uses the same SQL predicates as the existing automatic intro path.
            if($daily){
                foreach(['(obi.block_code="intro.signature" OR ob.group_code="intro" OR ob.block_type="intro_text")','(obi.block_code="wenzel.contact_persons_placeholder" OR ob.code="wenzel.contact_persons_placeholder" OR ob.group_code IN ("contact_persons","ansprechpartner") OR LOWER(COALESCE(ob.name,"")) LIKE "%ansprechpartner%")'] as $predicate){
                    $s=$this->pdo->prepare('UPDATE offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id SET obi.edit_status="complete",obi.updated_by=?,obi.updated_at=NOW() WHERE obi.offer_id=? AND obi.is_enabled=1 AND obi.edit_status<>"complete" AND '.$predicate);
                    $s->execute([$actor,$offer]);
                }
            }
            $updated=0;
            if($template&&trim((string)($template['content']??''))!==''){
                $s=$this->pdo->prepare('SELECT obi.id,obi.data_json FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=? AND obi.is_enabled=1 AND (obi.block_code="intro.signature" OR ob.group_code="intro" OR ob.block_type="intro_text") ORDER BY obi.sort_order,obi.id');
                $s->execute([$offer]);
                foreach($s->fetchAll(PDO::FETCH_ASSOC) as $intro){
                    $data=json_decode((string)($intro['data_json']??''),true);if(!is_array($data))$data=[];
                    $applied=trim((string)($data['auto_intro_template_profile']??''));
                    if($applied===''&&!empty($data['auto_daily_price_intro_template_applied']))$applied='daily_price';
                    if($applied===$profile)continue;
                    unset($data['auto_daily_price_intro_template_applied'],$data['auto_intro_template_manually_edited']);
                    $data['auto_intro_template_applied']=true;$data['auto_intro_template_profile']=$profile;
                    $data['auto_text_template_id']=(int)$template['id'];$data['auto_text_template_title']=(string)($template['title']??$title);
                    if(trim((string)($template['text_align']??''))!=='')$data['text_align']=OfferTextAlignmentService::normalize((string)$template['text_align']);
                    $update=$this->pdo->prepare('UPDATE offer_block_instances SET content=?,data_json=?,updated_by=?,updated_at=NOW() WHERE id=? AND offer_id=? AND is_enabled=1');
                    $update->execute([(string)$template['content'],json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$actor,(int)$intro['id'],$offer]);$updated++;
                }
            }
            $access->offer($actor,$tenant,$offer,'edit',true);
            $this->pdo->commit();return ['automaticIntroTemplateApplied'=>$updated,'automaticIntroTemplateTitle'=>$title];
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
