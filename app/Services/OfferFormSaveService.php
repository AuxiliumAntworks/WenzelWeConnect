<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;
use App\Tenancy\OfferCreatorRegistration;

final class OfferFormSaveService
{
    public function saveWithCreationTemplate(PDO $pdo,int $id,array $offer,array $post,int $userId,?int $tenantId=null): array
    {
        try { return (new OfferCreationTemplateWriter())->save($pdo,$id,$offer,$post,$userId,$tenantId); }
        catch (OfferFormValidationException $e) {
            $messages=[
                'valid_from_invalid'=>'Bitte ein gültiges Gültig-von-Datum eingeben. Ihre Eingaben bleiben erhalten.',
                'valid_from_schema'=>'Das Feld „Gültig von“ ist noch nicht verfügbar. Bitte die Administration informieren. Ihre Eingaben bleiben erhalten.',
                'valid_from_conflict'=>'Das Gültig-von-Datum wurde inzwischen geändert. Bitte den aktuellen Stand neu laden. Ihre Eingaben bleiben erhalten.',
            ];
            if(isset($messages[$e->errorCode]))throw new OfferCreationTemplateException($messages[$e->errorCode],0,$e);
            throw $e;
        }
    }

    public function save(PDO $pdo,int $id,array $offer,array $post,int $userId,?int $tenantId=null,bool $initializeCommonBlocks=false): array
    {
        \App\Tenancy\LegacyOfferAccess::requireContext($tenantId);
        $validityStart=OfferValidityStart::fromPost($pdo,$post,$offer);
        $aiNote=OfferAiNoteService::fromPost($pdo,$post);
        $isNew=$id<=0;
        // Adresspool Paket 4a (P4-2): Unternehmen mit offener Prüfung sind für neue Angebote gesperrt; Formular bleibt mit Eingaben erhalten.
        if($isNew)(new CustomerSourceReview($pdo))->assertOfferAllowed((int)($post['customer_id']??0));
        $serviceSectionsVersion=$isNew?OfferServiceSections::creationVersion($pdo,(int)($post['template_id']??0)):null;
        $ownershipTenantId=$isNew?\App\Tenancy\OfferTenantOwnershipService::forCreate($pdo,$tenantId):$tenantId;
        $salesPotential = $tenantId!==null ? OfferSalesPotentialService::fromTenantPost($pdo, $post, $tenantId) : OfferSalesPotentialService::fromPost($pdo, $post);
        if($tenantId===null)OfferCompanyService::ensureSchema($pdo);
        $previousOfferCompanyId=(int)($offer['offer_company_id']??0);
        $offerCompanyId=(int)($post['offer_company_id']??0);
        $offerCompanyChanged=$id>0&&$offerCompanyId!==$previousOfferCompanyId;
        $offerCompany=OfferCompanyService::find($pdo,$offerCompanyId,$id<=0||$offerCompanyChanged);
        if(!$offerCompany)throw new OfferFormValidationException('offer_company_invalid');
        // Decision E1 (09.11.2026): the previous path cannot newly select a company owned by another tenant.
        if($tenantId===null&&($id<=0||$offerCompanyChanged)&&!OfferCompanyService::legacyPathAllows($pdo,$offerCompanyId))throw new OfferFormValidationException('offer_company_invalid');
        if($offerCompanyChanged){
            try{OfferCompanyService::assertCompanyChangeAllowed($pdo,$id,$offerCompany);}
            catch(OfferCompanyRuleViolation $e){throw new OfferFormValidationException('offer_company_scope_'.OfferCompanyService::violationCode($e));}
        }
        $customerId=(int)($post['customer_id']??0);$addressId=\App\Core\DatabaseSchema::hasColumn($pdo, 'offers','customer_address_id')?(int)($post['customer_address_id']??0):0;$contactId=(int)($post['customer_contact_id']??0);
        $previousOwnerId=(int)($offer['created_by']??0);$ownerId=$previousOwnerId;$ownerChanged=false;
        if($customerId<=0)throw new OfferFormValidationException('customer_required');
        $check=$pdo->prepare('SELECT COUNT(*) FROM customers WHERE id=:id');$check->execute([':id'=>$customerId]);if((int)$check->fetchColumn()<=0)throw new OfferFormValidationException('customer_invalid');
        // Nutzerauftrag 09.11.2026: "Kein Ansprechpartner" nur bei ausdrücklicher Auswahl und aktiver Mandanteneinstellung.
        if(($post['customer_contact_none']??'')==='1'){
            if(!\App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,$tenantId))throw new OfferFormValidationException('contact_required');
            $contactId=0;$post['customer_contact_ids']=[];$post['customer_contact_email_ids']=[];
        } elseif($contactId<=0)throw new OfferFormValidationException('contact_required');
        if($contactId>0){$check=$pdo->prepare('SELECT COUNT(*) FROM customer_contacts WHERE id=:id AND customer_id=:customer');$check->execute([':id'=>$contactId,':customer'=>$customerId]);if((int)$check->fetchColumn()<=0)throw new OfferFormValidationException('contact_invalid');}
        if($addressId>0&&!\App\Services\CustomerAddressService::isValidBranch($pdo,$customerId,$addressId))throw new OfferFormValidationException('address_invalid');
        if($id>0&&\App\Core\DatabaseSchema::hasColumn($pdo, 'offers','created_by')&&\current_user_is_superadmin()&&array_key_exists('owner_user_id',$post)){
            $requestedOwnerId=(int)$post['owner_user_id'];
            $ownerColumns=['id'];if(\App\Core\DatabaseSchema::hasColumn($pdo, 'users','status'))$ownerColumns[]='status';
            $check=$pdo->prepare('SELECT '.implode(', ',$ownerColumns).' FROM users WHERE id=:id LIMIT 1');$check->execute([':id'=>$requestedOwnerId]);$requestedOwner=$check->fetch();
            if(!$requestedOwner||(\App\Core\DatabaseSchema::hasColumn($pdo, 'users','status')&&(string)($requestedOwner['status']??'')!=='active'&&$requestedOwnerId!==$previousOwnerId))throw new OfferFormValidationException('owner_invalid');
            // Nutzerauftrag 10.11.2026: a new owner must be an active member of the offer tenant.
            if($requestedOwnerId!==$previousOwnerId&&!OfferOwnerCandidates::allows($pdo,$offer,$requestedOwnerId))throw new OfferFormValidationException('owner_invalid');
            $ownerId=$requestedOwnerId;$ownerChanged=$ownerId!==$previousOwnerId;
        }
        if($tenantId===null)LoadSecuringService::ensureSchema($pdo);
        $loadSecuringMode=strtolower(trim((string)($post['load_securing_mode']??'customer')));if(!in_array($loadSecuringMode,['customer','custom','none'],true))$loadSecuringMode='customer';
        // Nutzerauftrag 10.11.2026: Zahlungsbedingungen je Angebot übersteuern. Nur auswerten, wenn das Formular den
        // Abschnitt enthält; andere Speicherwege lassen eine bestehende Übersteuerung unverändert. Prüfung vor Nummernvergabe.
        $paymentOverride=[];
        if(array_key_exists('payment_override_mode',$post)&&OfferPaymentTermsService::overrideAvailable($pdo)){
            try{$paymentOverride=OfferPaymentTermsService::overrideFromPost($post);}
            catch(RuntimeException $e){throw new OfferCreationTemplateException('Zahlungsbedingungen: '.$e->getMessage().' Ihre Eingaben bleiben erhalten.',0,$e);}
        }
        // Nutzerauftrag 25.11.2026: Zusatztext je Angebot (Migration 549), nur wenn das Formular die Auswahl enthält.
        if(array_key_exists('payment_note_mode',$post)&&OfferPaymentNoteOverride::available($pdo)){
            try{$paymentOverride+=OfferPaymentNoteOverride::fromPost($post);}
            catch(RuntimeException $e){throw new OfferCreationTemplateException('Zahlungsbedingungen: '.$e->getMessage().' Ihre Eingaben bleiben erhalten.',0,$e);}
        }
        $offerNumber=$id?(string)($offer['offer_number']??''):($tenantId!==null?\App\Tenancy\TenantNumberService::reserve($pdo,$tenantId,'offers'):\App\Services\OfferNumberService::reserve($pdo,(string)$offerCompany['number_prefix']));
        if($tenantId===null && $offerCompanyChanged){
            $previousCompany=OfferCompanyService::find($pdo,$previousOfferCompanyId);
            $offerNumber=OfferCompanyService::offerNumberForCompanyChange($offerNumber,(string)($previousCompany['number_prefix']??''),(string)$offerCompany['number_prefix']);
            $numberCheck=$pdo->prepare('SELECT COUNT(*) FROM offers WHERE offer_number=:number AND id<>:id');$numberCheck->execute([':number'=>$offerNumber,':id'=>$id]);
            if((int)$numberCheck->fetchColumn()>0)throw new OfferFormValidationException('offer_company_number_conflict');
        }
        $data=[':offer_number'=>$offerNumber,':offer_company_id'=>$offerCompanyId,':customer_id'=>$customerId,':customer_address_id'=>$addressId?:null,':customer_contact_id'=>$contactId?:null,':template_id'=>(int)($post['template_id']??0)?:null,':title'=>trim(\App\Views\TextDisplay::decode((string)($post['title']??''))),':project_name'=>trim(\App\Views\TextDisplay::decode((string)($post['project_name']??''))),':status'=>trim((string)($post['status']??'draft')),':offer_date'=>($post['offer_date']??'')?:null,':valid_until'=>($post['valid_until']??'')?:null,':customer_reminder_days'=>max(0,(int)($post['customer_reminder_days']??0)),':sales_reminder_days'=>max(0,(int)($post['sales_reminder_days']??0)),':currency'=>strtoupper(substr(trim((string)($post['currency']??'EUR')),0,3)),':internal_note'=>trim((string)($post['internal_note']??'')),':customer_note'=>trim((string)($post['customer_note']??'')),':load_securing_mode'=>$loadSecuringMode,':load_securing_requirements'=>trim((string)($post['load_securing_requirements']??'')),':show_load_securing'=>!empty($post['show_load_securing'])?1:0,':uid'=>$userId];
        // Gesamtprüfung 23.11.2026: offers.status ist ein Textfeld (Migration 537). Übernommen werden nur gepflegte
        // Statusschlüssel (offer_statuses) oder der bisherige Status; sonst bleibt der bisherige Status (neu: Entwurf).
        $data[':status']=self::acceptedStatus($pdo,(string)$data[':status'],(string)($offer['status']??''));
        $optional=['customer_address_id'=>':customer_address_id','customer_contact_id'=>':customer_contact_id','template_id'=>':template_id','project_name'=>':project_name','status'=>':status','offer_date'=>':offer_date','valid_until'=>':valid_until','customer_reminder_days'=>':customer_reminder_days','sales_reminder_days'=>':sales_reminder_days','currency'=>':currency','internal_note'=>':internal_note','customer_note'=>':customer_note','load_securing_mode'=>':load_securing_mode','load_securing_requirements'=>':load_securing_requirements','show_load_securing'=>':show_load_securing','updated_by'=>':uid'];
        if($isNew && $serviceSectionsVersion!==null){$optional[OfferServiceSections::KEY]=':service_sections_version';$data[':service_sections_version']=$serviceSectionsVersion;}
        foreach($validityStart as $column=>$value){$optional[$column]=':'.$column;$data[':'.$column]=$value;}
        if($aiNote!==null){$optional['ai_assistant_note']=':ai_assistant_note';$data[':ai_assistant_note']=$aiNote;}
        $validityRevocable=OfferValidityRevocation::postedValue($post,$offer,$offerCompany);
        if($validityRevocable!==null){$optional['valid_until_revocable']=':valid_until_revocable';$data[':valid_until_revocable']=$validityRevocable;}
        if($ownershipTenantId!==null){$optional['tenant_id']=':tenant_id';$data[':tenant_id']=$ownershipTenantId;}
        foreach($paymentOverride as $column=>$value){$optional[$column]=':'.$column;$data[':'.$column]=$value;}
        // Persist estimates in the same INSERT/UPDATE as the master data.
        foreach ($salesPotential ?? [] as $column => $value) {
            $optional[$column] = ':'.$column;
            $data[':'.$column] = $value;
        }
        if($id>0){$parts=['offer_number=:offer_number','offer_company_id=:offer_company_id','customer_id=:customer_id','title=:title'];$params=[':offer_number'=>$offerNumber,':offer_company_id'=>$offerCompanyId,':customer_id'=>$customerId,':title'=>$data[':title'],':id'=>$id];foreach($optional as $column=>$param){if(\App\Core\DatabaseSchema::hasColumn($pdo, 'offers',$column)){$parts[]=$column.'='.$param;$params[$param]=$data[$param]??null;}}if($ownerChanged){$parts[]='created_by=:owner_user_id';$params[':owner_user_id']=$ownerId;}$parts[]='updated_at=NOW()';$pdo->prepare('UPDATE offers SET '.implode(', ',$parts).' WHERE id=:id')->execute($params);}
        else {
            // Capture the creating actor before the legacy owner can ever be changed.
            // Schema preparation and number reservation above keep their existing order.
            $registerCreator = $tenantId === null && OfferCreatorRegistration::available($pdo);
            $ownsTransaction = ($registerCreator || $initializeCommonBlocks || ($tenantId===null && OfferServiceGroupPolicy::ready($pdo))) && !$pdo->inTransaction();
            if ($ownsTransaction) $pdo->beginTransaction();
            try {
                $columns=['offer_number','offer_company_id','customer_id','title','created_at','updated_at'];
                $values=[':offer_number',':offer_company_id',':customer_id',':title','NOW()','NOW()'];
                $params=[':offer_number'=>$data[':offer_number'],':offer_company_id'=>$offerCompanyId,':customer_id'=>$customerId,':title'=>$data[':title']];
                foreach ($optional as $column=>$param) {
                    if ($column==='updated_by') continue;
                    if (\App\Core\DatabaseSchema::hasColumn($pdo,'offers',$column)) {
                        $columns[]=$column; $values[]=$param; $params[$param]=$data[$param]??null;
                    }
                }
                foreach (['created_by','updated_by'] as $column) {
                    if (\App\Core\DatabaseSchema::hasColumn($pdo,'offers',$column)) {
                        $columns[]=$column; $values[]=':'.$column; $params[':'.$column]=$userId;
                    }
                }
                $pdo->prepare('INSERT INTO offers ('.implode(',',$columns).') VALUES ('.implode(',',$values).')')->execute($params);
                $id=(int)$pdo->lastInsertIdForTable('offers');
                if ($id<=0) {
                    $lookup=$pdo->prepare('SELECT id FROM offers WHERE offer_number=:number ORDER BY id DESC LIMIT 1');
                    $lookup->execute([':number'=>$data[':offer_number']]);
                    $id=(int)($lookup->fetchColumn()?:0);
                }
                if ($id<=0) throw new RuntimeException('Die neue Angebots-ID konnte nicht ermittelt werden.');
                if ($registerCreator) OfferCreatorRegistration::register($pdo, (int)$ownershipTenantId, $id, $userId);
                // User decision 09.11.2026: further tenants receive the same starting content as Wenzel offers.
                if ($initializeCommonBlocks) OfferInitialBlocksService::create($pdo,$id,$userId,$tenantId);
                elseif ($tenantId===null && OfferServiceGroupPolicy::ready($pdo)) OfferBlockInstanceService::ensureDefaults($pdo,$id,$userId);
                if ($ownsTransaction) $pdo->commit();
            } catch (Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }
        if ($isNew && $tenantId===null) { CustomerActivityNotificationService::notify($pdo,'customer_offer_created',$id,$userId); }
        return ['id'=>$id,'is_new'=>$isNew,'customer_changed'=>!$isNew && (int)($offer['customer_id']??0)!==$customerId,'customer_id'=>$customerId,'customer_address_id'=>$addressId,'customer_contact_id'=>$contactId,'customer_contact_ids'=>is_array($post['customer_contact_ids']??null)?$post['customer_contact_ids']:[],'customer_contact_email_ids'=>is_array($post['customer_contact_email_ids']??null)?$post['customer_contact_email_ids']:[],'owner_changed'=>$ownerChanged,'previous_owner_id'=>$previousOwnerId,'owner_user_id'=>$ownerId,'offer_company_changed'=>$offerCompanyChanged,'previous_offer_company_id'=>$previousOfferCompanyId,'offer_company_id'=>$offerCompanyId,'offer_number'=>$offerNumber];
    }

    private static function acceptedStatus(PDO $pdo,string $requested,string $current):string
    {
        if($requested!==''&&$requested===$current)return $requested;
        if($requested!==''&&!\App\Core\DatabaseSchema::tableExists($pdo,'offer_statuses'))return $requested;
        if($requested!==''){
            $check=$pdo->prepare('SELECT 1 FROM offer_statuses WHERE status_key=? LIMIT 1');$check->execute([$requested]);
            if($check->fetchColumn()!==false)return $requested;
        }
        return $current!==''?$current:'draft';
    }
}
