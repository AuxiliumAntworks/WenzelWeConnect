<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
final class OfferShowDataService
{
    public function offer(PDO $pdo,int $id): array
    {
        OfferCompanyService::ensureSchema($pdo);
        $ownerSelect=\App\Core\DatabaseSchema::hasColumn($pdo, 'offers','created_by')?',owner.name owner_name,owner.email owner_email':',NULL owner_name,NULL owner_email';
        $ownerJoin=\App\Core\DatabaseSchema::hasColumn($pdo, 'offers','created_by')?' LEFT JOIN users owner ON owner.id=o.created_by':'';
        $deliverySelect=\App\Core\DatabaseSchema::hasColumn($pdo,'customers',CustomerOfferDeliveryPreference::FIELD)?',c.preferred_offer_delivery customer_preferred_offer_delivery':',NULL customer_preferred_offer_delivery';
        $stmt=$pdo->prepare('SELECT o.*,oc.name offer_company_name,oc.number_prefix offer_company_prefix,c.name customer_name,c.main_customer_number,c.street,c.zip,c.city,c.country_code,c.email customer_email,c.phone customer_phone,cc.salutation contact_salutation,cc.first_name contact_first_name,cc.last_name contact_last_name,cc.title contact_title,cc.position contact_position,cc.department contact_department,cc.email contact_email,cc.phone contact_phone,cc.mobile contact_mobile'.$ownerSelect.$deliverySelect.' FROM offers o LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id'.$ownerJoin.' WHERE o.id=:id');$stmt->execute([':id'=>$id]);$offer=$stmt->fetch();if(!$offer)throw new RuntimeException('Angebot nicht gefunden.');$offer=\App\Services\CustomerAddressService::applyOfferRecipient($pdo,$offer);
        $defaults=['email'=>'','phone'=>'','customer_email'=>'','customer_phone'=>'','contact_email'=>'','contact_phone'=>'','contact_mobile'=>'','contact_position'=>'','contact_department'=>'','hidden_at'=>'','hidden_by'=>'','hidden_reason'=>''];$offer=array_replace($defaults,$offer);$offer['email']=trim((string)$offer['email'])?:$offer['customer_email'];$offer['phone']=trim((string)$offer['phone'])?:$offer['customer_phone'];foreach(['title','project_name','customer_name'] as $field)$offer[$field]=\App\Views\TextDisplay::decode((string)($offer[$field]??''));$offer['validity_revocation_text']=OfferValidityRevocation::text($pdo,$offer);return $offer;
    }

    public function comments(PDO $pdo, int $offerId): array
    {
        $leads = OfferCommentService::forOffer($pdo, $offerId);
        $notes = OfferNoteService::forOffer($pdo, $offerId, 12);
        foreach ($leads as &$lead) {
            // The existing lead status catalog remains the source of display labels.
            $lead['status_label'] = \App\Services\LeadCatalogService::statusLabel($pdo, (string)($lead['status_code'] ?? 'open'));
        }
        unset($lead);
        return ['notes' => $notes, 'leads' => $leads, 'count' => count($notes) + count($leads)];
    }

    public function sections(PDO $pdo,int $id): array
    {
        $items=$blocks=$available=$freight=[];$check=['required'=>[],'warnings'=>[],'ready'=>false,'missing_count'=>0];$errors=[];
        try{$stmt=$pdo->prepare('SELECT * FROM offer_items WHERE offer_id=:id ORDER BY sort_order,id');$stmt->execute([':id'=>$id]);$items=$stmt->fetchAll();}catch(Throwable $e){$errors[]='Positionen: '.$e->getMessage();}
        if(\App\Services\OfferBlockReadinessService::blocks($pdo)){
            try{$check=\App\Services\OfferValidationService::checklist($id);}catch(Throwable $e){$errors[]='Angebotsprüfung: '.$e->getMessage();}
            try{if(\App\Services\OfferBlockReadinessService::editor($pdo)){$sql='SELECT obi.*,ob.name library_name,ob.code library_code,ob.block_type,ob.config_json,ob.default_data_json library_default_data_json,ob.default_content library_default_content,ob.is_required,ob.structure_area_key library_structure_area_key,ob.group_code library_group_code,COALESCE(NULLIF(obi.group_code,""),NULLIF(ob.group_code,"")) group_code,COALESCE(NULLIF(ob.group_code,""),NULLIF(obi.group_code,"")) resolved_group_code FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:id AND obi.is_enabled=1 ORDER BY obi.document_sort_order,obi.sort_order,obi.id';}else{$sql='SELECT obi.*,ob.name library_name,ob.code library_code,ob.block_type,ob.config_json,ob.default_data_json library_default_data_json,ob.default_content library_default_content,ob.is_required,"Baustein" group_code,"" display_number,ob.sort_order document_sort_order,"open" edit_status FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:id AND obi.is_enabled=1 ORDER BY obi.sort_order,obi.id';}$stmt=$pdo->prepare($sql);$stmt->execute([':id'=>$id]);$blocks=\App\Services\OfferBlockOrderingService::prepareInstances($stmt->fetchAll());}catch(Throwable $e){$errors[]='Bausteine im Angebot: '.$e->getMessage();}
            try{$sectorReady=\App\Core\DatabaseSchema::hasColumn($pdo,'offer_blocks','sector_code')&&\App\Core\DatabaseSchema::tableExists($pdo,'offer_block_sectors');$sectorSelect=$sectorReady?',b.sector_code,s.name sector_name':',"general" sector_code,"Allgemein" sector_name';$sectorJoin=$sectorReady?' LEFT JOIN offer_block_sectors s ON s.code=b.sector_code':'';$sectorOrder=$sectorReady?'COALESCE(s.sort_order,10),':'';$structureSelect=\App\Core\DatabaseSchema::hasColumn($pdo,'offer_blocks','structure_area_key')?'b.structure_area_key,':'';$available=$pdo->query('SELECT b.id,b.name,b.code,b.description,b.block_type,b.config_json picker_config_json,'.$structureSelect.'b.group_code,b.default_display_number,b.default_title,b.sort_order,c.name category_name,g.name group_name'.$sectorSelect.' FROM offer_blocks b JOIN offer_block_categories c ON c.id=b.category_id LEFT JOIN offer_block_groups g ON g.code=b.group_code'.$sectorJoin.' WHERE b.is_active=1 AND b.code<>"custom.text.kontaktdaten" AND COALESCE(b.group_code,"")<>"corporate_contact" ORDER BY '.$sectorOrder.'b.group_code,b.sort_order,b.name')->fetchAll();$available=\App\Services\OfferBlockOrderingService::sortTemplates($available);}catch(Throwable $e){$errors[]='Bausteinbibliothek: '.$e->getMessage();}
        }
        try{if(\App\Services\FreightMatrixCatalogService::tariffReady()){$stmt=$pdo->prepare('SELECT l.*,s.name tariff_name,s.country_code,z.zone_name,r.row_label FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:id ORDER BY l.sort_order,l.id');$stmt->execute([':id'=>$id]);$freight=$stmt->fetchAll();}}catch(Throwable $e){$errors[]='Frachtpositionen: '.$e->getMessage();}
        $available = OfferServiceSections::catalogForOffer($available, OfferServiceSections::forOffer($pdo, $id));
        $availableSectors = OfferBlockSectorService::forBlocks($pdo, $available);
        foreach ($available as &$availableBlock) { $availableBlock['picker_sector_label'] = $availableSectors[(int)$availableBlock['id']]['picker_label']; }
        unset($availableBlock);
        return ['items'=>$items,'blockInstances'=>$blocks,'availableBlocks'=>$available,'freightLines'=>$freight,'check'=>$check,'sectionErrors'=>$errors];
    }
}
