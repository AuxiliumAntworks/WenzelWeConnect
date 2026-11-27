<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferShowDataService;
use DomainException;
use PDO;

/** Internal data for the unchanged offer header/contact/version views; not a public response or full page. */
final class TenantOfferShowOverview
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor,int $tenant,int $id): array
    {
        if(!OfferReadMode::enabled())throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if($this->pdo->inTransaction())throw new \LogicException('Offer overview requires a fresh read snapshot.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);
            $offer=$access->offer($actor,$tenant,$id,'view');
            $company=(int)($offer['offer_company_id']??0);
            if($company>0)(new TenantOfferResources($this->pdo))->require($tenant,'company',$company);
            $contact=(int)($offer['customer_contact_id']??0);
            if($contact>0){
                $query=$this->pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');
                $query->execute([$contact,(int)$offer['customer_id']]);
                if(!$query->fetchColumn())throw new DomainException('Der Hauptansprechpartner gehört nicht zum Unternehmen des Angebots. Bitte die Zuordnung prüfen.');
            }
            // The existing service preserves decoding, branch fallback and all display aliases.
            // Its schema guard is read-only inside this transaction; no defaults/backfill on GET.
            $o=(new OfferShowDataService())->offer($this->pdo,$id);
            if((int)$o['tenant_id']!==$tenant)throw new DomainException('Fremder Angebotsstand.');
            try{$offerCustomerContacts=$this->customerContacts($offer);}
            catch(\Throwable $error){$offerCustomerContacts=[];error_log('Tenant offer customer contacts: '.get_class($error));}
            $offerPreviousVersionsError=false;
            try{$offerPreviousVersions=$this->versions($actor,$tenant,$offer);}
            catch(\Throwable $error){$offerPreviousVersions=[];$offerPreviousVersionsError=true;error_log('Tenant offer previous versions: '.get_class($error));}
            $processorContact=$this->assignedContacts($tenant,$id,'processor',true)[0]??null;
            $salesContact=$this->assignedContacts($tenant,$id,'sales',true)[0]??null;
            $dispatcherContacts=$this->assignedContacts($tenant,$id,'dispatcher',false);
            if(!$dispatcherContacts){
                // Historical display only, authorized through this offer. Current membership does
                // not erase a saved dispatcher (user decision 12.10.2026) or grant them access.
                foreach(\App\Services\OfferSpotDispatcherService::recipients($this->pdo,$id,false) as $recipient){
                    $dispatcherContacts[]=$recipient+['role_title'=>'Disposition','assignment_show_on_pdf'=>1];
                }
            }
            $supplement=$this->supplement($actor,$tenant,$id);
            $positions=$this->positions($tenant,$id);
            $blocks=$this->blocks($tenant,$id);
            $availableBlocks=$catalogErrors=[];
            if($blocks['blocksReady']){
                try{$availableBlocks=(new TenantOfferBlockCatalog($this->pdo))->available($actor,$tenant,$id);}
                catch(\Throwable $error){$catalogErrors[]='Bausteinbibliothek: '.$error->getMessage();}
            }
            $check=null;$issueGroupCandidates=$validationErrors=[];
            try{
                $validation=(new TenantOfferChecklist($this->pdo))->data($actor,$tenant,$id);
                $check=$validation['check'];$issueGroupCandidates=$validation['issueGroupCandidates'];
            }catch(\Throwable $error){
                // Never turn an unavailable/unauthorized check into an empty, green checklist.
                $validationErrors[]='Angebotsprüfung: '.$error->getMessage();
            }
            $state=(new TenantOfferShowState($this->pdo))->data($actor,$tenant,$id);
            $relations=(new TenantOfferShowRelations($this->pdo))->data($actor,$tenant,$id);
            $comments=(new TenantOfferShowComments($this->pdo))->data($actor,$tenant,$id);
            $serviceGroups=(new TenantOfferShowServiceGroups($this->pdo))->data($actor,$tenant,$id);
            $offerActionRights=(new TenantOfferShowRights($this->pdo))->data($actor,$tenant,$id);
            $portalLink=(new TenantOfferShowPortalLink($this->pdo))->data($actor,$tenant,$offer,$offerActionRights);
            $this->pdo->commit();
            return $portalLink+$serviceGroups+$comments+$relations+$state+$blocks+$positions+$supplement+compact('check','issueGroupCandidates','validationErrors','availableBlocks','catalogErrors','o','offerCustomerContacts','offerPreviousVersions','offerPreviousVersionsError','processorContact','salesContact','dispatcherContacts','offerActionRights');
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function customerContacts(array $offer): array
    {
        if(!DatabaseSchema::cachedTableExists($this->pdo,'offer_customer_contacts'))return [];
        // Legacy GET inserts a missing primary association. Reproduce its displayed result without a backfill.
        // An existing association (even non-primary or email-disabled) still wins, as with INSERT IGNORE.
        $contact=(int)($offer['customer_contact_id']??0);$id=(int)$offer['id'];
        $query=$this->pdo->prepare('SELECT cc.*,selected.is_primary,selected.receive_email,selected.sort_order FROM (
            SELECT customer_contact_id,is_primary,receive_email,sort_order FROM offer_customer_contacts WHERE offer_id=?
            UNION ALL SELECT ?,1,1,10 WHERE ?>0 AND NOT EXISTS (
                SELECT 1 FROM offer_customer_contacts WHERE offer_id=? AND customer_contact_id=?
            )
        ) selected JOIN customer_contacts cc ON cc.id=selected.customer_contact_id AND cc.customer_id=?
        ORDER BY selected.is_primary DESC,selected.sort_order,cc.last_name,cc.first_name,cc.id');
        $query->execute([$id,$contact,$contact,$id,$contact,(int)$offer['customer_id']]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    private function assignedContacts(int $tenant,int $offer,string $role,bool $single): array
    {
        try{
            if(!DatabaseSchema::cachedTableExists($this->pdo,'offer_contact_assignments')||!DatabaseSchema::cachedTableExists($this->pdo,'wenzel_contacts'))return [];
            $pdfSelect='';
            if($single){
                $hasPdf=DatabaseSchema::hasColumn($this->pdo,'offer_contact_assignments','show_on_pdf');
                $hasOffer=DatabaseSchema::hasColumn($this->pdo,'offer_contact_assignments','show_on_offer');
                $expr=$hasPdf?($hasOffer?'COALESCE(oca.show_on_pdf,oca.show_on_offer,1)':'COALESCE(oca.show_on_pdf,1)'):($hasOffer?'COALESCE(oca.show_on_offer,1)':'1');
                $pdfSelect=','.$expr.' AS assignment_show_on_pdf';
            }
            // Authorize before LIMIT: a foreign first candidate must not hide a permitted assignment.
            $query=$this->pdo->prepare('SELECT wc.*,d.name AS department_name'.$pdfSelect.' FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id AND wc.is_active=1
                JOIN tenant_internal_contacts tc ON tc.contact_id=wc.id AND tc.tenant_id=?
                LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id
                WHERE oca.offer_id=? AND oca.assignment_role=? ORDER BY wc.sort_order,wc.name'.($single?' LIMIT 1':',wc.id'));
            $query->execute([$tenant,$offer,$role]);
            return \App\Services\OfferContactDepartmentService::contextualRows($this->pdo,$offer,$query->fetchAll(PDO::FETCH_ASSOC),$role);
        }catch(\Throwable){return [];}
    }

    /** Existing counters/template contract; this does not grant their linked actions. */
    private function supplement(int $actor,int $tenant,int $offer): array
    {
        $data=\App\Services\OfferDetailSupplementService::data($this->pdo,['id'=>$offer],$tenant);
        $data['tpls']=(new TenantOfferResources($this->pdo))->filter($tenant,'block_template',$data['tpls']);
        $permission=new OfferObjectPermission($this->pdo);
        if(!$permission->permits($actor,$tenant,$offer,'action.offers.documents.view'))$data['offerDocumentCount']=0;
        $data['offerPdfArchiveCount']=0;
        if($permission->permits($actor,$tenant,$offer,'action.offers.archives.view')){
            try{
                if(DatabaseSchema::cachedTableExists($this->pdo,'offer_documents')&&DatabaseSchema::hasColumn($this->pdo,'offer_documents','archive_event')){
                    // Preserve the legacy archive counter, including historical non-immutable records.
                    $query=$this->pdo->prepare('SELECT COUNT(*) FROM offer_documents WHERE offer_id=? AND document_type="pdf" AND archive_event IS NOT NULL');
                    $query->execute([$offer]);$data['offerPdfArchiveCount']=(int)$query->fetchColumn();
                }
            }catch(\Throwable){}
        }
        $data['offerPublicPdfAccessCount']=$permission->permits($actor,$tenant,$offer,'action.offers.download_log.view')
            ?\App\Services\OfferPublicDownloadService::count($this->pdo,$offer):0;
        return $data;
    }

    /** Saved positions only: no matrix recovery, repricing or completeness decision. */
    private function positions(int $tenant,int $offer): array
    {
        $items=$freightLines=$positionErrors=[];
        try{
            $query=$this->pdo->prepare('SELECT * FROM offer_items WHERE offer_id=? ORDER BY sort_order,id');
            $query->execute([$offer]);$items=$query->fetchAll(PDO::FETCH_ASSOC);
        }catch(\Throwable $error){$positionErrors[]='Positionen: '.$error->getMessage();}
        try{
            if(\App\Services\FreightMatrixCatalogService::tariffReady($this->pdo)){
                $query=$this->pdo->prepare('SELECT l.*,s.name tariff_name,s.country_code,z.zone_name,r.row_label,
                    s.id __source_tariff_id,z.tariff_set_id __zone_tariff_id,r.tariff_set_id __row_tariff_id,b.offer_id __block_offer_id
                    FROM offer_freight_tariff_lines l
                    LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id
                    LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id
                    LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id
                    LEFT JOIN offer_block_instances b ON b.id=l.block_instance_id
                    WHERE l.offer_id=? ORDER BY l.sort_order,l.id');
                $query->execute([$offer]);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
                $resources=new TenantOfferResources($this->pdo);$allowed=[];
                foreach($rows as &$row){
                    if($row['__block_offer_id']!==null&&(int)$row['__block_offer_id']!==$offer)throw new DomainException('Frachtposition verweist auf einen Baustein eines anderen Angebots.');
                    foreach(['__source_tariff_id','__zone_tariff_id','__row_tariff_id'] as $key){
                        $source=(int)($row[$key]??0);
                        if($source>0){
                            if(!isset($allowed[$source])){$resources->require($tenant,'tariff',$source);$allowed[$source]=true;}
                            if($key!=='__source_tariff_id'&&(int)($row['tariff_set_id']??0)>0&&$source!==(int)$row['tariff_set_id'])throw new DomainException('Zone oder Preiszeile gehört nicht zum gespeicherten Tarifbezug.');
                        }
                    }
                    unset($row['__source_tariff_id'],$row['__zone_tariff_id'],$row['__row_tariff_id'],$row['__block_offer_id']);
                }
                unset($row);
                // Publish the complete validated section only; never leak a partial foreign row.
                $freightLines=$rows;
            }
        }catch(\Throwable $error){$positionErrors[]='Frachtpositionen: '.$error->getMessage();}
        return compact('items','freightLines','positionErrors');
    }

    /** Existing block projection and numbering with explicitly authorized rules, without maintenance. */
    private function blocks(int $tenant,int $offer): array
    {
        $blockInstances=$blockErrors=[];
        $blocksReady=\App\Services\OfferBlockReadinessService::blocks($this->pdo);
        $blockEditorReady=\App\Services\OfferBlockReadinessService::editor($this->pdo);
        $blockTemplatesReady=\App\Services\OfferBlockReadinessService::templates($this->pdo);
        if($blocksReady){
            try{
                if($blockEditorReady){$sql='SELECT obi.*,ob.name library_name,ob.code library_code,ob.block_type,ob.config_json,ob.default_data_json library_default_data_json,ob.default_content library_default_content,ob.is_required,ob.structure_area_key library_structure_area_key,ob.group_code library_group_code,COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,"")) group_code,COALESCE(NULLIF(ob.group_code,""),NULLIF(obi.group_code,"")) resolved_group_code';}
                else{$sql='SELECT obi.*,ob.name library_name,ob.code library_code,ob.block_type,ob.config_json,ob.default_data_json library_default_data_json,ob.default_content library_default_content,ob.is_required,"Baustein" group_code,"" display_number,ob.sort_order document_sort_order,"open" edit_status';}
                $sql.=',ob.id __library_id FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=? AND obi.is_enabled=1 ORDER BY '.($blockEditorReady?'obi.document_sort_order,':'').'obi.sort_order,obi.id';
                $query=$this->pdo->prepare($sql);$query->execute([$offer]);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
                if($rows){
                    $resources=new TenantOfferResources($this->pdo);$allowed=[];
                    foreach($rows as &$row){$source=(int)($row['__library_id']??0);if($source>0&&!isset($allowed[$source])){$resources->require($tenant,'block',$source);$allowed[$source]=true;}unset($row['__library_id']);}unset($row);
                    $rules=(new TenantOfferStructureRules($this->pdo))->capture($tenant);
                    $layout=new \App\Services\OfferStructureLayout($rules);
                    foreach($rows as $row){$area=$layout->area($row);$parent=$layout->parentAreaForChild($area);if(!isset($rules[$area])||($parent!==''&&!isset($rules[$parent])))throw new DomainException('Strukturregel für diesen Angebotsbereich ist nicht freigegeben.');}
                    $blockInstances=\App\Services\OfferBlockOrderingService::prepareInstances($rows,$layout);
                }
            }catch(\Throwable $error){$blockErrors[]='Bausteine im Angebot: '.$error->getMessage();}
        }
        return compact('blockInstances','blockErrors','blocksReady','blockEditorReady','blockTemplatesReady');
    }

    private function versions(int $actor,int $tenant,array $offer): array
    {
        $columns=DatabaseSchema::cachedColumns($this->pdo,'offers');
        if(!isset($columns['version_root_id'],$columns['version_number']))return [];
        $root=(int)($offer['version_root_id']??0)?: (int)$offer['id'];
        if($root!==(int)$offer['id']){
            $query=$this->pdo->prepare('SELECT id FROM offers WHERE id=? AND tenant_id=?');
            $query->execute([$root,$tenant]);
            if(!$query->fetchColumn())throw new DomainException('Versionsbezug überschreitet die Mandantengrenze.');
        }
        $filter=OfferReadFilter::forUser($actor,$tenant);
        $query=$this->pdo->prepare('SELECT o.id,o.offer_number,o.title,o.offer_date,o.version_number FROM offers o WHERE '
            .implode(' AND ',$filter['where'])
            .' AND (o.id=:root OR o.version_root_id=:family) AND o.id<>:current AND o.hidden_at IS NULL ORDER BY o.version_number DESC,o.id DESC');
        $query->execute($filter['params']+[':root'=>$root,':family'=>$root,':current'=>(int)$offer['id']]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}
