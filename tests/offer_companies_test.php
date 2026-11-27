<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$files=[
    'service'=>$root.'/app/Services/OfferCompanyService.php',
    'save'=>$root.'/app/Services/OfferFormSaveService.php',
    'data'=>$root.'/app/Services/OfferFormDataService.php',
    'controller'=>$root.'/app/Http/Controller/OfferController.php',
    'form'=>$root.'/app/Views/offers/form.php',
    'list'=>$root.'/app/Views/offers/index.php',
    'list_service'=>$root.'/app/Services/OfferListPageService.php',
    'settings'=>$root.'/app/Views/settings/offer-numbering.php',
    'pdf'=>$root.'/app/Services/OfferPdfService.php',
    'block_save'=>$root.'/app/Services/OfferBlockEditSaveService.php',
    'legacy'=>$root.'/public/index.php',
    'number'=>$root.'/app/Services/OfferNumberService.php',
    'clone'=>$root.'/app/Services/OfferCloneService.php',
    'attachment'=>$root.'/app/Services/OfferPdfAttachmentService.php',
    'migration'=>$root.'/_database/migrations/273_offer_companies.sql',
    'document_migration'=>$root.'/_database/migrations/274_customer_document_companies.sql',
    'document_service'=>$root.'/app/Services/CustomerDocumentService.php',
    'document_controller'=>$root.'/app/Http/Controller/CustomerDocumentController.php',
    'document_form'=>$root.'/app/Views/documents/edit.php',
    'document_list'=>$root.'/app/Views/documents/index.php',
];
foreach($files as $key=>$path){$files[$key]=file_get_contents($path);if(!is_string($files[$key]))throw new RuntimeException('Quelle fehlt: '.$key);}
foreach(['offer_companies','offer_company_id','number_prefix','service_scope','letterhead_path','assertOfferBlocksAllowed','defaultIdForUser','isIntermodalDepartment','assertCompanyChangeAllowed','offerNumberForCompanyChange'] as $needle)if(!str_contains($files['service'],$needle))throw new RuntimeException('Firmenservice unvollständig: '.$needle);
$defaultStart=strpos($files['service'],'public static function defaultIdForUser');$defaultEnd=strpos($files['service'],'public static function isIntermodalDepartment');$defaultSource=$defaultStart!==false&&$defaultEnd!==false?substr($files['service'],$defaultStart,$defaultEnd-$defaultStart):'';
foreach(['user_roles','wenzel_contact_areas','role_title'] as $forbiddenSource)if(str_contains($defaultSource,$forbiddenSource))throw new RuntimeException('Firmenvorauswahl verwendet neben der Abteilung eine unzulässige Quelle: '.$forbiddenSource);
if(!str_contains($defaultSource,'wenzel_contact_departments')||!str_contains($defaultSource,'department_name'))throw new RuntimeException('Firmenvorauswahl liest die Abteilung des verknüpften Ansprechpartners nicht.');
if(!str_contains($files['save'],'OfferNumberService::reserve($pdo,(string)$offerCompany[\'number_prefix\'])'))throw new RuntimeException('Firmenpräfix wird bei Neuanlage nicht verwendet.');
foreach(["(int)(\$post['offer_company_id']??0)",'offer_company_id=:offer_company_id','offerNumberForCompanyChange','offer_company_changed'] as $needle)if(!str_contains($files['save'],$needle))throw new RuntimeException('Korrigierbare Firmenzuordnung unvollständig: '.$needle);
if(!str_contains($files['form'],'name="offer_company_id"')||!str_contains($files['form'],'<label for="offer-company-select">Anbietendes Unternehmen')||!str_contains($files['form'],'Abteilung: Intermodal verwendet WeCombi'))throw new RuntimeException('Erster Pflichtschritt im Angebotsformular fehlt.');
if(str_contains($files['form'],"offer-company-select\"'.(\$id>0?' disabled':'')"))throw new RuntimeException('Firmenauswahl ist bei bestehenden Angeboten weiterhin gesperrt.');
// Nutzerauftrag 26.11.2026: anbietende Gesellschaft ist erstes Feld im Abschnitt „Angebotsdaten“, vor „Unternehmen“.
if(strpos($files['form'],'w-offer-company-field')>=strpos($files['form'],"$offerSectionOpen('Unternehmen'"))throw new RuntimeException('Die anbietende Gesellschaft steht nicht vor dem Angebotsempfänger.');
if(!str_contains($files['list_service'],'offer_company_id=:offer_company_id')||!str_contains($files['list'],'Alle Unternehmen'))throw new RuntimeException('Firmenfilter in Angebotsliste fehlt.');
if(!str_contains($files['settings'],'new_company_name')||!str_contains($files['settings'],'new_company_letterhead'))throw new RuntimeException('Erweiterbarer Firmenstamm fehlt.');
if(!str_contains($files['pdf'],'OfferCompanyService::letterheadPath')||!str_contains($files['attachment'],'OfferCompanyService::letterheadPath'))throw new RuntimeException('Firmenbriefpapier ist nicht in allen PDF-Pfaden aktiv.');
if(!str_contains($files['block_save'],'OfferCompanyService::assertOfferBlocksAllowed'))throw new RuntimeException('Intermodal-Regel fehlt beim Speichern von Bausteinen.');
if(!str_contains($files['number'],'?string $companyPrefix = null')||!str_contains($files['clone'],'offer_company_id'))throw new RuntimeException('Gemeinsamer Nummernkreis oder Kopierlogik unvollständig.');
foreach(['document_letterhead_path','document_following_letterhead_path','document_place'] as $needle)if(!str_contains($files['document_migration'],$needle)||!str_contains($files['service'],$needle))throw new RuntimeException('Firmenbriefpapier für Systembriefe unvollständig: '.$needle);
if(!str_contains($files['document_migration'],'offer_company_id')||!str_contains($files['document_service'],'OfferCompanyService::documentLetterheadPath')||!str_contains($files['document_service'],'offer_company_document_place'))throw new RuntimeException('Firmenzuordnung ist nicht in der Brief-PDF-Erzeugung aktiv.');
if(!str_contains($files['document_controller'],"':offer_company_id'=>\$offerCompanyId")||!str_contains($files['document_form'],'name="offer_company_id"')||!str_contains($files['document_list'],'Alle Unternehmen'))throw new RuntimeException('Firmenauswahl oder Firmenfilter für Systembriefe fehlt.');
echo "offer companies test passed\n";
