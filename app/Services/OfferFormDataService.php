<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferFormDataService
{
    public function load(PDO $pdo,int $offerId,array &$offer,bool $canManageSales = false,?int $tenantId=null): array
    {
        if(\App\Core\DatabaseSchema::hasColumn($pdo,'offers','ai_assistant_note'))$offer['ai_assistant_note']??='';
        OfferCompanyService::ensureSchema($pdo);
        // Decision E1 (09.11.2026): on the previous path companies of another tenant are neither listed nor preselected.
        $offerCompanies=$tenantId===null?OfferCompanyService::legacyPathAll($pdo,true):OfferCompanyService::all($pdo,true);
        if((int)($offer['offer_company_id']??0)<=0){
            $offer['offer_company_id']=$offerId>0
                ? OfferCompanyService::defaultId($pdo)
                : OfferCompanyService::defaultIdForUser($pdo, (int)(\current_user_id() ?: 0));
            if($tenantId===null&&$offerCompanies&&!in_array((int)$offer['offer_company_id'],array_map('intval',array_column($offerCompanies,'id')),true))$offer['offer_company_id']=(int)$offerCompanies[0]['id'];
        }
        $selectedOfferCompanyId=(int)($offer['offer_company_id']??0);
        if($selectedOfferCompanyId>0&&!array_filter($offerCompanies,static fn(array $company):bool=>(int)$company['id']===$selectedOfferCompanyId)){
            $inactiveCompany=OfferCompanyService::find($pdo,$selectedOfferCompanyId);if($inactiveCompany)$offerCompanies[]=$inactiveCompany;
        }
        foreach ($offerCompanies as &$company) { $company['number_preview'] = OfferNumberService::preview($pdo, '', null, null, (string)$company['number_prefix']); }
        unset($company);
        $columns=['id','name'];foreach(['main_customer_number','internal_note','city','zip','street','country_code','default_processor_contact_id','default_sales_contact_id'] as $column)if(\App\Core\DatabaseSchema::hasColumn($pdo, 'customers',$column))$columns[]=$column;
        $customers=[];$contacts=[];$selectedCustomerId=(int)($offer['customer_id']??0);$selectedContact=null;
        if($selectedCustomerId>0){$stmt=$pdo->prepare('SELECT '.implode(', ',$columns).' FROM customers WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$selectedCustomerId]);if($row=$stmt->fetch())$customers[]=$row;}
        $selectedContactId=(int)($offer['customer_contact_id']??0);if($selectedContactId>0){$stmt=$pdo->prepare('SELECT cc.*,c.name customer_name FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');$stmt->execute([':id'=>$selectedContactId]);$selectedContact=$stmt->fetch()?:null;if($selectedContact){$contacts[]=$selectedContact;if($selectedCustomerId<=0){$selectedCustomerId=(int)$selectedContact['customer_id'];$offer['customer_id']=$selectedCustomerId;$stmt=$pdo->prepare('SELECT '.implode(', ',$columns).' FROM customers WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$selectedCustomerId]);$customer=$stmt->fetch();if($customer)$customers=[$customer];}}}
        $offerContacts=$offerId>0?\App\Services\OfferCustomerContactService::forOffer($pdo,$offerId):[];if($offerContacts){$contacts=[];foreach($offerContacts as $contact){$contacts[]=$contact;if(!empty($contact['is_primary']))$selectedContact=$contact;}}
        $branches=\App\Services\CustomerAddressService::branches($pdo,$selectedCustomerId);if($offerId<=0&&(int)($offer['customer_address_id']??0)<=0&&!empty($selectedContact['customer_address_id']))$offer['customer_address_id']=(int)$selectedContact['customer_address_id'];
        // Previous path: templates of another tenant stay hidden (LegacyOfferResourceFilter); tenant mode filters below.
        $templates=$pdo->query('SELECT t.id,t.name FROM offer_templates t WHERE t.is_active=1'.($tenantId===null?\App\Tenancy\LegacyOfferResourceFilter::condition($pdo,'template','t'):'').' ORDER BY t.is_default DESC,t.name')->fetchAll();
        // Nutzerauftrag 26.11.2026: Vorbelegung je Benutzer und Mandant nur bei der Neuanlage.
        $userOfferDefaults=$offerId?null:UserOfferDefaultsService::forNewOffer($pdo,(int)\current_user_id(),$tenantId);
        [$roles,$assigned,$pdf]=$this->internalContacts($pdo,$offerId,$offer,$canManageSales,$tenantId,$userOfferDefaults);
        $offerContactDepartments=OfferContactDepartmentService::form($pdo,$offerId,$roles,$tenantId===null);
        $dispatcherDepartments=$offerContactDepartments['selected']['dispatcher']??[];
        $derivedAreaLeadContexts=$offerId>0&&!\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)
            ? \App\Services\OfferContactAreaService::leadContextsForDispatchers($pdo, (array)($assigned['dispatcher']??[]), $dispatcherDepartments) : [];
        $derivedOrderMailContexts=\App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo, (array)($assigned['dispatcher']??[]), false, $dispatcherDepartments);
        $ownerUsers=$this->ownerUsers($pdo,$offerId,$offer);
        if($tenantId!==null){
            $resource=new \App\Tenancy\TenantOfferResources($pdo);
            $offerCompanies=$resource->filter($tenantId,'company',$offerCompanies);
            $templates=$resource->filter($tenantId,'template',$templates);
            $customers=(new \App\Tenancy\TenantCustomerRelation($pdo))->overlayMany($customers,$tenantId);
            // Nutzerentscheidung W13 (26.11.2026): Besitzer-Auswahl wie im bisherigen Weg (Superadmin, nur aktive Mitglieder des
            // Angebotsmandanten über OfferOwnerCandidates).
            // Department-derived recipients need separate explicit ownership before display.
            $derivedAreaLeadContexts=[];$derivedOrderMailContexts=[];
            $range=$pdo->prepare("SELECT prefix,format,next_value FROM tenant_number_ranges WHERE tenant_id=? AND kind='offers'");$range->execute([$tenantId]);$range=$range->fetch();
            if(!$range)throw new \DomainException('Angebotsnummernkreis des Mandanten fehlt.');
            $numberDate=AnnualNumberSequence::date();
            if(!$offerId)$range['next_value']=AnnualNumberSequence::next($pdo,$tenantId,'offers',(int)$range['next_value'],$numberDate);
            foreach($offerCompanies as &$company)$company['number_preview']=$offerId?$offer['offer_number']:\App\Tenancy\TenantNumberService::preview($range['prefix'],$range['format'],(int)$range['next_value'],$numberDate);unset($company);
            if(!$offerId)$offer['offer_number']=\App\Tenancy\TenantNumberService::preview($range['prefix'],$range['format'],(int)$range['next_value'],$numberDate);
        }
        // Fixed tenant assignment (09.11.2026): a new offer uses the only permitted company; the form then omits the choice.
        if($offerId<=0&&count($offerCompanies)===1)$offer['offer_company_id']=(int)$offerCompanies[0]['id'];
        $creationTemplateChoices=OfferCreationTemplateCatalog::enabled($pdo)?OfferCreationTemplateCatalog::choices($pdo,$tenantId,$offerId?(int)($offer['template_id']??0):0):null;
        if($creationTemplateChoices!==null)UserViewPreferenceService::applyOfferDefault($pdo,(int)(\current_user_id()?:0),$offerId,(string)($_SERVER['REQUEST_METHOD']??'GET'),$offer,$creationTemplateChoices);
        $contactDefaults=OfferContactPdfDefaults::form($pdo,$offerId,$offer,$derivedOrderMailContexts);
        if($userOfferDefaults!==null)$contactDefaults=OfferContactPdfDefaults::withUserDefaults($contactDefaults,$userOfferDefaults['pdf_roles']);
        $contactTemplateDefaults=[];
        foreach ($creationTemplateChoices ?? $templates as $choice) $contactTemplateDefaults[(int)$choice['id']]=OfferContactPdfDefaults::forTemplate($pdo,(int)$choice['id']);
        $salesOrderMailDefaults=[];
        foreach ($creationTemplateChoices ?? $templates as $choice) $salesOrderMailDefaults[(int)$choice['id']]=OfferSalesOrderMailService::defaultSelected($pdo,(int)$choice['id']);
        $dailyOrderMail=$tenantId===null ? OfferDailyOrderMailService::form($pdo,$offerId,$offer,$creationTemplateChoices??$templates) : [];
        // The daily switch controls suppression; normal automatic choices remain available when off.
        if (!empty($dailyOrderMail['visible'])) $contactDefaults['hiddenOrderMails']=OfferOrderMailPdfService::stored($pdo,$offerId);
        // Nutzerauftrag 10.11.2026: Übersteuerung nur nach Migration 495; Hinweis zeigt den gespeicherten Unternehmensstandard.
        $offerPaymentOverrideEnabled=OfferPaymentTermsService::overrideAvailable($pdo);$offerPaymentStandard='';
        if($offerPaymentOverrideEnabled&&$offerId>0){
            try{$standard=OfferPaymentTermsService::snapshot($pdo,$offerId,true);$offerPaymentStandard=(string)$standard['payment_terms_text'].((string)$standard['invoice_cycle_text']!==''?' · Fakturenlauf: '.$standard['invoice_cycle_text']:'');}
            catch(\Throwable $e){error_log('Offer payment standard hint failed: '.$e->getMessage());}
        }
        // Nutzerauftrag 25.11.2026: Zusatztext je Angebot (Migration 549); Hinweis zeigt den Text des Angebotsmandanten.
        $offerPaymentNoteEnabled=$offerPaymentOverrideEnabled&&OfferPaymentNoteOverride::available($pdo);$offerPaymentNoteStandard='';
        if($offerPaymentNoteEnabled){
            try{$defaults=new \App\Tenancy\TenantCustomerDefaults($pdo);$noteTenant=(int)($offer['tenant_id']??0)?:($tenantId??\App\Tenancy\TenantLegacyOwner::id($pdo));
                $offerPaymentNoteEnabled=$defaults->noteReady();if($offerPaymentNoteEnabled&&$noteTenant>0)$offerPaymentNoteStandard=$defaults->load($noteTenant)[\App\Tenancy\TenantCustomerDefaults::NOTE_KEY];}
            catch(\Throwable $e){$offerPaymentNoteEnabled=false;error_log('Offer payment note hint failed: '.$e->getMessage());}
        }
        return $contactDefaults + ['offerPaymentOverrideEnabled'=>$offerPaymentOverrideEnabled,'offerPaymentStandard'=>$offerPaymentStandard,'offerPaymentNoteEnabled'=>$offerPaymentNoteEnabled,'offerPaymentNoteStandard'=>$offerPaymentNoteStandard,'offerContactOptional'=>\App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,$tenantId),'contactFunctionPdf'=>$userOfferDefaults['function_display']??OfferContactFunctionPdfService::forOffer($pdo,$offerId),'dailyOrderMail'=>$dailyOrderMail,'contactTemplateDefaults'=>$contactTemplateDefaults,'salesOrderMailDefaults'=>$salesOrderMailDefaults,'validFromEnabled'=>\App\Core\DatabaseSchema::hasColumn($pdo,'offers','valid_from'),'validityRevocationEnabled'=>OfferValidityRevocation::offerReady($pdo)&&OfferValidityRevocation::companyReady($pdo),'creationTemplateChoices'=>$creationTemplateChoices,'orderMailPdfEnabled'=>$tenantId===null,'salesOrderMailChoices'=>$tenantId===null?OfferSalesOrderMailService::forForm($pdo,$offerId,$offer):[],'offerContactDepartments'=>$offerContactDepartments,'bookingFallbackText' =>OfferBookingFallbackService::text($pdo,$offerId),'canManageSales'=>$canManageSales,'customers'=>$customers,'contacts'=>$contacts,'branchAddresses'=>$branches,'addressScheduleHints'=>OfferAddressScheduleService::hints($pdo,$selectedCustomerId,$branches),'templates'=>$templates,'offerCompanies'=>$offerCompanies,'ownerUsers'=>$ownerUsers,'ownerTenantName'=>$ownerUsers?OfferOwnerCandidates::tenantName($pdo,$offer):'','wenzelOfferContactRoles'=>$roles,'assignedWenzelContacts'=>$assigned,'assignedWenzelPdf'=>$pdf,'derivedAreaLeadContexts'=>$derivedAreaLeadContexts,'derivedOrderMailContexts'=>$derivedOrderMailContexts];
    }

    private function ownerUsers(PDO $pdo,int $offerId,array $offer): array
    {
        if($offerId<=0||!\current_user_is_superadmin()||!\App\Core\DatabaseSchema::cachedTableExists($pdo,'users')||!\App\Core\DatabaseSchema::hasColumn($pdo, 'offers','created_by'))return [];
        // Nutzerauftrag 10.11.2026: only active members of the offer tenant (plus the unchanged current owner).
        return OfferOwnerCandidates::forOffer($pdo,$offer);
    }

    private function internalContacts(PDO $pdo,int $offerId,array $offer,bool $canManageSales,?int $tenantId=null,?array $userOfferDefaults=null): array
    {
        $hasDepartments=\App\Core\DatabaseSchema::cachedTableExists($pdo,'wenzel_contact_departments');$hasAreas=\App\Core\DatabaseSchema::cachedTableExists($pdo,'wenzel_contact_areas');$hasRoles=\App\Core\DatabaseSchema::cachedTableExists($pdo,'wenzel_contact_roles');$hasDepartmentId=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','department_id');$hasAreaId=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','area_id');$hasRoleId=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','role_id');$hasProcessor=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','is_processor');$hasSales=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','is_sales');$hasSort=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','sort_order');
        $select=['wc.*'];$joins=[];if($hasDepartments&&$hasDepartmentId){$select[]='d.name department_name';$select[]='d.sort_order department_sort_order';$joins[]='LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id';}else{$select[]='NULL department_name';$select[]='999 department_sort_order';}if($hasAreas&&$hasAreaId){$select[]='ca.name area_name';$select[]='ca.sort_order area_sort_order';$joins[]='LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id';}else{$select[]='NULL area_name';$select[]='999 area_sort_order';}if($hasRoles&&$hasRoleId){$select[]='cr.name contact_role_name';$select[]='cr.code contact_role_code';$joins[]='LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id';}else{$select[]='NULL contact_role_name';$select[]='NULL contact_role_code';}
        $base='SELECT '.implode(', ',$select).' FROM wenzel_contacts wc '.implode(' ',$joins).' WHERE wc.is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($pdo,$tenantId);$order=' ORDER BY area_sort_order,department_sort_order'.($hasSort?',wc.sort_order':'').',wc.name';$processor=[];$sales=[];
        try{$conditions=[];if($hasProcessor)$conditions[]='wc.is_processor=1';if($hasRoles&&$hasRoleId)$conditions[]='cr.code="processor"';if($conditions)$processor=$pdo->query($base.' AND ('.implode(' OR ',$conditions).')'.$order)->fetchAll();$conditions=[];if($hasSales)$conditions[]='wc.is_sales=1';if($hasRoles&&$hasRoleId)$conditions[]='cr.code="sales"';if($conditions)$sales=$pdo->query($base.' AND ('.implode(' OR ',$conditions).')'.$order)->fetchAll();}catch(Throwable $e){error_log('Offer form contact load failed: '.$e->getMessage());}
        $roles=['processor'=>['label'=>'Innendienst','contacts'=>$processor,'required'=>true],'sales'=>['label'=>'Kundenbetreuer','contacts'=>$sales,'required'=>false],'dispatcher'=>['label'=>'Disponenten','contacts'=>\App\Services\OfferContactRoleService::safeOptions($pdo, 'dispatcher',$tenantId),'required'=>false,'multiple'=>true]];
        if(\App\Services\OfferContactRoleService::warehouseReady($pdo))$roles['warehouse']=['label'=>'Lagerverwaltung','contacts'=>\App\Services\OfferContactRoleService::safeOptions($pdo, 'warehouse',$tenantId),'required'=>false,'multiple'=>true];
        $assigned=['processor'=>[],'sales'=>[],'dispatcher'=>[],'area_lead'=>[],'mailbox'=>[],'warehouse'=>[]];$pdf=['processor'=>$offerId?1:0,'sales'=>$offerId?1:0,'dispatcher'=>$offerId?1:0,'area_lead'=>$offerId?1:0,'warehouse'=>$offerId?1:0,'mailbox'=>$offerId?1:0];
        if($offerId&&\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_contact_assignments')){$columns=['assignment_role','contact_id'];if(\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments','show_on_offer'))$columns[]='show_on_offer';if(\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments','show_on_pdf'))$columns[]='show_on_pdf';$stmt=$pdo->prepare('SELECT '.implode(', ',$columns).' FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role IN ("processor","sales","dispatcher","area_lead","mailbox","warehouse")');$stmt->execute([':id'=>$offerId]);foreach($stmt->fetchAll() as $row){$role=(string)$row['assignment_role'];if(!array_key_exists($role,$assigned))continue;$assigned[$role][]=(int)$row['contact_id'];$pdf[$role]=(int)($row['show_on_pdf']??$row['show_on_offer']??$pdf[$role]);}}
        // Gespeicherte Benutzervorbelegung ersetzt die automatische Ersteller-Vorbelegung (Nutzerentscheidung 26.11.2026).
        if($tenantId===null && $userOfferDefaults===null && !$assigned['processor']){try{$author=$offerId?\App\Services\OfferContactAssignmentService::ensureAuthorProcessor($offerId, \current_user_id()):null;$contactId=(int)($author['id']??0);if($contactId<=0&&!$offerId)$contactId=\App\Services\OfferContactDefaultService::userProcessorId($pdo, \current_user_id());if($contactId>0&&\App\Services\OfferContactRoleService::isValid($pdo, $contactId, 'processor')){$assigned['processor'][]=$contactId;$pdf['processor']=(int)UserNotificationPreferenceService::pdfVisible($pdo,$contactId);}}catch(Throwable){}}
        if($tenantId===null && !$assigned['sales']){$customerDefault=\App\Services\OfferContactDefaultService::salesContact($pdo, $offer);$currentSalesId=$userOfferDefaults===null&&$canManageSales&&$offerId<=0?\App\Services\OfferContactDefaultService::userSalesId($pdo, \current_user_id()):0;$default=$customerDefault?:($currentSalesId>0?['id'=>$currentSalesId]:null);if($default&&(int)($default['id']??0)>0){$assigned['sales'][]=(int)$default['id'];$pdf['sales']=(int)UserNotificationPreferenceService::pdfVisible($pdo,(int)$default['id']);}}
        if($tenantId!==null){
            $relations=new \App\Tenancy\TenantCustomerRelation($pdo);
            $defaults=$relations->row($tenantId,(int)($offer['customer_id']??0))??[];
            foreach($roles as $role=>&$definition){
                $definition['contacts']=$relations->contactOptions($tenantId,$role);
                $allowed=array_column($definition['contacts'],'id');
                $assigned[$role]=array_values(array_intersect($assigned[$role],$allowed));
                $default=(int)($defaults['default_'.$role.'_contact_id']??0);
                if(!$offerId && !$assigned[$role] && in_array($default,$allowed))$assigned[$role]=[$default];
            }unset($definition);
            // Nutzerentscheidung 27.11.2026 (alle Mandanten): ohne Profil-Vorbelegung wie im bisherigen Weg den eigenen Kontakt
            // vorbelegen – Innendienst immer, Kundenbetreuer nur mit Zuordnungsrecht; nur im Mandanten auswählbare Kontakte.
            if(!$offerId && $userOfferDefaults===null){
                foreach(['processor'=>\App\Services\OfferContactDefaultService::userProcessorId($pdo,\current_user_id()),'sales'=>$canManageSales?\App\Services\OfferContactDefaultService::userSalesId($pdo,\current_user_id()):0] as $role=>$own){
                    if($own<1||$assigned[$role]||!isset($roles[$role])||!in_array($own,array_map('intval',array_column($roles[$role]['contacts'],'id')),true))continue;
                    $assigned[$role]=[$own];$pdf[$role]=(int)UserNotificationPreferenceService::pdfVisible($pdo,$own);
                }
            }
        }
        // Kunden-Standard vor Benutzer: nur leere Rollen; nur wenn der eigene Kontakt in dieser Rolle auswählbar ist.
        if($userOfferDefaults!==null && !$offerId){
            $own=(int)($userOfferDefaults['contact_id']??0);
            foreach(UserOfferDefaultsService::ROLES as $role=>$label){
                if($own<1||empty($userOfferDefaults['assign'][$role])||$assigned[$role]||!isset($roles[$role]))continue;
                if($role==='sales'&&!$canManageSales)continue;
                if(!in_array($own,array_map('intval',array_column($roles[$role]['contacts'],'id')),true))continue;
                $assigned[$role]=[$own];$pdf[$role]=(int)UserNotificationPreferenceService::pdfVisible($pdo,$own);
            }
        }
        return [$roles,$assigned,$pdf];
    }
}
