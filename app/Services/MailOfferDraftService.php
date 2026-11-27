<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class MailOfferDraftService
{
    /** @param int|null $tenant tenant offer mode (D6): tenant validity/currency defaults; matched customer only if usable there. */
    public static function defaults(PDO $pdo,array $review,?int $tenant=null): array
    {
        $customer=(int)$review['mail']['match']['customer_id'];$contact=(int)$review['mail']['match']['contact_id'];
        if($tenant!==null){
            $numbering=(new \App\Tenancy\TenantOfferNumberingSettings($pdo))->defaults($tenant);
            try{if($customer>0)(new \App\Tenancy\TenantOfferAccess($pdo))->customer($tenant,$customer);}catch(\DomainException){$customer=0;$contact=0;}
        }
        return ['offer_number'=>'','customer_id'=>$customer,'customer_contact_id'=>$contact,
            'customer_address_id'=>0,'template_id'=>0,'title'=>$review['analysis']['title']?:$review['mail']['subject'],'project_name'=>'','status'=>'draft',
            'offer_date'=>date('Y-m-d'),'valid_until'=>date('Y-m-d',strtotime('+'.(int)($tenant!==null?$numbering['default_validity_days']:OfferSettingStore::get($pdo,'default_validity_days','14')).' days')),
            'currency'=>$tenant!==null?$numbering['default_currency']:OfferSettingStore::get($pdo,'default_currency','EUR'),'customer_note'=>'',
            'internal_note'=>'','ai_assistant_note'=>MailOfferDataService::note($review)."\n\nUrsprungsmail\nVon: ".$review['mail']['sender']['email']."\nBetreff: ".$review['mail']['subject']."\n\n".$review['mail']['text'],
            'load_securing_mode'=>'customer','load_securing_requirements'=>'','show_load_securing'=>0,
            'customer_reminder_days'=>OfferReminderSettingsService::customerDays($pdo),'sales_reminder_days'=>OfferReminderSettingsService::salesDays($pdo)];
    }
    public static function prepareSchema(PDO $pdo): void
    {
        OfferApprovalSchemaService::ensure($pdo);OfferContactSchemaService::ensureCustomerDefaults($pdo);
        OfferCustomerContactService::ensureSchema($pdo);OfferEditSchemaService::ensure($pdo);OfferCompanyService::ensureSchema($pdo);LoadSecuringService::ensureSchema($pdo);OfferContactPdfService::ensureSchema($pdo);
    }
    /**
     * @param array{actor:int,tenant:int}|null $tenant Paket C-II-d d4 (decision D6, 25.11.2026): tenant offer mode. The new offer
     *        belongs to the working tenant (TenantOfferWriter: create right, customer, company, internal contacts, audit);
     *        operation and AI analysis stay unchanged. Null: previous path.
     */
    public function create(PDO $pdo,array $review,array $input,int $actor,?array $tenant=null): int
    {
        if($tenant===null)\App\Tenancy\LegacyOfferAccess::requireLegacy();
        if(empty($review['prepared'])||empty($review['block_template_id']))throw new \InvalidArgumentException('Bitte die Mailanalyse zuerst prüfen.');
        if($pdo->inTransaction())throw new \LogicException('Mail draft owns transaction');
        if(isset($input['booking_fallback_present']) && !\App\Core\DatabaseSchema::hasColumn($pdo,'offers','booking_fallback_text')){
            throw new \RuntimeException('Bitte zuerst das aktuelle Angebotsschema installieren. Die Beauftragungsnotiz fehlt; der Entwurf wurde nicht angelegt.');
        }
        $template=MailOfferTemplateService::selected($pdo,$review,$tenant===null?null:(int)$tenant['tenant']);
        $blocks=OfferBlockTemplateService::withMandatoryBlocks($pdo,$template['blocks']);
        if(array_diff(OfferBlockTemplateService::mandatoryCodes(),array_column($blocks,'code')))throw new \InvalidArgumentException('Ein verbindlicher Pflichtbaustein ist nicht aktiv verfügbar. Bitte die Angebotsvorlagenverwaltung prüfen.');
        foreach($blocks as $block)if(!empty($block['deleted_at']))throw new \InvalidArgumentException('Ein Pflichtbaustein der Vorlage ist gelöscht. Bitte die Vorlage prüfen.');
        $company=OfferCompanyService::find($pdo,(int)($input['offer_company_id']??0),true);
        if(!$company)throw new OfferFormValidationException('offer_company_invalid');
        OfferCompanyService::assertServiceScopeAllowsRows((string)$company['service_scope'],$blocks,$pdo);
        // offer.template_id refers to a different, legacy document catalogue.
        $input['template_id']=0;
        if(!array_key_exists('ai_assistant_note',$input))throw new \InvalidArgumentException('Bitte das Formular erneut öffnen. Das Feld für die KI-Auswertung fehlt.');
        $aiNote=OfferAiNoteService::fromPost($pdo,$input);
        $input['ai_assistant_note']=$aiNote."\n\nAngebotsvorlage: ".$template['name']." (#".$template['id'].")";
        $input['status']='draft';
        $units=LoadEquipmentCatalogService::labels($pdo);
        if($tenant!==null){
            $request=(string)($review['tenant_request']??'');
            if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Bitte die Mailauswertung neu öffnen.');
            return (new \App\Tenancy\TenantOfferWriter($pdo))->save($actor,$tenant['tenant'],0,'',$request,$input,SalesAssignmentPolicy::canManage(),
                function(int $id) use($pdo,$review,$blocks,$units,$actor): void { $this->blocks($pdo,$review,$blocks,$units,$id,$actor); });
        }
        $pdo->beginTransaction();
        try{
            $saved=(new OfferFormSaveService())->save($pdo,0,[],$input,$actor);
            $id=(int)$saved['id'];
            $this->blocks($pdo,$review,$blocks,$units,$id,$actor);
            (new OfferContactAssignmentService())->save($pdo,$id,(int)$saved['customer_id'],$saved,$input,SalesAssignmentPolicy::canManage());
            if(!$pdo->inTransaction())throw new \LogicException('Unexpected implicit commit');
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    /** Template blocks of the confirmed mail analysis, inside the caller's transaction (unchanged from the previous path). */
    private function blocks(PDO $pdo,array $review,array $blocks,array $units,int $id,int $actor): void
    {
        $sort=10;
        foreach(OfferBlockOrderingService::sortTemplates(array_values($blocks)) as $block){
            $data=OfferBlockDataService::defaultData($block);
            if((in_array((int)$block['id'],$review['selected'],true)||(OfferBlockEditorRegistry::kind($block)==='freight_spot'&&!empty($review['analysis']['relations'])))&&!in_array(OfferBlockEditorRegistry::kind($block),['contact_group','contact_placeholder','logistics_group'],true)){
                $data['default_edit_status']='open';
                $data['mail_offer_analysis']=['summary'=>MailOfferDataService::note($review),'source_message_id'=>$review['mail']['message_id']];
                if(OfferBlockEditorRegistry::kind($block)==='freight_spot'){
                    $data['spot_rows']=MailOfferDataService::spotRows($review,$units);
                    $data['spot_service_date_from']=$review['analysis']['loading_date_from'];$data['spot_service_date_to']=$review['analysis']['loading_date_to'];
                }
                $block['default_data_json']=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            }
            OfferBlockInstanceService::create($pdo,$block,$id,$sort,$actor);$sort+=10;
        }
        OfferContactBlockService::applyTemplateSelection($pdo,$id,$blocks);
    }
}
