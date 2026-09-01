<?php

namespace App\Http\Controller;

use App\Services\ZoneModelImportService;
use App\Services\FreightMatrixImportService;
use App\Services\OfferBlockCatalogActionService;
use App\Services\OfferBlockCatalogDataService;
use App\Services\OfferBlockGroupSettingsService;
use App\Services\OfferNumberingSettingsService;
use App\Services\OfferServicesSettingsService;
use App\Services\OfferSvsInsuranceSettingsService;
use App\Services\OfferTariffCountrySettingsService;
use App\Services\OfferPriceAdjustmentSettingsService;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

final class OfferSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_offers_ready();
        $groups = [
            'Grundeinstellungen' => [
                ['/admin/settings/customer-defaults','Unternehmen','Standard-Zahlungsziel und Standard-Fakturenlauf für neue Unternehmen pflegen.','credit-card'],
                ['/admin/settings/offer-numbering','Nummernkreise','Angebotsnummern und Nummernkreise administrieren.','hashtag'],
                ['/admin/settings/offer-validation','Angebotsprüfung','Globale Grundprüfungen und modulare Prüfungslogik administrieren.','check'],
                ['/admin/settings/tariff-countries','Länder','Länder als Basis für Zonenmodelle pflegen.','world'],
                ['/admin/settings/country-regions','Bundesländer & Regionen','Regionen je europäischem Land verwalten.','location'],
                ['/admin/settings/global-variables','Zentrale Variablen','Variablen für Textbausteine, PDF und Mailvorlagen verwalten.','code'],
                ['/admin/settings/offer-statuses','Angebotsstati','Statuswerte und Reminder-Freigaben pflegen.','tag'],
                ['/admin/settings/tender-statuses','Ausschreibungsstati','Statuswerte für Ausschreibungen pflegen.','tag'],
                ['/admin/settings/lead-statuses','Leadstati','Statuswerte für Leads pflegen.','tag'],
            ],
            'Design' => [
                ['/admin/settings/design-patterns','Design-Musterseite','Musterkomponenten und SOLL-Referenz für neue Oberflächen.','thumbnails'],
                ['/admin/settings/design','Design & PDF','Gestaltung, PDF-Schriften, Ränder und Briefpapier pflegen.','paint-bucket'],
                ['/admin/settings/design-system','Design-System','Design-Tokens, Komponenten und Entwicklungsregeln prüfen.','thumbnails'],
                ['/admin/settings/project-colors','Aktionsfarben','Globale Aktionsfarben projektweit steuern.','paint-bucket'],
                ['/admin/settings/customer-portal','Kundenportal','Portal-Darstellung und Angebotslink-Funktionen pflegen.','sign-in'],
            ],
            'Kontaktdaten' => [
                ['/admin/settings/company-contact','Firmendaten','Firmendaten für Angebots-PDFs pflegen.','home'],
                ['/admin/settings/contacts','Ansprechpartner','Ansprechpartner, Fotos und Signaturen verwalten.','users'],
            ],
            'Bausteine & Preise' => [
                ['/admin/settings/blocks','Bausteine','Zentrale Bausteinbibliothek verwalten.','list'],
                ['/admin/settings/block-groups','Kategorien','Fachliche Bausteinkategorien pflegen.','album'],
                ['/admin/settings/sectors','Sparten','Sparten und Leistungszuordnungen pflegen.','thumbnails'],
                ['/admin/settings/block-templates','Vorlagen','Angebots- und Bausteinvorlagen pflegen.','copy'],
                ['/admin/settings/text-templates','Mustertexte','Wiederverwendbare Textvorlagen pflegen.','file-text'],
                ['/admin/settings/services','Leistungen','Zentrale Leistungsdatenbasis pflegen.','settings'],
                ['/admin/settings/service-categories','Leistungskategorien','Kategorien für zentrale Leistungen pflegen.','tag'],
                ['/admin/settings/warehouse-logistics','Lagerlogistik','Stammdaten für den Lagerlogistik-Baustein pflegen.','home'],
                ['/admin/settings/intermodal-terminals','Intermodal-Umschlagplätze','Intermodal-Terminals zentral pflegen.','location'],
                ['/admin/settings/zone-model-import','Zonenmodell-Import','Globale Zonenmodelle und PLZ-Zuordnungen importieren.','upload'],
                ['/admin/settings/fuel-surcharges','Zuschläge','SVS-, Treibstoff- und Zuschlagstabellen pflegen.','tag'],
                ['/admin/settings/price-adjustments','Preiswartung','Preisänderungen administrieren.','refresh'],
            ],
            'Protokollierung' => [[
                '/admin/settings/logging','Änderungsprotokoll','Änderungen nachvollziehen und unterstützte Änderungen rückgängig machen.','history',
            ]],
            'System' => [
                ['/admin/settings/mail','Mail','Technische Maileinstellungen und Versandfunktionen.','mail'],
                ['/admin/settings/address-data-quality','Adressdaten & UID','Adress- und UID-Prüfungen überwachen.','database'],
                ['/admin/settings/contact-data-completion','Kontaktdaten-Prüfung','Ansprechpartner auf Pflichtfelder prüfen.','receiver'],
                ['/admin/settings/monthly-vat-check','Monatliche UID-/VAT-Prüfung','EU- und britische Steuer-IDs prüfen.','check'],
                ['/admin/vat-checks','UID-/VAT-Prüfberichte','Prüfergebnisse und Korrekturen bearbeiten.','file-text'],
                ['/admin/settings/mail-templates','Mailvorlagen','Mailtexte und Reminder verwalten.','file-text'],
                ['/admin/settings/dashboard-greetings','Startseiten-Begrüßung','Begrüßungen und Sprüche pflegen.','happy'],
                ['/admin/system/oauth-login','Microsoft Login','Microsoft-365-Anmeldung konfigurieren.','sign-in'],
                ['/admin/system/mssql-contacts','MSSQL-Datenbank','Externe Kontaktdatenbank prüfen.','database'],
                ['/admin/settings/backups','Backups','OneDrive-Sicherung, Aufbewahrung und Reporting konfigurieren.','cloud-upload'],
                ['/admin/users','Benutzer','Benutzerkonten verwalten.','users'],
                ['/admin/roles','Rollen & Berechtigungen','Rollen und Rechte administrieren.','lock'],
                ['/admin/networks','Sicherheit','Sicherheits- und Netzwerkfreigaben verwalten.','shield'],
                ['/admin/settings/improvement-suggestions','Verbesserungsvorschläge','Vorschläge und Bearbeitungsstatus verwalten.','comments'],
                ['/admin/system','System','Systemstatus und Wartung.','server'],
                ['/admin/logout','Logout','Aktuelle Admin-Sitzung beenden.','sign-out'],
            ],
        ];
        if (!\current_user_is_superadmin()) {
            $groups['System']=array_values(array_filter($groups['System'],static fn(array $card): bool=>$card[0]!=='/admin/settings/backups'));
        }
        if (!\current_user_is_sysadmin()) {
            $groups['System']=array_values(array_filter($groups['System'],static fn(array $card): bool=>!in_array($card[0],['/admin/settings/improvement-suggestions','/admin/system'],true)));
        }
        return $this->render('settings/offers', ['settingsGroups'=>$groups]);
    }

    public function weightClasses(): void
    {
        require_offers_ready(); require_offer_blocks_ready(); require_freight_tariff_ready(); $pdo=Database::pdo();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check(); $id=(int)($_POST['id'] ?? 0); $code=strtoupper(trim((string)($_POST['code'] ?? ''))); $name=trim((string)($_POST['name'] ?? ''));
            if($code===''||$name===''){redirect('/admin/settings/weight-classes?error=missing');}
            $data=[':code'=>$code,':name'=>$name,':weight_from_kg'=>(float)($_POST['weight_from_kg'] ?? 0),':weight_to_kg'=>(($_POST['weight_to_kg'] ?? '')!==''?(float)$_POST['weight_to_kg']:null),':description'=>trim((string)($_POST['description'] ?? '')),':is_active'=>isset($_POST['is_active'])?1:0,':sort_order'=>(int)($_POST['sort_order'] ?? 100)];
            if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_weight_classes SET code=:code,name=:name,weight_from_kg=:weight_from_kg,weight_to_kg=:weight_to_kg,description=:description,is_active=:is_active,sort_order=:sort_order,updated_at=NOW() WHERE id=:id')->execute($data);}
            else{$pdo->prepare('INSERT INTO freight_weight_classes (code,name,weight_from_kg,weight_to_kg,description,is_active,sort_order,created_at,updated_at) VALUES (:code,:name,:weight_from_kg,:weight_to_kg,:description,:is_active,:sort_order,NOW(),NOW())')->execute($data);}
            redirect('/admin/settings/weight-classes?saved=1');
        }
        $editId=(int)($_GET['edit'] ?? 0);$edit=null;if($editId>0){$stmt=$pdo->prepare('SELECT * FROM freight_weight_classes WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        $form=$edit ?: ['id'=>0,'code'=>'','name'=>'','weight_from_kg'=>0,'weight_to_kg'=>'','description'=>'','sort_order'=>100,'is_active'=>1];
        $rows=$pdo->query('SELECT * FROM freight_weight_classes ORDER BY is_active DESC,sort_order,weight_from_kg,name')->fetchAll();
        echo $this->render('settings/weight-classes',['form'=>$form,'rows'=>$rows]);
    }

    public function countryRegions(): void
    {
        $pdo=Database::pdo();
        if(!db_table_exists($pdo,'freight_country_regions')){echo $this->render('settings/migration-required',['title'=>'Bundesländer & Regionen','subtitle'=>'Regionen je Land zentral verwalten.','migration'=>'176']);return;}
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$id=(int)($_POST['id'] ?? 0);$country=strtoupper(substr(trim((string)($_POST['country_code'] ?? '')),0,2));$code=trim((string)($_POST['region_code'] ?? ''));$name=trim((string)($_POST['name'] ?? ''));
            if($country===''||$code===''||$name===''){redirect('/admin/settings/country-regions?error=missing');}
            $data=[':country'=>$country,':code'=>$code,':name'=>$name,':active'=>isset($_POST['is_active'])?1:0,':sort'=>(int)($_POST['sort_order'] ?? 100)];
            if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_country_regions SET country_code=:country,region_code=:code,name=:name,is_active=:active,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute($data);}
            else{$pdo->prepare('INSERT INTO freight_country_regions (country_code,region_code,name,is_active,sort_order,created_at,updated_at) VALUES (:country,:code,:name,:active,:sort,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),is_active=VALUES(is_active),sort_order=VALUES(sort_order),updated_at=NOW()')->execute($data);}
            redirect('/admin/settings/country-regions?saved=1&country='.rawurlencode($country));
        }
        $country=strtoupper(substr(trim((string)($_GET['country'] ?? 'AT')),0,2));$edit=null;$editId=(int)($_GET['edit'] ?? 0);
        if($editId>0){$stmt=$pdo->prepare('SELECT * FROM freight_country_regions WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;if($edit){$country=(string)$edit['country_code'];}}
        $form=$edit ?: ['id'=>0,'country_code'=>$country,'region_code'=>'','name'=>'','is_active'=>1,'sort_order'=>100];
        $stmt=$pdo->prepare('SELECT * FROM freight_country_regions WHERE country_code=:country ORDER BY is_active DESC,sort_order,name');$stmt->execute([':country'=>$country]);
        echo $this->render('settings/country-regions',['country'=>$country,'form'=>$form,'rows'=>$stmt->fetchAll()?:[]]);
    }

    public function globalVariables(): void
    {
        require_offers_ready();$pdo=Database::pdo();
        if(!global_text_variables_ready()){echo $this->render('settings/migration-required',['title'=>'Globale Variablen noch nicht installiert','subtitle'=>'Die Variablenverwaltung benötigt ein Datenbankupdate.','migration'=>'047_text_templates_variables_alignment.sql']);return;}
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action'] ?? 'save_variable');$id=(int)($_POST['id'] ?? 0);
            if($action==='delete_variable'){if($id>0){$pdo->prepare('UPDATE global_text_variables SET is_active=0,updated_by=:user,updated_at=NOW() WHERE id=:id')->execute([':user'=>current_user_id(),':id'=>$id]);}redirect('/admin/settings/global-variables?saved=1');}
            $key=trim(trim((string)($_POST['variable_key'] ?? '')),'{} ');$key=preg_replace('/[^a-zA-Z0-9_.-]+/','.',$key) ?: '';$label=trim((string)($_POST['label'] ?? '')) ?: $key;
            if($key===''){redirect('/admin/settings/global-variables?error=key');}
            $params=[':variable_key'=>$key,':label'=>$label,':variable_value'=>global_text_variable_plain_value($_POST['variable_value'] ?? ''),':description'=>global_text_variable_plain_value($_POST['description'] ?? ''),':is_active'=>isset($_POST['is_active'])?1:0,':sort_order'=>(int)($_POST['sort_order'] ?? 100),':updated_by'=>current_user_id()];
            if($id>0){$params[':id']=$id;$pdo->prepare('UPDATE global_text_variables SET variable_key=:variable_key,label=:label,variable_value=:variable_value,description=:description,is_active=:is_active,sort_order=:sort_order,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute($params);}
            else{$params[':created_by']=current_user_id();$pdo->prepare('INSERT INTO global_text_variables (variable_key,label,variable_value,description,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:variable_key,:label,:variable_value,:description,:is_active,:sort_order,:created_by,:updated_by,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),variable_value=VALUES(variable_value),description=VALUES(description),is_active=VALUES(is_active),sort_order=VALUES(sort_order),updated_by=VALUES(updated_by),updated_at=NOW()')->execute($params);$id=(int)$pdo->lastInsertIdForTable('global_text_variables');}
            redirect('/admin/settings/global-variables'.($id?'?edit='.$id.'&saved=1':'?saved=1'));
        }
        $edit=null;$editId=(int)($_GET['edit'] ?? 0);if($editId>0){$stmt=$pdo->prepare('SELECT * FROM global_text_variables WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        $form=$edit ?: ['id'=>0,'variable_key'=>'','label'=>'','variable_value'=>'','description'=>'','is_active'=>1,'sort_order'=>100];
        $form['variable_value']=global_text_variable_plain_value($form['variable_value'] ?? '');$form['description']=global_text_variable_plain_value($form['description'] ?? '');
        echo $this->render('settings/global-variables',['form'=>$form,'edit'=>$edit,'systemVariables'=>offer_system_text_variable_catalog(),'rows'=>$pdo->query('SELECT * FROM global_text_variables ORDER BY is_active DESC,sort_order,variable_key')->fetchAll()]);
    }

    public function warehouseLogistics(): void
    {
        $pdo=Database::pdo();$exists=$pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1');$exists->execute([':code'=>'warehouse.logistics']);
        if(db_table_exists($pdo,'offer_structure_rules')){$pdo->exec("INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) VALUES ('warehouse_logistics','Lagerlogistik','logistics_container',145,1,0,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),parent_key=VALUES(parent_key),numbering_enabled=1,is_superblock=0,is_active=1,updated_at=NOW()");}
        if(db_column_exists('offer_blocks','structure_area_key')){$pdo->exec("UPDATE offer_blocks SET structure_area_key='warehouse_logistics' WHERE code='warehouse.logistics'");}
        if(!$exists->fetchColumn()){
            $category=(int)($pdo->query('SELECT id FROM offer_block_categories ORDER BY id LIMIT 1')->fetchColumn() ?: 1);
            $stmt=$pdo->prepare('INSERT INTO offer_blocks (category_id,code,name,description,block_type,group_code,sector_code,default_title,default_content,default_text_align,default_data_json,config_json,is_required,is_repeatable,sort_order,is_active,created_by,updated_by,created_at,updated_at) VALUES (:category,:code,:name,:description,:type,:group_code,:sector,:title,:content,:align,:data,:config,0,1,175,1,:uid1,:uid2,NOW(),NOW())');
            $stmt->execute([':category'=>$category,':code'=>'warehouse.logistics',':name'=>'Lagerlogistik',':description'=>'Strukturierter Baustein für Lagerstandort, Lagerfläche, Services, Kosten und Verfügbarkeit.',':type'=>'custom',':group_code'=>'warehouse_logistics',':sector'=>'warehouse',':title'=>'Lagerlogistik',':content'=>'',':align'=>'left',':data'=>json_encode(['editor'=>'warehouse_logistics','warehouse'=>[]],JSON_UNESCAPED_UNICODE),':config'=>json_encode(['editor'=>'warehouse_logistics'],JSON_UNESCAPED_UNICODE),':uid1'=>current_user_id(),':uid2'=>current_user_id()]);
            if(db_column_exists('offer_blocks','structure_area_key')){$pdo->exec("UPDATE offer_blocks SET structure_area_key='warehouse_logistics' WHERE code='warehouse.logistics'");}
        }
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$locations=offer_warehouse_location_rows_from_text((string)($_POST['locations'] ?? ''));$services=array_values(array_filter(array_map('trim',preg_split('/\R/u',(string)($_POST['services'] ?? '')) ?: [])));
            wenzel_offer_setting_save('warehouse_logistics_locations_json',json_encode($locations,JSON_UNESCAPED_UNICODE),'json','Lagerstandorte','Auswahlwerte für den Lagerlogistik-Baustein.');
            wenzel_offer_setting_save('warehouse_logistics_services_json',json_encode($services,JSON_UNESCAPED_UNICODE),'json','Lagerlogistik-Services','Checkbox-Services für den Lagerlogistik-Baustein.');
            foreach(['module_types_text'=>'Modularten','unit_options_text'=>'Einheiten','storage_types_text'=>'Lagerarten'] as $field=>$label){wenzel_offer_setting_save('warehouse_logistics_'.$field,trim((string)($_POST[$field] ?? '')),'text','Lagerlogistik '.$label,'Auswahlwerte für den Lagerlogistik-Baustein.');}
            redirect('/admin/settings/warehouse-logistics?saved=1');
        }
        echo $this->render('settings/warehouse-logistics',['locationsText'=>offer_warehouse_locations_settings_text(),'services'=>offer_warehouse_services(),'moduleTypesText'=>offer_warehouse_module_types_settings_text(),'unitOptionsText'=>offer_warehouse_unit_options_settings_text(),'storageTypesText'=>offer_warehouse_storage_types_settings_text()]);
    }

    public function offerValidation(): void
    {
        require_offers_ready();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$defaults=\App\Services\OfferValidationService::baseRuleDefaults();$action=trim((string)($_POST['action'] ?? 'save'));$save=[];
            foreach($defaults as $key=>$rule){
                if($action==='reset_defaults'){$save[$key]=['active'=>(int)$rule['active'],'level'=>(string)$rule['level']];continue;}
                $level=strtolower(trim((string)($_POST['level'][$key] ?? $rule['level'])));if(!in_array($level,['red','yellow'],true)){$level=(string)$rule['level'];}
                $save[$key]=['active'=>isset($_POST['active'][$key])?1:0,'level'=>$level];
            }
            wenzel_offer_setting_save('offer_validation_base_rules_json',json_encode($save,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'json','Angebotsprüfung: Grundprüfungen','Aktivierung und Schweregrad der globalen Angebots-Grundprüfungen.');
            Audit::log('settings.offer_validation.updated',current_user_id(),'settings','offer_validation',['action'=>$action,'rules'=>$save]);
            redirect('/admin/settings/offer-validation?saved=1');
        }
        $grouped=[];foreach(\App\Services\OfferValidationService::baseRules() as $key=>$rule){$grouped[(string)($rule['group'] ?? 'Sonstige')][$key]=$rule;}
        echo $this->render('settings/offer-validation',['groupedRules'=>$grouped]);
    }

    public function packageSizes(): void
    {
        require_offers_ready();require_offer_blocks_ready();require_freight_tariff_ready();$pdo=Database::pdo();wenzel_ensure_freight_pallet_short_label_column($pdo);
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$id=(int)($_POST['id'] ?? 0);$code=strtoupper(trim((string)($_POST['code'] ?? '')));$name=trim((string)($_POST['name'] ?? ''));
            if($code===''||$name===''){redirect('/admin/settings/package-sizes?error=missing');}
            $data=[':code'=>$code,':name'=>$name,':short_label'=>trim((string)($_POST['short_label'] ?? '')),':length_cm'=>($_POST['length_cm'] ?? '')!==''?(float)$_POST['length_cm']:null,':width_cm'=>($_POST['width_cm'] ?? '')!==''?(float)$_POST['width_cm']:null,':description'=>trim((string)($_POST['description'] ?? '')),':is_active'=>isset($_POST['is_active'])?1:0,':sort_order'=>(int)($_POST['sort_order'] ?? 100)];
            if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_pallet_types SET code=:code,name=:name,short_label=:short_label,length_cm=:length_cm,width_cm=:width_cm,description=:description,is_active=:is_active,sort_order=:sort_order,updated_at=NOW() WHERE id=:id')->execute($data);}
            else{$pdo->prepare('INSERT INTO freight_pallet_types (code,name,short_label,length_cm,width_cm,description,is_active,sort_order,created_at,updated_at) VALUES (:code,:name,:short_label,:length_cm,:width_cm,:description,:is_active,:sort_order,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),short_label=VALUES(short_label),length_cm=VALUES(length_cm),width_cm=VALUES(width_cm),description=VALUES(description),is_active=VALUES(is_active),sort_order=VALUES(sort_order),updated_at=NOW()')->execute($data);}
            redirect('/admin/settings/package-sizes?saved=1');
        }
        $edit=null;$editId=(int)($_GET['edit'] ?? 0);if($editId>0){$stmt=$pdo->prepare('SELECT * FROM freight_pallet_types WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        $form=$edit ?: ['id'=>0,'code'=>'','name'=>'','short_label'=>'','length_cm'=>'','width_cm'=>'','description'=>'','sort_order'=>100,'is_active'=>1];
        echo $this->render('settings/package-sizes',['form'=>$form,'rows'=>$pdo->query('SELECT * FROM freight_pallet_types ORDER BY is_active DESC,sort_order,name')->fetchAll()]);
    }

    public function sectors(): void
    {
        require_offers_ready();$pdo=Database::pdo();offer_block_sectors_schema_ensure();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action'] ?? 'save_sector');$original=offer_sector_code_from_name((string)($_POST['original_code'] ?? ''));
            if($action==='delete_sector'){if($original!==''){$pdo->prepare('UPDATE offer_block_sectors SET is_active=0,updated_at=NOW() WHERE code=:code')->execute([':code'=>$original]);}redirect('/admin/settings/sectors?saved=1');}
            $name=trim((string)($_POST['name'] ?? ''));$code=offer_sector_code_from_name((string)(trim((string)($_POST['code'] ?? '')) ?: $name));
            if($name===''||$code===''){redirect('/admin/settings/sectors?error=required');}
            try{
                if($original!==''&&$code!==$original){$check=$pdo->prepare('SELECT 1 FROM offer_block_sectors WHERE code=:code LIMIT 1');$check->execute([':code'=>$code]);if($check->fetchColumn()){redirect('/admin/settings/sectors?error=duplicate');}}
                $data=[':code'=>$code,':name'=>$name,':description'=>trim((string)($_POST['description'] ?? '')),':sort_order'=>(int)($_POST['sort_order'] ?? 100),':is_active'=>isset($_POST['is_active'])?1:0];
                if($original!==''){$data[':original_code']=$original;$pdo->prepare('UPDATE offer_block_sectors SET code=:code,name=:name,description=:description,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE code=:original_code')->execute($data);}
                else{$pdo->prepare('INSERT INTO offer_block_sectors (code,name,description,sort_order,is_active,created_at,updated_at) VALUES (:code,:name,:description,:sort_order,:is_active,NOW(),NOW())')->execute($data);}
            }catch(Throwable $e){error_log('sector save failed: '.$e->getMessage());redirect('/admin/settings/sectors?error=duplicate');}
            redirect('/admin/settings/sectors?saved=1');
        }
        $edit=['code'=>'','name'=>'','description'=>'','sort_order'=>100,'is_active'=>1];$editCode=offer_sector_code_from_name((string)($_GET['edit'] ?? ''));
        if($editCode!==''){$stmt=$pdo->prepare('SELECT * FROM offer_block_sectors WHERE code=:code LIMIT 1');$stmt->execute([':code'=>$editCode]);$edit=$stmt->fetch() ?: $edit;}
        echo $this->render('settings/code-catalog',['pageTitle'=>'Sparten','subtitle'=>'Zentrale Sparten für Bausteine, Leistungen und Angebotslogik.','description'=>'Diese Liste wird für Bausteine und die Leistungsdatenbasis verwendet.','basePath'=>'/admin/settings/sectors','entityLabel'=>'Sparte','edit'=>$edit,'rows'=>$pdo->query('SELECT * FROM offer_block_sectors ORDER BY is_active DESC,sort_order,name,code')->fetchAll(),'deleteAction'=>'delete_sector']);
    }

    public function serviceCategories(): void
    {
        require_offers_ready();$pdo=Database::pdo();offer_service_categories_schema_ensure();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action'] ?? 'save');$original=trim((string)($_POST['original_code'] ?? ''));
            if($action==='delete_category'&&$original!==''){$pdo->prepare('UPDATE offer_service_categories SET is_active=0,updated_at=NOW() WHERE code=:code')->execute([':code'=>$original]);redirect('/admin/settings/service-categories?saved=1');}
            $name=trim((string)($_POST['name'] ?? ''));if($name===''){redirect('/admin/settings/service-categories?error=name');}
            $code=offer_service_category_code_from_name((string)($_POST['code'] ?? $name)) ?: offer_service_category_code_from_name($name);
            $params=[':code'=>$code,':name'=>$name,':description'=>trim((string)($_POST['description'] ?? '')),':sort_order'=>(int)($_POST['sort_order'] ?? 100),':is_active'=>isset($_POST['is_active'])?1:0];
            if($original!==''&&$original!==$code){
                $check=$pdo->prepare('SELECT 1 FROM offer_service_categories WHERE code=:code LIMIT 1');$check->execute([':code'=>$code]);if($check->fetchColumn()){redirect('/admin/settings/service-categories?edit='.rawurlencode($original).'&error=code');}
                $params[':original_code']=$original;$pdo->prepare('UPDATE offer_service_categories SET code=:code,name=:name,description=:description,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE code=:original_code')->execute($params);
                $pdo->prepare('UPDATE offer_service_options SET category_code=:code WHERE category_code=:original_code')->execute([':code'=>$code,':original_code'=>$original]);
                if(db_column_exists('offer_service_options','category_codes_json')){
                    $rows=$pdo->prepare('SELECT id,category_code,category_codes_json FROM offer_service_options WHERE category_code=:original_code OR category_codes_json LIKE :needle');$rows->execute([':original_code'=>$original,':needle'=>'%"'.$original.'"%']);
                    $update=$pdo->prepare('UPDATE offer_service_options SET category_code=:category_code,category_codes_json=:category_codes_json WHERE id=:id');
                    foreach($rows->fetchAll() as $row){$decoded=json_decode((string)($row['category_codes_json']??''),true);$raw=is_array($decoded)?$decoded:(preg_split('/[,;\s]+/u',(string)($row['category_codes_json']??''))?:[]);if(!$raw&&trim((string)($row['category_code']??''))!==''){$raw=[(string)$row['category_code']];}$codes=array_values(array_unique(array_filter(array_map(static fn($value): string=>trim((string)$value)===$original?$code:trim((string)$value),$raw))));$update->execute([':category_code'=>($codes[0]??'')!==''?$codes[0]:null,':category_codes_json'=>json_encode($codes,JSON_UNESCAPED_UNICODE),':id'=>(int)$row['id']]);}
                }
            }elseif($original!==''){$params[':original_code']=$original;$pdo->prepare('UPDATE offer_service_categories SET code=:code,name=:name,description=:description,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE code=:original_code')->execute($params);}
            else{$pdo->prepare('INSERT INTO offer_service_categories (code,name,description,sort_order,is_active,created_at,updated_at) VALUES (:code,:name,:description,:sort_order,:is_active,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),sort_order=VALUES(sort_order),is_active=VALUES(is_active),updated_at=NOW()')->execute($params);}
            redirect('/admin/settings/service-categories?saved=1');
        }
        $edit=['code'=>'','name'=>'','description'=>'','sort_order'=>100,'is_active'=>1];$editCode=trim((string)($_GET['edit'] ?? ''));if($editCode!==''){$stmt=$pdo->prepare('SELECT * FROM offer_service_categories WHERE code=:code LIMIT 1');$stmt->execute([':code'=>$editCode]);$edit=$stmt->fetch() ?: $edit;}
        echo $this->render('settings/code-catalog',['pageTitle'=>'Leistungskategorien','subtitle'=>'Kategorien für zentrale Leistungen wie Stückgut, LTL und FTL.','description'=>'Kategorien steuern die Sichtbarkeit zentraler Leistungen in speziellen Baustein-Kontexten.','basePath'=>'/admin/settings/service-categories','entityLabel'=>'Kategorie','edit'=>$edit,'rows'=>$pdo->query('SELECT * FROM offer_service_categories ORDER BY is_active DESC,sort_order,name')->fetchAll(),'deleteAction'=>'delete_category']);
    }

    public function offerStatuses(): void
    {
        require_offers_ready();$pdo=Database::pdo();wenzel_offer_waiting_approval_status_schema_ensure($pdo);wenzel_ensure_offer_statuses_seeded();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$keys=(array)($_POST['status_key']??[]);$labels=(array)($_POST['label']??[]);$sorts=(array)($_POST['sort_order']??[]);$active=(array)($_POST['is_active']??[]);$final=(array)($_POST['is_final']??[]);$customer=(array)($_POST['reminder_customer_enabled']??[]);$sales=(array)($_POST['reminder_sales_enabled']??[]);
            $stmt=$pdo->prepare('INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at) VALUES (:key,:label,:sort,:active,:final,:customer,:sales,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),sort_order=VALUES(sort_order),is_active=VALUES(is_active),is_final=VALUES(is_final),reminder_customer_enabled=VALUES(reminder_customer_enabled),reminder_sales_enabled=VALUES(reminder_sales_enabled),updated_at=NOW()');
            for($i=0,$max=max(count($keys),count($labels));$i<$max;$i++){$key=wenzel_offer_status_key((string)($keys[$i]??''));$label=trim((string)($labels[$i]??''));if($key===''&&$label!==''){$key=wenzel_offer_status_key($label);}if($key===''||$label===''){continue;}$stmt->execute([':key'=>$key,':label'=>$label,':sort'=>max(0,(int)($sorts[$i]??(($i+1)*10))),':active'=>isset($active[$i])?1:0,':final'=>isset($final[$i])?1:0,':customer'=>isset($customer[$i])?1:0,':sales'=>isset($sales[$i])?1:0]);}
            $ids=(array)($_POST['rejection_reason_id']??[]);$reasonLabels=(array)($_POST['rejection_reason_label']??[]);$reasonSorts=(array)($_POST['rejection_reason_sort']??[]);$reasonActive=(array)($_POST['rejection_reason_active']??[]);$update=$pdo->prepare('UPDATE offer_rejection_reasons SET label=:label,sort_order=:sort,is_active=:active,updated_at=NOW() WHERE id=:id');$insert=$pdo->prepare('INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at) VALUES (:label,:sort,:active,NOW(),NOW())');
            for($i=0,$max=max(count($ids),count($reasonLabels));$i<$max;$i++){$id=(int)($ids[$i]??0);$label=trim((string)($reasonLabels[$i]??''));if($label===''){continue;}$data=[':label'=>$label,':sort'=>max(0,(int)($reasonSorts[$i]??(($i+1)*10))),':active'=>isset($reasonActive[$i])?1:0];if($id>0){$data[':id']=$id;$update->execute($data);}else{$insert->execute($data);}}
            redirect('/admin/settings/offer-statuses?saved=1');
        }
        echo $this->render('settings/offer-statuses',['rows'=>$pdo->query('SELECT * FROM offer_statuses ORDER BY sort_order,label')->fetchAll(),'rejectionReasons'=>wenzel_offer_rejection_reasons($pdo,false)]);
    }

    public function offerScopedFreightNotice(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
        }
        echo $this->render('settings/offer-scoped-freight-notice');
    }

    public function textTemplates(): void
    {
        require_offers_ready();require_offer_blocks_ready();$pdo=Database::pdo();
        if(!offer_text_templates_ready()){echo $this->render('settings/migration-required',['title'=>'Mustertexte noch nicht installiert','subtitle'=>'Die Mustertexte benötigen ein Datenbankupdate.','migration'=>'047_text_templates_variables_alignment.sql']);return;}
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action']??'save_template');$id=(int)($_POST['id']??0);
            if($action==='delete_template'){if($id>0){$pdo->prepare('UPDATE offer_text_templates SET is_active=0,updated_by=:user,updated_at=NOW() WHERE id=:id')->execute([':user'=>current_user_id(),':id'=>$id]);}redirect('/admin/settings/text-templates?saved=1');}
            if($action==='apply_justify_existing_texts'){$blocks=offer_apply_text_align_to_default_blocks(null,'justify');$instances=offer_apply_text_align_to_existing_offer_instances(null,'justify');Audit::log('offer.text_align.bulk_justify',current_user_id(),'offer_text_settings','bulk',['blocks'=>$blocks,'instances'=>$instances]);redirect('/admin/settings/text-templates?saved=1&bulk_justify=1&blocks='.$blocks.'&instances='.$instances);}
            $freight=trim((string)($_POST['freight_type']??'general'));if(!array_key_exists($freight,offer_text_template_freight_types())){$freight='general';}$blockId=(int)($_POST['block_id']??0);
            $params=[':block_id'=>$blockId>0?$blockId:null,':title'=>trim((string)($_POST['title']??''))?:'Neuer Mustertext',':freight_type'=>$freight,':content'=>trim((string)($_POST['content']??'')),':text_align'=>offer_normalize_text_align($_POST['text_align']??'left'),':is_default'=>isset($_POST['is_default'])?1:0,':is_active'=>isset($_POST['is_active'])?1:0,':sort_order'=>(int)($_POST['sort_order']??100),':updated_by'=>current_user_id()];
            if($id>0){$params[':id']=$id;$pdo->prepare('UPDATE offer_text_templates SET block_id=:block_id,title=:title,freight_type=:freight_type,content=:content,text_align=:text_align,is_default=:is_default,is_active=:is_active,sort_order=:sort_order,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute($params);}
            else{$params[':created_by']=current_user_id();$pdo->prepare('INSERT INTO offer_text_templates (block_id,title,freight_type,content,text_align,is_default,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:block_id,:title,:freight_type,:content,:text_align,:is_default,:is_active,:sort_order,:created_by,:updated_by,NOW(),NOW())')->execute($params);$id=(int)$pdo->lastInsertIdForTable('offer_text_templates');}
            redirect('/admin/settings/text-templates?edit='.$id.'&saved=1');
        }
        $edit=null;$editId=(int)($_GET['edit']??0);if($editId>0){$stmt=$pdo->prepare('SELECT * FROM offer_text_templates WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}$form=$edit?:['id'=>0,'block_id'=>0,'title'=>'','freight_type'=>'general','content'=>'','text_align'=>'justify','is_default'=>0,'is_active'=>1,'sort_order'=>100];
        echo $this->render('settings/text-templates',['edit'=>$edit,'form'=>$form,'freightTypes'=>offer_text_template_freight_types(),'alignments'=>offer_allowed_text_aligns(),'blocks'=>$pdo->query('SELECT id,name,code FROM offer_blocks WHERE is_active=1 ORDER BY sort_order,name')->fetchAll(),'rows'=>$pdo->query('SELECT t.*,b.name AS block_name,b.code AS block_code FROM offer_text_templates t LEFT JOIN offer_blocks b ON b.id=t.block_id ORDER BY t.is_active DESC,t.freight_type,t.sort_order,t.title')->fetchAll()]);
    }

    public function intermodalTerminals(): void
    {
        require_offers_ready();$pdo=Database::pdo();offer_intermodal_schema_ensure($pdo);
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$id=(int)($_POST['id']??0);
            if(($_POST['action']??'')==='delete'){if($id<=0){redirect('/admin/settings/intermodal-terminals?error=delete');}try{$stmt=$pdo->prepare('SELECT name FROM offer_intermodal_terminals WHERE id=:id');$stmt->execute([':id'=>$id]);$name=(string)($stmt->fetchColumn()?:'');$pdo->prepare('DELETE FROM offer_intermodal_terminals WHERE id=:id LIMIT 1')->execute([':id'=>$id]);Audit::log('intermodal_terminal.deleted',current_user_id(),'offer_intermodal_terminals',(string)$id,['name'=>$name]);redirect('/admin/settings/intermodal-terminals?deleted=1');}catch(Throwable $e){error_log('intermodal terminal delete failed: '.$e->getMessage());redirect('/admin/settings/intermodal-terminals?error=delete');}}
            $name=trim((string)($_POST['name']??''));$code=trim((string)($_POST['code']??''))?:offer_sector_code_from_name($name);$direction=trim((string)($_POST['direction']??'both'));if(!isset(offer_intermodal_direction_options()[$direction])){$direction='both';}if($name===''){redirect('/admin/settings/intermodal-terminals?error=required');}
            $decimal=static fn(string $value): ?float=>is_numeric(str_replace(',','.',$value))?(float)str_replace(',','.',$value):null;
            $params=[':code'=>$code,':name'=>$name,':direction'=>$direction,':street'=>trim((string)($_POST['street']??'')),':zip'=>trim((string)($_POST['zip']??'')),':city'=>trim((string)($_POST['city']??'')),':country_code'=>strtoupper(substr(trim((string)($_POST['country_code']??'')),0,5)),':latitude'=>$decimal(trim((string)($_POST['latitude']??''))),':longitude'=>$decimal(trim((string)($_POST['longitude']??''))),':notes'=>trim((string)($_POST['notes']??'')),':sort_order'=>(int)($_POST['sort_order']??100),':is_active'=>isset($_POST['is_active'])?1:0];
            try{$check=$pdo->prepare('SELECT 1 FROM offer_intermodal_terminals WHERE code=:code'.($id>0?' AND id<>:id':'').' LIMIT 1');$checkParams=[':code'=>$code];if($id>0){$checkParams[':id']=$id;}$check->execute($checkParams);if($check->fetchColumn()){redirect('/admin/settings/intermodal-terminals?error=duplicate');}if($id>0){$params[':id']=$id;$pdo->prepare('UPDATE offer_intermodal_terminals SET code=:code,name=:name,direction=:direction,street=:street,zip=:zip,city=:city,country_code=:country_code,latitude=:latitude,longitude=:longitude,notes=:notes,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE id=:id')->execute($params);}else{$pdo->prepare('INSERT INTO offer_intermodal_terminals (code,name,direction,street,zip,city,country_code,latitude,longitude,notes,sort_order,is_active,created_at,updated_at) VALUES (:code,:name,:direction,:street,:zip,:city,:country_code,:latitude,:longitude,:notes,:sort_order,:is_active,NOW(),NOW())')->execute($params);}}catch(Throwable $e){error_log('intermodal terminal save failed: '.$e->getMessage());redirect('/admin/settings/intermodal-terminals?error=save');}redirect('/admin/settings/intermodal-terminals?saved=1');
        }
        $edit=null;$editId=(int)($_GET['edit']??0);if($editId>0){$stmt=$pdo->prepare('SELECT * FROM offer_intermodal_terminals WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        echo $this->render('settings/intermodal-terminals',['edit'=>$edit,'rows'=>$pdo->query('SELECT * FROM offer_intermodal_terminals ORDER BY is_active DESC,sort_order,name')->fetchAll(),'directions'=>offer_intermodal_direction_options(),'countries'=>offer_intermodal_country_options()]);
    }

    public function offerStructure(): void
    {
        require_offers_ready();$pdo=Database::pdo();\App\Services\OfferStructureService::rulesSchemaEnsure($pdo);
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();
            if(isset($_POST['move_rule'])){[$id,$direction]=array_pad(explode(':',(string)$_POST['move_rule'],2),2,'');$moved=\App\Services\OfferStructureService::ruleMove($pdo,(int)$id,strtolower(trim($direction)));Audit::log('settings.offer_structure.moved',current_user_id(),'settings','offer_structure',['id'=>(int)$id,'move'=>$direction,'moved'=>$moved]);redirect('/admin/settings/offer-structure?saved=1');}
            if(($_POST['action']??'')==='reset_defaults'){\App\Services\OfferStructureService::rulesResetDefaults($pdo);Audit::log('settings.offer_structure.reset_defaults',current_user_id(),'settings','offer_structure',[]);redirect('/admin/settings/offer-structure?saved=1');}
            $ids=(array)($_POST['rule_id']??[]);$labels=(array)($_POST['label']??[]);$parents=(array)($_POST['parent_key']??[]);$orders=(array)($_POST['sort_order']??[]);$numbering=(array)($_POST['numbering_enabled']??[]);$super=(array)($_POST['is_superblock']??[]);$active=(array)($_POST['is_active']??[]);
            $update=$pdo->prepare('UPDATE offer_structure_rules SET label=:label,parent_key=:parent,sort_order=:sort,numbering_enabled=:numbering,is_superblock=:super,is_active=:active,updated_at=NOW() WHERE id=:id');
            foreach($ids as $index=>$rawId){$id=(int)$rawId;if($id<=0)continue;$label=trim((string)($labels[$index]??''));$parent=trim((string)($parents[$index]??''));$update->execute([':label'=>$label?:'Bereich '.$id,':parent'=>$parent?:null,':sort'=>(int)($orders[$index]??100),':numbering'=>isset($numbering[$index])?1:0,':super'=>isset($super[$index])?1:0,':active'=>isset($active[$index])?1:0,':id'=>$id]);}
            if(trim((string)($_POST['new_area_key']??''))!==''){$key=trim((string)preg_replace('/[^a-z0-9_]/','_',strtolower(trim((string)$_POST['new_area_key']))),'_');if($key!==''){$label=trim((string)($_POST['new_label']??$key));$parent=trim((string)($_POST['new_parent_key']??''));$pdo->prepare('INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) VALUES (:key,:label,:parent,:sort,1,0,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),parent_key=VALUES(parent_key),sort_order=VALUES(sort_order),updated_at=NOW()')->execute([':key'=>$key,':label'=>$label?:$key,':parent'=>$parent?:null,':sort'=>(int)($_POST['new_sort_order']??100)]);}}
            \App\Services\OfferStructureService::rulesNormalizeHierarchy($pdo);
            \App\Services\OfferStructureService::rules(true);Audit::log('settings.offer_structure.updated',current_user_id(),'settings','offer_structure',[]);redirect('/admin/settings/offer-structure?saved=1');
        }
        \App\Services\OfferStructureService::rulesNormalizeHierarchy($pdo);
        $rules=$pdo->query('SELECT * FROM offer_structure_rules ORDER BY sort_order,id')->fetchAll()?:[];$parents=array_values(array_filter($rules,static fn(array $rule): bool=>(int)($rule['is_superblock']??0)===1));
        echo $this->render('settings/offer-structure',['rules'=>$rules,'parentOptions'=>$parents]);
    }

    public function zoneModels(): void
    {
        require_offers_ready();require_freight_tariff_ready();$pdo=Database::pdo();$tablesReady=db_table_exists($pdo,'freight_zone_model_zones')&&db_table_exists($pdo,'freight_zone_model_plz_ranges');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action']??'');
            if($action==='save_zone_model'){$id=(int)($_POST['id']??0);$country=strtoupper(substr(trim((string)($_POST['country_code']??'AT')),0,2))?:'AT';$name=trim((string)($_POST['name']??''));if($name==='')redirect('/admin/settings/zone-models?error=missing_name');$data=[':country'=>$country,':name'=>$name,':sender'=>trim((string)($_POST['sender_location_label']??''))?:null,':description'=>trim((string)($_POST['description']??''))?:null,':parcel'=>isset($_POST['is_parcel_shipping'])?1:0,':active'=>isset($_POST['is_active'])?1:0,':sort'=>(int)($_POST['sort_order']??100),':user'=>current_user_id()];if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_zone_models SET country_code=:country,name=:name,sender_location_label=:sender,description=:description,is_parcel_shipping=:parcel,is_active=:active,sort_order=:sort,updated_by=:user,updated_at=NOW() WHERE id=:id')->execute($data);}else{$data[':created']=$data[':user'];$pdo->prepare('INSERT INTO freight_zone_models (country_code,name,sender_location_label,description,is_parcel_shipping,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:country,:name,:sender,:description,:parcel,:active,:sort,:created,:user,NOW(),NOW())')->execute($data);}redirect('/admin/settings/zone-models?saved=1&country='.urlencode($country));}
            if($action==='toggle_zone_model'){$pdo->prepare('UPDATE freight_zone_models SET is_active=IF(is_active=1,0,1),updated_by=:user,updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0),':user'=>current_user_id()]);redirect('/admin/settings/zone-models?saved=1');}
            if($action==='save_model_zone'&&$tablesReady){$modelId=(int)($_POST['zone_model_id']??0);$id=(int)($_POST['id']??0);$data=[':model'=>$modelId,':number'=>(int)($_POST['zone_number']??1),':name'=>trim((string)($_POST['zone_name']??'')),':description'=>trim((string)($_POST['description']??''))?:null,':sort'=>(int)($_POST['sort_order']??100)];if($modelId<=0||$data[':name']==='')redirect('/admin/settings/zone-models?edit='.$modelId.'&error=zone');if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_zone_model_zones SET zone_model_id=:model,zone_number=:number,zone_name=:name,description=:description,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute($data);}else{$pdo->prepare('INSERT INTO freight_zone_model_zones (zone_model_id,zone_number,zone_name,description,sort_order,created_at,updated_at) VALUES (:model,:number,:name,:description,:sort,NOW(),NOW())')->execute($data);}redirect('/admin/settings/zone-models?edit='.$modelId.'&saved=1#zones');}
            if($action==='save_model_range'&&$tablesReady){$modelId=(int)($_POST['zone_model_id']??0);$id=(int)($_POST['id']??0);$data=[':zone'=>(int)($_POST['zone_id']??0),':from'=>trim((string)($_POST['plz_from']??'')),':to'=>trim((string)($_POST['plz_to']??'')),':label'=>trim((string)($_POST['label']??''))?:null,':sort'=>(int)($_POST['sort_order']??100)];if($modelId<=0||$data[':zone']<=0||$data[':from']===''||$data[':to']==='')redirect('/admin/settings/zone-models?edit='.$modelId.'&error=range');if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_zone_model_plz_ranges SET zone_id=:zone,plz_from=:from,plz_to=:to,label=:label,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute($data);}else{$pdo->prepare('INSERT INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:from,:to,:label,:sort,NOW(),NOW())')->execute($data);}redirect('/admin/settings/zone-models?edit='.$modelId.'&saved=1#ranges');}
        }
        $search=trim((string)($_GET['q']??''));$country=strtoupper(substr(trim((string)($_GET['country']??'')),0,2));$editId=(int)($_GET['edit']??0);$modelId=(int)($_GET['model_id']??0);
        if(($_GET['download']??'')==='xlsx'){if(!$tablesReady){http_response_code(409);echo 'Zonenmodell-Export benötigt die erweiterten Tabellen.';return;}wenzel_xlsx_download('zonenmodelle-'.date('Ymd').'.xlsx',wenzel_zone_models_export_rows($pdo,$country,$search,$modelId));}
        $where=[];$params=[];if($country!==''){$where[]='zm.country_code=:country';$params[':country']=$country;}if($search!==''){$where[]='(zm.name LIKE :search OR zm.sender_location_label LIKE :search OR zm.description LIKE :search)';$params[':search']='%'.$search.'%';}$join=$tablesReady?'LEFT JOIN freight_zone_model_zones z ON z.zone_model_id=zm.id':'';$stmt=$pdo->prepare('SELECT zm.*,'.($tablesReady?'COUNT(DISTINCT z.id)':'0').' AS zone_count FROM freight_zone_models zm '.$join.' '.($where?'WHERE '.implode(' AND ',$where):'').' GROUP BY zm.id ORDER BY zm.country_code,zm.sort_order,zm.name LIMIT 300');$stmt->execute($params);
        $edit=['id'=>0,'country_code'=>$country?:'AT','name'=>'','sender_location_label'=>'','description'=>'','is_parcel_shipping'=>0,'sort_order'=>100,'is_active'=>1];if($editId>0){$query=$pdo->prepare('SELECT * FROM freight_zone_models WHERE id=:id');$query->execute([':id'=>$editId]);$edit=$query->fetch()?:$edit;}
        $zones=$ranges=[];$zoneEdit=['id'=>0,'zone_number'=>1,'zone_name'=>'','description'=>'','sort_order'=>100];$rangeEdit=['id'=>0,'zone_id'=>0,'plz_from'=>'','plz_to'=>'','label'=>'','sort_order'=>100];if($editId>0&&$tablesReady){$query=$pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE zone_model_id=:id ORDER BY sort_order,zone_number');$query->execute([':id'=>$editId]);$zones=$query->fetchAll();$rangeEdit['zone_id']=$zones[0]['id']??0;$zoneEditId=(int)($_GET['zone_edit']??0);if($zoneEditId>0){$query=$pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE id=:id AND zone_model_id=:model');$query->execute([':id'=>$zoneEditId,':model'=>$editId]);$zoneEdit=$query->fetch()?:$zoneEdit;}$query=$pdo->prepare('SELECT r.*,z.zone_number,z.zone_name FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE z.zone_model_id=:id ORDER BY z.sort_order,r.sort_order,r.plz_from');$query->execute([':id'=>$editId]);$ranges=$query->fetchAll();$rangeEditId=(int)($_GET['range_edit']??0);if($rangeEditId>0){$query=$pdo->prepare('SELECT r.* FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE r.id=:id AND z.zone_model_id=:model');$query->execute([':id'=>$rangeEditId,':model'=>$editId]);$rangeEdit=$query->fetch()?:$rangeEdit;}}
        echo $this->render('settings/zone-models',['countries'=>$pdo->query('SELECT country_code,name FROM freight_countries WHERE is_active=1 ORDER BY name')->fetchAll(),'models'=>$stmt->fetchAll(),'edit'=>$edit,'editId'=>$editId,'country'=>$country,'search'=>$search,'tablesReady'=>$tablesReady,'zones'=>$zones,'ranges'=>$ranges,'zoneEdit'=>$zoneEdit,'rangeEdit'=>$rangeEdit]);
    }

    public function zoneModelImport(): void
    {
        require_offers_ready();require_freight_tariff_ready();$pdo=Database::pdo();
        $service=new ZoneModelImportService();$raw=(string)($_POST['clipboard_data']??'');$country=strtoupper(substr(trim((string)($_POST['country_code']??'')),0,2));$preview=null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$preview=$service->parse($raw,$country);
            if(($_POST['action']??'')==='import'&& !$preview['errors']){
                $name=trim((string)($_POST['zone_model_name']??''));$mode=(string)($_POST['import_mode']??'new');$existingId=(int)($_POST['existing_zone_model_id']??0);
                if($name===''){$preview['errors'][]='Bezeichnung des Zonenmodells fehlt.';}
                if(!in_array($mode,['new','merge','replace'],true)){$preview['errors'][]='Ungültiger Importmodus.';}
                if($mode!=='new'&&$existingId<=0){$preview['errors'][]='Bitte ein bestehendes Zonenmodell auswählen.';}
                if(!$preview['errors']){
                    try{$modelId=$service->import($pdo,$preview,$name,trim((string)($_POST['sender_location_label']??'')),$mode,$existingId,current_user_id());redirect('/admin/settings/zone-models?edit='.$modelId.'&saved=1');}
                    catch(Throwable $e){$preview['errors'][]='Import fehlgeschlagen: '.$e->getMessage();}
                }
            }
        }
        echo $this->render('settings/zone-model-import',['raw'=>$raw,'country'=>$country,'preview'=>$preview,'countries'=>$pdo->query('SELECT country_code,name FROM freight_countries WHERE is_active=1 ORDER BY name')->fetchAll(),'models'=>$pdo->query('SELECT id,country_code,name FROM freight_zone_models ORDER BY country_code,name')->fetchAll()]);
    }

    public function freightTemplate(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        require_offers_ready();
        require_freight_tariff_ready();
        $pdo = Database::pdo();
        wenzel_ensure_freight_pallet_height_column($pdo);
        wenzel_ensure_freight_pallet_short_label_column($pdo);

        $offerId = (int)($_GET['offer_id'] ?? 0);
        $blockInstanceId = (int)($_GET['block_instance_id'] ?? 0);
        $selectedZoneModelId = (int)($_GET['template_zone_model_id'] ?? 0);
        $selectedLoadUnit = trim((string)($_GET['template_load_unit_code'] ?? ''));
        $priceRows = max(1, min(200, (int)($_GET['template_price_rows'] ?? 10)));
        $weightTiers = isset($_GET['template_weight_tiers']);

        if ((string)($_GET['download'] ?? '') === 'xlsx') {
            try {
                if ($selectedLoadUnit === '') { throw new RuntimeException('Bitte ein Lademittel auswählen.'); }
                $templateLoadStmt = $pdo->prepare('SELECT code FROM freight_pallet_types WHERE code=:code AND is_active=1 LIMIT 1');
                $templateLoadStmt->execute([':code'=>$selectedLoadUnit]);
                $selectedLoadUnit = (string)($templateLoadStmt->fetchColumn() ?: '');
                if ($selectedLoadUnit === '') { throw new RuntimeException('Bitte ein gültiges aktives Lademittel auswählen.'); }
                [$templateMatrixRows, $templateModel, $templateZoneCount] = wenzel_freight_matrix_template_rows(
                    $pdo,
                    $selectedZoneModelId,
                    $selectedLoadUnit,
                    $priceRows,
                    $weightTiers
                );
                $fileModelName = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim((string)($templateModel['name'] ?? ('modell_'.$selectedZoneModelId)))) ?: ('modell_'.$selectedZoneModelId);
                $filename = 'frachtmatrix_vorlage_'.strtoupper((string)($templateModel['country_code'] ?? 'AT')).'_'.$fileModelName.'_'.$templateZoneCount.'_zonen_'.$selectedLoadUnit.($weightTiers ? '_gewichtsstaffeln' : '').'.xlsx';
                wenzel_xlsx_download($filename, $templateMatrixRows);
            } catch (Throwable $e) {
                $downloadError = $e->getMessage();
            }
        }

        $zoneModels = [];
        if (db_table_exists($pdo, 'freight_zone_models') && db_table_exists($pdo, 'freight_zone_model_zones')) {
            $zoneModels = $pdo->query('SELECT zm.id,zm.country_code,zm.name,zm.sender_location_label,COUNT(DISTINCT z.id) AS zone_count FROM freight_zone_models zm LEFT JOIN freight_zone_model_zones z ON z.zone_model_id=zm.id WHERE zm.is_active=1 GROUP BY zm.id HAVING zone_count>0 ORDER BY zm.country_code,zm.sort_order,zm.name,zm.id')->fetchAll() ?: [];
        }
        $palletTypes = db_table_exists($pdo, 'freight_pallet_types')
            ? ($pdo->query('SELECT code,name,short_label FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order,name,code')->fetchAll() ?: [])
            : [];
        if ($selectedLoadUnit === '' && $palletTypes) {
            $selectedLoadUnit = trim((string)($palletTypes[0]['code'] ?? ''));
        }

        echo $this->render('offers/freight-template', get_defined_vars());
    }

    public function freight(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); require_offers_ready(); require_offer_blocks_ready(); require_freight_tariff_ready(); $pdo=Database::pdo(); wenzel_ensure_freight_pallet_height_column($pdo); wenzel_freight_offer_matrix_tables_ensure($pdo);
        try {

        $offerId = (int)($_GET['offer_id'] ?? $_POST['offer_id'] ?? 0);
        $blockInstanceId = (int)($_GET['block_instance_id'] ?? $_POST['block_instance_id'] ?? 0);
        $lineId = (int)($_GET['line_id'] ?? $_POST['line_id'] ?? 0);

        // v1135: Kontext für die Matrix-Übernahme robust rekonstruieren.
        // In einzelnen Browser-/Markup-Konstellationen kann ein POST aus dem Frachtkosten-Baustein
        // ohne Hidden-Felder bei /admin/offers/freight landen. Dann darf nicht die globale
        // Frachtkosten-Hinweisseite erscheinen, sondern der Angebotskontext wird aus dem Referrer
        // übernommen. Die spätere Detailprüfung stellt weiterhin sicher, dass Angebot und Baustein
        // tatsächlich zusammengehören.
        if ($offerId <= 0) {
            $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
            if ($ref !== '') {
                $refParts = parse_url($ref);
                $refPath = (string)($refParts['path'] ?? '');
                $refQuery = [];
                parse_str((string)($refParts['query'] ?? ''), $refQuery);
                if (in_array(rtrim($refPath, '/'), ['/admin/offers/block-edit', '/admin/offers/freight'], true)) {
                    $offerId = (int)($refQuery['offer_id'] ?? 0);
                    if ($blockInstanceId <= 0) {
                        $blockInstanceId = (int)($refQuery['block_instance_id'] ?? ($refQuery['id'] ?? 0));
                    }
                } elseif (rtrim($refPath, '/') === '/admin/offers/show') {
                    $offerId = (int)($refQuery['id'] ?? 0);
                }
            }
        }

        if ($offerId <= 0) {
            page_start('Frachtkosten', 'Bitte zuerst ein Angebot auswählen. Die Frachtkosten-Matrix ist immer einem konkreten Angebot und optional einem Frachtkosten-Baustein zugeordnet.');
            echo '<div class="w-actionbar"><div><h2 class="w-card-title">Frachtkosten / Matrix laden</h2><p class="w-card-subtitle">Diese Seite benötigt eine Angebots-ID. Öffne zuerst ein Angebot und dort den Baustein „Frachtkosten“.</p></div><div class="w-actions"><a class="uk-button w-primary" href="/admin/offers"><span uk-icon="list"></span> Angebote öffnen</a><a class="uk-button uk-button-default" href="/admin/offers/tariff-matrix"><span uk-icon="table"></span> Tarifmatrix verwalten</a></div></div>';
            echo '<div class="uk-alert-warning" uk-alert><h3>Kein Angebot ausgewählt</h3><p>Die Frachtkosten können nicht global bearbeitet werden, weil jede eingefügte Matrix einem Angebot und bei Bedarf einem Baustein zugeordnet wird.</p></div>';
            try {
                $recentOffers = $pdo->query('SELECT o.id, o.offer_number, o.offer_date, c.name AS customer_name FROM offers o LEFT JOIN customers c ON c.id=o.customer_id ORDER BY o.id DESC LIMIT 10')->fetchAll();
                if ($recentOffers) {
                    echo '<div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title">Letzte Angebote</h3><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Angebot</th><th>Kunde</th><th>Datum</th><th></th></tr></thead><tbody>';
                    foreach ($recentOffers as $ro) {
                        echo '<tr><td><strong>'.e((string)($ro['offer_number'] ?: '#'.$ro['id'])).'</strong></td><td>'.e((string)($ro['customer_name'] ?? '')).'</td><td>'.e((string)($ro['offer_date'] ?? '')).'</td><td><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/show?id='.(int)$ro['id'].'">Angebot öffnen</a></td></tr>';
                    }
                    echo '</tbody></table></div></div>';
                }
            } catch (Throwable $ignore) {
                echo '<p class="w-small w-muted">Die Angebotsliste konnte nicht geladen werden.</p>';
            }
            page_end();
            exit;
        }

        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id');
        $stmt->execute([':id'=>$offerId]);
        $offer = $stmt->fetch();
        if (!$offer) {
            page_start('Angebot nicht gefunden', 'Die Frachtkosten-Seite wurde mit einer ungültigen Angebots-ID geöffnet.');
            echo '<div class="uk-alert-warning" uk-alert><h3>Angebot nicht gefunden</h3><p>Für die angegebene Angebots-ID existiert kein Angebot.</p></div>';
            echo '<p><a class="uk-button w-primary" href="/admin/offers">Angebote öffnen</a> <a class="uk-button uk-button-default" href="/admin/offers/tariff-matrix">Tarifmatrix verwalten</a></p>';
            page_end();
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { wenzel_handle_sent_edit_unlock_param($pdo, $offerId); }
        if (wenzel_offer_block_edit_locked($pdo, $offerId)) {
            wenzel_offer_block_lock_page($offerId);
        }

        if ($blockInstanceId > 0) {
            $stmt = $pdo->prepare('SELECT id FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
            $stmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
            if (!$stmt->fetchColumn()) {
                $blockInstanceId = 0;
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            (new \App\Services\OfferFreightSaveService())->handle($pdo, $offerId, $blockInstanceId, $lineId);
        }

        $recipientCountry = offer_destination_recipient_country_for_freight_block((int)$offerId, (int)$blockInstanceId);
        $sets = $pdo->query('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.is_active=1 ORDER BY s.is_default DESC, s.country_code, zm.sort_order, zm.name, s.pallet_type_name, s.max_weight_from_kg, s.max_weight_to_kg, s.name')->fetchAll();
        $sets = offer_filter_freight_sets_by_destination_country($sets, $recipientCountry);
        $selectedSetId = (int)($_GET['tariff_set_id'] ?? 0);
        $hasMatrixFilterInput = array_key_exists('country_code', $_GET) || array_key_exists('zone_model_id', $_GET) || array_key_exists('pallet_type_code', $_GET);
        $selectedCountry = strtoupper(trim((string)($_GET['country_code'] ?? '')));
        $selectedZoneModel = trim((string)($_GET['zone_model_id'] ?? ''));
        $selectedPallet = trim((string)($_GET['pallet_type_code'] ?? ''));

        if ($selectedSetId <= 0 && $lineId > 0) {
            $stmt=$pdo->prepare('SELECT tariff_set_id FROM offer_freight_tariff_lines WHERE id=:id AND offer_id=:offer_id');
            $stmt->execute([':id'=>$lineId, ':offer_id'=>$offerId]);
            $selectedSetId = (int)$stmt->fetchColumn();
        }

        $countryOptions = [];
        try { $countryOptions = country_options(true); } catch (Throwable) { $countryOptions = []; }
        foreach ($sets as $s) {
            $cc = strtoupper(trim((string)($s['country_code'] ?? '')));
            if ($cc !== '' && !isset($countryOptions[$cc])) { $countryOptions[$cc] = $cc; }
        }
        if ($recipientCountry !== '') {
            $countryOptions = isset($countryOptions[$recipientCountry]) ? [$recipientCountry => $countryOptions[$recipientCountry]] : [$recipientCountry => offer_destination_country_label($recipientCountry)];
        }
        if ($recipientCountry !== '') { $selectedCountry = $recipientCountry; }
        if ($selectedCountry === '') {
            if ($selectedSetId > 0) {
                foreach ($sets as $s) { if ((int)$s['id'] === $selectedSetId) { $selectedCountry = strtoupper((string)$s['country_code']); break; } }
            }
            if ($selectedCountry === '' && $countryOptions) { $selectedCountry = (string)array_key_first($countryOptions); }
            if ($selectedCountry === '' && $sets) { $selectedCountry = strtoupper((string)$sets[0]['country_code']); }
        }

        $zoneModelOptions = [];
        if ($selectedCountry !== '' && function_exists('freight_zone_models_ready') && freight_zone_models_ready()) {
            try {
                $zmStmt = $pdo->prepare('SELECT id, name, sender_location_label, is_active FROM freight_zone_models WHERE country_code=:country AND is_active=1 ORDER BY sort_order, name, id');
                $zmStmt->execute([':country'=>$selectedCountry]);
                foreach ($zmStmt->fetchAll() as $zmRow) {
                    $label = trim((string)($zmRow['name'] ?? ''));
                    $sender = trim((string)($zmRow['sender_location_label'] ?? ''));
                    if ($sender !== '' && stripos($label, $sender) === false) { $label .= ' · '.$sender; }
                    $zoneModelOptions[(string)$zmRow['id']] = $label !== '' ? $label : ('Zonenmodell #'.(int)$zmRow['id']);
                }
            } catch (Throwable) {}
        }
        foreach ($sets as $s) {
            if ($selectedCountry !== '' && strtoupper((string)$s['country_code']) !== $selectedCountry) { continue; }
            $zm = (string)($s['zone_model_id'] ?? '');
            if ($zm !== '' && !isset($zoneModelOptions[$zm])) { $zoneModelOptions[$zm] = wenzel_zone_model_label($s); }
        }
        if ($selectedZoneModel === '') {
            if ($selectedSetId > 0) {
                foreach ($sets as $s) { if ((int)$s['id'] === $selectedSetId) { $selectedZoneModel = (string)($s['zone_model_id'] ?? ''); break; } }
            }
            if ($selectedZoneModel === '' && $zoneModelOptions) { $selectedZoneModel = (string)array_key_first($zoneModelOptions); }
        }

        $palletOptions=[]; $weightOptions=[];
        foreach ($sets as $s) {
            if ($selectedCountry !== '' && strtoupper((string)$s['country_code']) !== $selectedCountry) { continue; }
            if ($selectedZoneModel !== '' && (string)($s['zone_model_id'] ?? '') !== $selectedZoneModel) { continue; }
            $pc = function_exists('wenzel_matrix_loading_unit_code') ? wenzel_matrix_loading_unit_code($s) : (string)($s['pallet_type_code'] ?? $s['loading_equipment_code'] ?? $s['tariff_basis'] ?? 'PAL');
            if ($pc === '') { $pc = 'default'; }
            $palletOptions[$pc] = function_exists('wenzel_matrix_loading_unit_label') ? wenzel_matrix_loading_unit_label($s) : (string)($s['pallet_type_name'] ?? $s['loading_equipment_name'] ?? $s['tariff_basis'] ?? $pc);
        }
        if ($selectedPallet === '') {
            if ($selectedSetId > 0) {
                foreach ($sets as $s) { if ((int)$s['id'] === $selectedSetId) { $selectedPallet = function_exists('wenzel_matrix_loading_unit_code') ? wenzel_matrix_loading_unit_code($s) : (string)($s['pallet_type_code'] ?? $s['loading_equipment_code'] ?? $s['tariff_basis'] ?? 'PAL'); break; } }
            }
            if ($selectedPallet === '' && $palletOptions) { $selectedPallet = (string)array_key_first($palletOptions); }
        }
        foreach ($sets as $s) {
            $pc = function_exists('wenzel_matrix_loading_unit_code') ? wenzel_matrix_loading_unit_code($s) : (string)($s['pallet_type_code'] ?? $s['loading_equipment_code'] ?? $s['tariff_basis'] ?? 'PAL');
            if ($pc === '') { $pc = 'default'; }
            if ($selectedCountry !== '' && strtoupper((string)$s['country_code']) !== $selectedCountry) { continue; }
            if ($selectedZoneModel !== '' && (string)($s['zone_model_id'] ?? '') !== $selectedZoneModel) { continue; }
            if ($selectedPallet !== '' && $pc !== $selectedPallet) { continue; }
            $fromKg = (string)($s['max_weight_from_kg'] ?? '0');
            $toKg = (string)($s['max_weight_to_kg'] ?? $s['max_weight_kg'] ?? 'offen');
            $weightOptions[(int)$s['id']] = $fromKg.'–'.$toKg.' kg · '.$s['name'];
        }
        if ($selectedSetId <= 0) {
            $existingSetSql = 'SELECT tariff_set_id FROM offer_freight_tariff_lines WHERE offer_id=:offer_id '.($blockInstanceId > 0 ? 'AND block_instance_id=:block_instance_id' : 'AND block_instance_id IS NULL').' AND tariff_set_id IS NOT NULL ORDER BY id DESC LIMIT 1';
            $existingSetParams = [':offer_id'=>$offerId];
            if ($blockInstanceId > 0) { $existingSetParams[':block_instance_id']=$blockInstanceId; }
            $existingSetStmt = $pdo->prepare($existingSetSql);
            $existingSetStmt->execute($existingSetParams);
            $selectedSetId = (int)($existingSetStmt->fetchColumn() ?: 0);
        }
        if ($selectedSetId > 0) {
            foreach ($sets as $s) {
                if ((int)$s['id'] === $selectedSetId) {
                    $selectedCountry = strtoupper((string)$s['country_code']);
                    $selectedZoneModel = (string)($s['zone_model_id'] ?? '');
                    $selectedPallet = function_exists('wenzel_matrix_loading_unit_code') ? wenzel_matrix_loading_unit_code($s) : (string)($s['pallet_type_code'] ?: ($s['loading_equipment_code'] ?? $s['tariff_basis'] ?? 'PAL'));
                    break;
                }
            }
        }

        $line = ['id'=>0,'tariff_set_id'=>$selectedSetId,'zone_id'=>0,'price_row_id'=>0,'pallet_count'=>1,'route_label'=>'Frachtkosten','from_text'=>'','to_text'=>'','net_price'=>'0.00','quantity'=>'1.000','note'=>'','sort_order'=>100];
        if ($lineId > 0) {
            $stmt=$pdo->prepare('SELECT * FROM offer_freight_tariff_lines WHERE id=:id AND offer_id=:offer_id LIMIT 1');
            $stmt->execute([':id'=>$lineId, ':offer_id'=>$offerId]);
            $loaded=$stmt->fetch();
            if ($loaded) { $line = array_merge($line, $loaded); $selectedSetId=(int)($line['tariff_set_id'] ?: $selectedSetId); }
        }

        // v504: Die Frachtkostentabelle muss im Angebot gespeichert sein.
        // Wenn ein Frachtbaustein/eine Matrix geöffnet wird und noch keine Angebotszeilen existieren,
        // wird die ausgewählte Stammmatrix sofort materialisiert. Das PDF und spätere Bearbeitungen
        // arbeiten damit ausschließlich auf gespeicherten Angebotsdaten.
        $autoMaterializedOfferMatrix = false;
        if (false && $selectedSetId > 0 && $blockInstanceId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST' && (int)($_GET['tariff_set_id'] ?? 0) > 0) {
            $existingOfferMatrixRows = wenzel_offer_freight_line_count($pdo, $offerId, $selectedSetId, $blockInstanceId);
            if ($existingOfferMatrixRows === 0) {
                $insertedOfferMatrixRows = wenzel_offer_freight_matrix_materialize($pdo, $offerId, $selectedSetId, $blockInstanceId, false);
                $autoMaterializedOfferMatrix = $insertedOfferMatrixRows > 0;
                if ($autoMaterializedOfferMatrix) { wenzel_freight_offer_matrix_snapshot_sync($pdo, $offerId, $selectedSetId, $blockInstanceId); }
            }
        }

        $zones=[]; $rows=[]; $prices=[];
        if ($selectedSetId > 0) {
            $z=$pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:set_id ORDER BY zone_number ASC, sort_order ASC, id ASC'); $z->execute([':set_id'=>$selectedSetId]); $zones=$z->fetchAll();
            $r=$pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id ORDER BY sort_order, row_label, pallet_count'); $r->execute([':set_id'=>$selectedSetId]); $rows=$r->fetchAll(); usort($rows, 'wenzel_matrix_row_compare');
            $p=$pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:set_id'); $p->execute([':set_id'=>$selectedSetId]);
            foreach($p->fetchAll() as $pr) { $prices[(int)$pr['price_row_id'].'_'.(int)$pr['zone_id']] = (float)$pr['net_price']; }
        }
        $zonePlzMap = offer_zone_plz_labels(array_map(fn($z) => (int)$z['id'], $zones));
        $selectedSet = null;
        foreach ($sets as $candidateSet) {
            if ((int)$candidateSet['id'] === (int)$selectedSetId) { $selectedSet = $candidateSet; break; }
        }
        $selectedMatrixName = $selectedSet ? wenzel_matrix_classification_label($selectedSet).' · '.(string)$selectedSet['name'] : 'Keine Matrix ausgewählt';

        $lineSelectSql = 'SELECT l.*, s.name AS tariff_name, s.country_code, s.country_scope, s.tariff_basis, s.pallet_type_code, s.pallet_type_name, s.loading_equipment_code, s.loading_equipment_name, s.pallet_height_cm, s.max_weight_from_kg, s.max_weight_to_kg, s.max_weight_kg, z.zone_name, z.zone_number, z.description AS zone_description, z.sort_order AS zone_sort_order, r.row_label, r.pallet_count AS row_pallet_count, r.sort_order AS row_sort_order
            FROM offer_freight_tariff_lines l
            LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id
            LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id AND z.tariff_set_id=l.tariff_set_id
            LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id AND r.tariff_set_id=l.tariff_set_id
            WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id';
        $lineOrderSql = ' ORDER BY COALESCE(r.sort_order, l.sort_order), r.row_label, COALESCE(z.sort_order,z.zone_number), l.id';
        $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$selectedSetId];
        if ($blockInstanceId > 0) {
            // Der konkrete Angebotsbaustein ist maßgeblich. Historische globale Zeilen
            // werden nur verwendet, wenn für den Baustein noch keine eigenen Zeilen bestehen.
            $ls = $pdo->prepare($lineSelectSql.' AND l.block_instance_id=:block_instance_id'.$lineOrderSql);
            $ls->execute($params + [':block_instance_id'=>$blockInstanceId]);
            $lines = $ls->fetchAll();
            if (!$lines) {
                $ls = $pdo->prepare($lineSelectSql.' AND l.block_instance_id IS NULL'.$lineOrderSql);
                $ls->execute($params);
                $lines = $ls->fetchAll();
            }
        } else {
            $ls = $pdo->prepare($lineSelectSql.' AND l.block_instance_id IS NULL'.$lineOrderSql);
            $ls->execute($params);
            $lines = $ls->fetchAll();
        }

        $offerLineByRowZone = [];
        $customerRowsById = [];
        foreach ($lines as $freightLineForGrid) {
            $rzKey = (int)($freightLineForGrid['price_row_id'] ?? 0).'_'.(int)($freightLineForGrid['zone_id'] ?? 0);
            if ($rzKey !== '0_0') { $offerLineByRowZone[$rzKey] = $freightLineForGrid; }
            $customerPriceRowId = (int)($freightLineForGrid['price_row_id'] ?? 0);
            if ($customerPriceRowId > 0 && !isset($customerRowsById[$customerPriceRowId])) {
                $masterRowLabel = trim((string)($freightLineForGrid['row_label'] ?? ''));
                $customerRowsById[$customerPriceRowId] = [
                    'id' => $customerPriceRowId,
                    'row_label' => (string)($masterRowLabel ?: ('Zeile '.$customerPriceRowId)),
                    'sort_order' => (int)($freightLineForGrid['row_sort_order'] ?? $freightLineForGrid['sort_order'] ?? 0),
                    'pallet_count' => (int)($freightLineForGrid['row_pallet_count'] ?? $freightLineForGrid['pallet_count'] ?? 0),
                ];
            }
        }
        $customerRows = array_values($customerRowsById);
        usort($customerRows, static function(array $a, array $b): int {
            return ((int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0))
                ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        });

        echo (new \App\Views\ViewRenderer())->render('offers/freight', get_defined_vars());
        exit;
        } catch (Throwable $e) {
            error_log('Frachtkosten-Seite Fehler: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);
            page_start('Frachtkosten konnten nicht geladen werden', 'Die Seite wurde abgefangen, damit der konkrete Fehler sichtbar wird.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Technischer Fehler in der Frachtkosten-Seite</h3><p>Bitte die untenstehende Meldung prüfen. Häufige Ursache: Live-Datenbankstruktur passt noch nicht zum aktuellen Paket.</p></div>';
            echo '<div class="w-form-panel"><h3 class="w-section-title">Fehlerdetails</h3><pre class="w-debug">'.e($e->getMessage().'\n'.$e->getFile().':'.$e->getLine()).'</pre>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)($offerId ?? 0).'">Zurück zum Angebot</a> <a class="uk-button uk-button-default" href="/admin/settings/tariffs">Tarifmatrizen prüfen</a></p></div>';
            page_end(); exit;
        }
    }
    public function numbering(): void { (new OfferNumberingSettingsService())->handle(); }
    public function blockGroups(): void { (new OfferBlockGroupSettingsService())->handle(); }
    public function services(): void { (new OfferServicesSettingsService())->handle('/admin/settings/services'); }
    public function legacyServices(): void { (new OfferServicesSettingsService())->handle('/admin/offers/services'); }
    public function blocks(): void
    {
        \require_login();
        Auth::requirePermission('offers.blocks');
        \require_offers_ready();
        \require_offer_blocks_ready();
        $pdo = Database::pdo();
        \App\Services\OfferStructureService::mappingSchemaEnsure($pdo);
        \App\Services\OfferStructureService::rulesSchemaEnsure($pdo);
        \offer_intermodal_schema_ensure($pdo);

        if (!\db_column_exists('offer_blocks', 'default_data_json')) {
            echo $this->render('settings/migration-required', [
                'title' => 'Standard-Werte noch nicht installiert',
                'subtitle' => 'Die Baustein-Bibliothek benötigt ein Datenbankupdate.',
                'migration' => '020_offer_block_default_values.sql',
            ]);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            (new OfferBlockCatalogActionService())->handle($pdo);
        }

        echo $this->render('settings/blocks', (new OfferBlockCatalogDataService())->load($pdo));
    }
    public function svsInsurance(): void { (new OfferSvsInsuranceSettingsService())->handle(); }
    public function surcharges(): void
    {
        require_login(); Auth::requirePermission('offers.blocks'); require_offers_ready(); require_offer_blocks_ready();
        $pdo=Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            redirect('/admin/offers/surcharges?legacy_fuel_table_removed=1');
        }
        $types=$pdo->query('SELECT * FROM offer_surcharge_types ORDER BY sort_order,name')->fetchAll();
        $fuelBlock=null;
        $stmt=$pdo->query("SELECT id,name,code,is_active FROM offer_blocks WHERE code='surcharge.fuel' LIMIT 1");
        if($stmt){$fuelBlock=$stmt->fetch() ?: null;}
        echo $this->render('settings/fuel-surcharges', ['types'=>$types,'fuelBlock'=>$fuelBlock]);
    }
    public function tariffCountries(): void { (new OfferTariffCountrySettingsService())->handle(); }
    public function tariffMatrix(): void
    {
        $path = '/admin/settings/tariff-matrix';
            require_login(); Auth::requirePermission('offers.tariffs'); require_offers_ready(); require_offer_blocks_ready(); require_freight_tariff_ready(); $pdo=Database::pdo();

            $setId = (int)($_GET['set_id'] ?? $_POST['set_id'] ?? 0);
            $matrixBasePath = ($path === '/admin/settings/tariff-matrix') ? '/admin/settings/tariff-matrix' : '/admin/offers/tariff-matrix';

            // v297: Die Einstellungsseite startet nicht mehr automatisch in der großen Bearbeitungsmaske.
            // Zuerst wird eine schlanke Matrix-Auswahl angezeigt; die Preisbearbeitung öffnet erst nach bewusster Auswahl.
            if ($path === '/admin/settings/tariff-matrix' && $setId <= 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
                $filterCountry = strtoupper(substr(trim((string)($_GET['country'] ?? '')), 0, 2));
                $filterZoneModel = (int)($_GET['zone_model_id'] ?? 0);
                $filterLoading = trim((string)($_GET['loading_unit'] ?? ''));
                $q = trim((string)($_GET['q'] ?? ''));
                $where = [];
                $params = [];
                if ($filterCountry !== '') { $where[] = 's.country_code = :country'; $params[':country'] = $filterCountry; }
                if ($filterZoneModel > 0) { $where[] = 's.zone_model_id = :zone_model_id'; $params[':zone_model_id'] = $filterZoneModel; }
                if ($filterLoading !== '') { $where[] = '(s.pallet_type_code = :loading OR s.loading_equipment_code = :loading)'; $params[':loading'] = $filterLoading; }
                if ($q !== '') { $where[] = '(s.name LIKE :q OR s.description LIKE :q OR zm.name LIKE :q OR zm.sender_location_label LIKE :q OR s.pallet_type_name LIKE :q)'; $params[':q'] = '%'.$q.'%'; }
                $whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';
                $countries = [];
                try { $countries = $pdo->query('SELECT DISTINCT country_code FROM freight_tariff_sets ORDER BY country_code')->fetchAll(); } catch (Throwable) {}
                $zoneModels = [];
                try { $zoneModels = $pdo->query('SELECT id,country_code,name,sender_location_label FROM freight_zone_models WHERE is_active=1 ORDER BY country_code,sort_order,name LIMIT 500')->fetchAll(); } catch (Throwable) {}
                $loadingUnits = [];
                try { $loadingUnits = $pdo->query("SELECT DISTINCT COALESCE(NULLIF(pallet_type_code,''), NULLIF(loading_equipment_code,'')) AS code, COALESCE(NULLIF(pallet_type_name,''), NULLIF(loading_equipment_name,'')) AS name FROM freight_tariff_sets WHERE COALESCE(NULLIF(pallet_type_code,''), NULLIF(loading_equipment_code,'')) IS NOT NULL ORDER BY name, code")->fetchAll(); } catch (Throwable) {}
                $sql = 'SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location, COUNT(DISTINCT z.id) AS zone_count, COUNT(DISTINCT r.id) AS row_count, COUNT(DISTINCT p.id) AS price_count
                    FROM freight_tariff_sets s
                    LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id
                    LEFT JOIN freight_tariff_zones z ON z.tariff_set_id=s.id
                    LEFT JOIN freight_tariff_price_rows r ON r.tariff_set_id=s.id
                    LEFT JOIN freight_tariff_prices p ON p.tariff_set_id=s.id
                    '.$whereSql.'
                    GROUP BY s.id
                    ORDER BY s.country_code, zm.sort_order, zm.name, s.pallet_type_code, s.max_weight_from_kg, s.max_weight_to_kg, s.name
                    LIMIT 300';
                $stmt = $pdo->prepare($sql); $stmt->execute($params); $sets = $stmt->fetchAll();
                page_start('Preis-Matrizen', 'Schlanke Auswahl statt überladener Komplettmaske: erst filtern, dann genau eine Matrix bearbeiten.'); alert_saved();
                echo '<div class="w-actionbar"><div><h2 class="w-card-title">Preis-Matrizen</h2><p class="w-card-subtitle">Matrixpflege in 3 Schritten: Zonenmodell finden, Matrix auswählen, Preise bearbeiten.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/zone-models"><span uk-icon="location"></span> Zonenmodelle</a><a class="uk-button uk-button-default" href="/admin/settings/package-sizes"><span uk-icon="grid"></span> Lademittel</a><a class="uk-button uk-button-default" href="/admin/settings/freight-import"><span uk-icon="upload"></span> Import</a><a class="uk-button w-primary" href="/admin/settings/tariffs"><span uk-icon="plus"></span> Neue Matrix</a></div></div>';
                echo '<form method="get" class="w-form-panel uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
                echo '<div class="uk-width-1-6@l"><label>Land</label><select class="uk-select" name="country"><option value="">Alle</option>';
                foreach ($countries as $c) { $cc=(string)($c['country_code'] ?? ''); if($cc==='') continue; echo '<option value="'.e($cc).'"'.selected($filterCountry,$cc).'>'.e($cc).'</option>'; }
                echo '</select></div><div class="uk-width-1-4@l"><label>Zonenmodell</label><select class="uk-select" name="zone_model_id"><option value="0">Alle</option>';
                foreach ($zoneModels as $zm) { $label = trim(($zm['country_code'] ?? '').' · '.($zm['name'] ?? '').(($zm['sender_location_label'] ?? '') ? ' · '.$zm['sender_location_label'] : '')); echo '<option value="'.(int)$zm['id'].'"'.selected($filterZoneModel,(int)$zm['id']).'>'.e($label).'</option>'; }
                echo '</select></div><div class="uk-width-1-4@l"><label>Lademittel</label><select class="uk-select" name="loading_unit"><option value="">Alle</option>';
                foreach ($loadingUnits as $lu) { $code=(string)($lu['code'] ?? ''); if($code==='') continue; $label=(string)($lu['name'] ?: $code); echo '<option value="'.e($code).'"'.selected($filterLoading,$code).'>'.e($label).'</option>'; }
                echo '</select></div><div class="uk-width-expand@l"><label>Suche</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="Matrix, Standort, Beschreibung"></div><div><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button></div><div><a class="uk-button uk-button-default" href="/admin/settings/tariff-matrix">Reset</a></div></div></form>';
                echo '<div class="uk-grid-small uk-child-width-1-1" uk-grid>';
                if (!$sets) { echo '<div><div class="w-empty">Keine Matrix gefunden. Filter anpassen oder neue Matrix anlegen.</div></div>'; }
                foreach ($sets as $s) {
                    $loading = trim((string)($s['pallet_type_name'] ?: ($s['loading_equipment_name'] ?: ($s['pallet_type_code'] ?: $s['loading_equipment_code']))));
                    $weight = function_exists('wenzel_weight_class_label') ? wenzel_weight_class_label($s) : trim((string)($s['max_weight_from_kg'] ?? '0').'–'.(string)($s['max_weight_to_kg'] ?? $s['max_weight_kg'] ?? '').' kg');
                    $zoneLabel = trim((string)($s['zone_model_name'] ?? '')); if (($s['zone_model_sender_location'] ?? '') !== '') { $zoneLabel .= ' · '.$s['zone_model_sender_location']; }
                    echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand"><div class="w-small w-muted">'.e((string)$s['country_code']).' · '.e($zoneLabel ?: 'ohne Zonenmodell').'</div><h3 class="w-card-title uk-margin-remove">'.e((string)$s['name']).'</h3><div class="w-small">'.e($loading ?: 'Lademittel offen').' · '.e($weight).' · '.e((string)$s['currency']).'</div><div class="w-small w-muted">'.(int)$s['zone_count'].' Zonen · '.(int)$s['row_count'].' Zeilen · '.(int)$s['price_count'].' Preise</div></div><div class="uk-width-auto"><span class="uk-label '.(((int)$s['is_active']===1)?'w-badge-active':'w-badge-inactive').'">'.(((int)$s['is_active']===1)?'aktiv':'inaktiv').'</span></div><div class="uk-width-auto"><a class="uk-button w-primary uk-button-small" href="/admin/settings/tariff-matrix?set_id='.(int)$s['id'].'"><span uk-icon="pencil"></span> Preise bearbeiten</a> <a class="uk-button uk-button-default uk-button-small" href="/admin/settings/tariffs?edit='.(int)$s['id'].'">Stammdaten</a></div></div></div></div>';
                }
                echo '</div>';
                page_end(); exit;
            }

            if ($setId <= 0) {
                $defaultStmt = $pdo->query('SELECT id FROM freight_tariff_sets WHERE is_default=1 AND is_active=1 ORDER BY id LIMIT 1');
                $setId = (int)$defaultStmt->fetchColumn();
                if ($setId <= 0) {
                    $fallbackStmt = $pdo->query('SELECT id FROM freight_tariff_sets WHERE is_active=1 ORDER BY country_code,name LIMIT 1');
                    $setId = (int)$fallbackStmt->fetchColumn();
                }
            }

            if ($_SERVER['REQUEST_METHOD'] === 'POST' && $setId > 0) {
                csrf_check();
                $action = isset($_POST['delete_row_id']) ? 'delete_price_row' : (isset($_POST['delete_zone_id']) ? 'delete_zone' : (string)($_POST['action'] ?? 'save_prices'));
                // v223: Wenn der Browser den geklickten Button-Wert beim Multipart-Upload nicht mitsendet,
                // darf ein CSV-Test nicht in den normalen Matrix-Speichern-Fallback laufen.
                if ($action === 'save_prices' && (isset($_POST['matrix_import_text']) || isset($_FILES['matrix_import_file']))) {
                    $action = isset($_POST['direct_matrix_import']) ? 'import_matrix_schema' : 'preview_matrix_import';
                }

                if ($action === 'copy_current_matrix') {
                    try {
                        $copyName = trim((string)($_POST['copy_name'] ?? ''));
                        if ($copyName === '') { $copyName = 'Kopie von Matrix '.$setId; }
                        $newSetId = (new FreightMatrixImportService())->copyTariffMatrix($pdo, $setId, [
                            'name' => $copyName,
                            'country_code' => $_POST['copy_country_code'] ?? '',
                            'country_scope' => $_POST['copy_country_scope'] ?? '',
                            'valid_from' => $_POST['copy_valid_from'] ?? '',
                            'valid_to' => $_POST['copy_valid_to'] ?? '',
                            'copy_prices' => isset($_POST['copy_prices']),
                        ]);
                        redirect($matrixBasePath.'?set_id='.$newSetId.'&copied=1&source_set_id='.$setId);
                    } catch (Throwable $e) {
                        redirect($matrixBasePath.'?set_id='.$setId.'&copy_error='.urlencode($e->getMessage()));
                    }
                }

                if ($action === 'preview_matrix_import') {
                    try {
                        $importText = (new FreightMatrixImportService())->inputFromRequest();
                        $preview = wenzel_validate_freight_matrix_import_schema($importText);
                        $importSenderLocation = trim((string)($_POST['matrix_import_sender_location'] ?? ''));
                        page_start('Matrix-Import testen / Vorschau', 'CSV-/Excel-Import prüfen, bevor Daten geschrieben werden.');
                        echo '<div class="w-actionbar"><div><h2 class="w-card-title">CSV-Test und Import-Vorschau</h2><p class="w-card-subtitle">Die Datei wird geprüft. FP/VP/WP wird nur für die Umrechnung beim Import verwendet; die Vorschau zeigt bereits Palettenpreise.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/tariff-matrix?set_id='.(int)$setId.'">Zurück</a></div></div>';
                        if (!empty($preview['errors'])) {
                            echo '<div class="uk-alert-danger" uk-alert><strong>CSV ist nicht importfähig.</strong><ul class="uk-margin-small-top">';
                            foreach ($preview['errors'] as $err) { echo '<li>'.e((string)$err).'</li>'; }
                            echo '</ul></div>';
                        }
                        if (!empty($preview['warnings'])) {
                            echo '<div class="uk-alert-warning" uk-alert><strong>Hinweise zur CSV:</strong><ul class="uk-margin-small-top">';
                            foreach ($preview['warnings'] as $warn) { echo '<li>'.e((string)$warn).'</li>'; }
                            echo '</ul></div>';
                        }
                        $zoneModelPayload = wenzel_matrix_import_zone_model_payload($preview, $importSenderLocation);
                        $senderForPreview = trim((string)($zoneModelPayload['sender_location_label'] ?? ''));
                        $matchedZoneModel = ($zoneModelPayload && $senderForPreview !== '') ? wenzel_matrix_import_find_matching_zone_model($pdo, $zoneModelPayload) : null;
                        $suggestedZoneModelName = $zoneModelPayload ? wenzel_matrix_import_zone_model_name($zoneModelPayload) : '';
                        if ($zoneModelPayload && $senderForPreview === '') {
                            echo '<div class="uk-alert-warning" uk-alert><strong>Zonenmodell-Erkennung:</strong> Bitte einen Absendeort/Standort angeben. Der Standort ist Teil des zentralen Zonenmodells.</div>';
                        } elseif ($zoneModelPayload && $matchedZoneModel) {
                            echo '<div class="uk-alert-success" uk-alert><strong>Zentrales Zonenmodell erkannt:</strong> '.e((string)($matchedZoneModel['name'] ?? ('ID '.$matchedZoneModel['id']))).'. Die Matrix wird beim Import automatisch diesem Modell zugeordnet.</div>';
                        } elseif ($zoneModelPayload) {
                            echo '<div class="uk-alert-primary" uk-alert><strong>Zonenmodell-Erkennung:</strong> Die PLZ-Struktur ist importfähig, aber noch keinem aktiven zentralen Zonenmodell zugeordnet. Mit aktivierter Option unten wird <code>'.e($suggestedZoneModelName).'</code> zentral angelegt und später wiedererkannt.</div>';
                        } else {
                            echo '<div class="uk-alert-warning" uk-alert><strong>Zonenmodell-Erkennung:</strong> Keine PLZ-Struktur im Import gefunden. Es wird kein Zonenmodell automatisch erkannt.</div>';
                        }
                        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-matrix-meta">';
                        echo '<div><div class="w-kpi-label">Status</div><div class="w-card-title">'.($preview['ok'] ? 'OK' : 'Fehler').'</div></div>';
                        echo '<div><div class="w-kpi-label">Land</div><div class="w-card-title">'.e($preview['country_code'] ?: '—').'</div></div>';
                        echo '<div><div class="w-kpi-label">Zonen</div><div class="w-card-title">'.e($preview['zone_numbers'] ? implode(', ', $preview['zone_numbers']) : '—').'</div></div>';
                        echo '<div><div class="w-kpi-label">Zeilen</div><div class="w-card-title">'.(int)$preview['row_count'].'</div></div>';
                        echo '<div><div class="w-kpi-label">Preise</div><div class="w-card-title">'.(int)$preview['price_count'].'</div></div>';
                        $meta = (array)($preview['metadata'] ?? []);
                        if ($meta) {
                            echo '<div><div class="w-kpi-label">Lademittel</div><div class="w-card-title">'.e((string)($meta['lm'] ?? $meta['lademittel'] ?? '—')).'</div></div>';
                            echo '<div><div class="w-kpi-label">Höhe</div><div class="w-card-title">'.e(trim((string)($meta['höhe'] ?? $meta['hoehe'] ?? '')).' '.trim((string)($meta['höhe_unit'] ?? $meta['hoehe_unit'] ?? '')) ?: '—').'</div></div>';
                            echo '<div><div class="w-kpi-label">Gewicht</div><div class="w-card-title">'.e(trim((string)($meta['gewicht'] ?? '')).' '.trim((string)($meta['gewicht_unit'] ?? '')) ?: '—').'</div></div>';
                            echo '<div><div class="w-kpi-label">Preisbasis</div><div class="w-card-title">'.e((string)($meta['preis'] ?? '—')).'</div></div>';
                        }
                        echo '</div></div>';

                        if (!empty($preview['zone_numbers']) && !empty($preview['rows'])) {
                            echo '<div class="w-matrix-scroll uk-margin-bottom"><table class="uk-table uk-table-divider uk-table-hover w-matrix-table"><thead><tr><th>Zeile</th><th>Gewicht von</th><th>Gewicht bis</th><th>Info</th><th>Importlogik</th>';
                            foreach ($preview['zone_numbers'] as $zn) { echo '<th class="uk-text-right">Zone '.(int)$zn.'</th>'; }
                            echo '</tr></thead><tbody>';
                            foreach ($preview['rows'] as $row) {
                                echo '<tr><td><strong>'.e($row['row_key']).'</strong><div class="w-small w-muted">Zeile '.(int)($row['line'] ?? 0).'</div></td><td>'.($row['weight_from_kg'] === null ? '—' : e(number_format((float)$row['weight_from_kg'], 3, ',', '.')).' kg').'</td><td>'.($row['weight_to_kg'] === null ? '—' : e(number_format((float)$row['weight_to_kg'], 3, ',', '.')).' kg').'</td><td>'.e((string)($row['info'] ?: '—')).'</td><td>'.e(wenzel_matrix_import_mode_label($row['mode'])).'</td>';
                                foreach ($preview['zone_numbers'] as $zn) {
                                    $price = $row['prices'][$zn] ?? null;
                                    echo '<td class="uk-text-right">'.($price === null ? '<span class="w-muted">—</span>' : e(number_format((float)$price, 2, ',', '.')).' €').'</td>';
                                }
                                echo '</tr>';
                            }
                            echo '</tbody></table></div>';
                        }

                        if ($preview['ok']) {
                            echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field().'<input type="hidden" name="action" value="import_matrix_schema"><input type="hidden" name="set_id" value="'.(int)$setId.'">';
                            echo '<textarea name="matrix_import_text" style="display:none">'.e($preview['raw']).'</textarea>';
                            echo '<input type="hidden" name="matrix_import_sender_location" value="'.e($importSenderLocation).'">';
                            echo '<div class="uk-grid-small" uk-grid>';
                            echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="matrix_import_replace" value="1" '.(isset($_POST['matrix_import_replace']) ? 'checked' : '').'> bestehende Preiszeilen und Preise dieser Matrix ersetzen</label></div>';
                            echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="matrix_import_create_zones" value="1" '.(isset($_POST['matrix_import_create_zones']) ? 'checked' : '').'> fehlende Zonen und Zonenmodell zentral anlegen/synchronisieren</label></div>';
                            echo '<div class="uk-width-1-1 uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Import jetzt durchführen</button> <a class="uk-button uk-button-default" href="/admin/settings/tariff-matrix?set_id='.(int)$setId.'">Abbrechen</a></div>';
                            echo '</div></form>';
                        } else {
                            echo '<div class="uk-alert-primary" uk-alert>Bitte CSV korrigieren und erneut testen. Es wurden keine Daten gespeichert.</div>';
                        }
                        page_end(); exit;
                    } catch (Throwable $e) {
                        page_start('Matrix-Import testen / Fehler', 'CSV-/Excel-Import prüfen.');
                        echo '<div class="uk-alert-danger" uk-alert><strong>CSV konnte nicht getestet werden.</strong><br>'.nl2br(e($e->getMessage())).'</div>';
                        echo '<a class="uk-button uk-button-default" href="/admin/settings/tariff-matrix?set_id='.(int)$setId.'">Zurück zur Matrix</a>';
                        page_end(); exit;
                    }
                }

                if ($action === 'import_matrix_schema') {
                    try {
                        $importText = (new FreightMatrixImportService())->inputFromRequest();
                        $replace = isset($_POST['matrix_import_replace']);
                        $createZones = isset($_POST['matrix_import_create_zones']);
                        $senderLocation = trim((string)($_POST['matrix_import_sender_location'] ?? ''));
                        $result = (new FreightMatrixImportService())->import($pdo, $setId, $importText, $replace, $createZones, $senderLocation);
                        Audit::log('freight.matrix.imported', current_user_id(), 'freight_tariff_set', (string)$setId, $result);
                        redirect($matrixBasePath.'?set_id='.$setId.'&imported=1&rows='.(int)$result['rows'].'&prices='.(int)$result['prices'].'&zones='.(int)$result['zones'].'&zone_model_action='.rawurlencode((string)($result['zone_model_action'] ?? 'none')).'&zone_model_id='.(int)($result['zone_model_id'] ?? 0));
                    } catch (Throwable $e) {
                        redirect($matrixBasePath.'?set_id='.$setId.'&import_error='.urlencode($e->getMessage()));
                    }
                }


                if ($action === 'save_matrix_meta') {
                    $postedPalletCode = trim((string)($_POST['pallet_type_code'] ?? ''));
                    $postedZoneModelId = (int)($_POST['zone_model_id'] ?? 0);
                    $postedZoneModelName = trim((string)($_POST['zone_model_name'] ?? ''));
                    $postedZoneModelSender = trim((string)($_POST['zone_model_sender_location'] ?? ''));
                    if ($postedZoneModelId <= 0 && $postedZoneModelName !== '') { $postedZoneModelId = wenzel_ensure_zone_model($pdo, strtoupper(trim((string)($_POST['country_code'] ?? 'AT'))), $postedZoneModelName, $postedZoneModelSender); }
                    $palletLookup = null;
                    if ($postedPalletCode !== '' && db_table_exists($pdo, 'freight_pallet_types')) {
                        $pl = $pdo->prepare('SELECT * FROM freight_pallet_types WHERE code=:code LIMIT 1');
                        $pl->execute([':code'=>$postedPalletCode]);
                        $palletLookup = $pl->fetch() ?: null;
                    }
                    $data = [
                        ':id' => $setId,
                        ':name' => trim((string)($_POST['name'] ?? '')),
                        ':description' => trim((string)($_POST['description'] ?? '')),
                        ':country_code' => strtoupper(trim((string)($_POST['country_code'] ?? ''))),
                        ':country_scope' => trim((string)($_POST['country_scope'] ?? '')),
                        ':zone_model_id' => $postedZoneModelId > 0 ? $postedZoneModelId : null,
                        ':pallet_type_code' => $postedPalletCode,
                        ':pallet_type_name' => $palletLookup ? (string)$palletLookup['name'] : trim((string)($_POST['pallet_type_name'] ?? '')),
                        ':pallet_length_cm' => $palletLookup ? $palletLookup['length_cm'] : (($_POST['pallet_length_cm'] ?? '') !== '' ? (float)$_POST['pallet_length_cm'] : null),
                        ':pallet_width_cm' => $palletLookup ? $palletLookup['width_cm'] : (($_POST['pallet_width_cm'] ?? '') !== '' ? (float)$_POST['pallet_width_cm'] : null),
                        ':loading_equipment_code' => $postedPalletCode,
                        ':loading_equipment_name' => $palletLookup ? (string)$palletLookup['name'] : trim((string)($_POST['pallet_type_name'] ?? '')),
                        ':max_weight_from_kg' => ($_POST['max_weight_from_kg'] ?? '') !== '' ? (float)$_POST['max_weight_from_kg'] : 0.00,
                        ':max_weight_to_kg' => ($_POST['max_weight_to_kg'] ?? '') !== '' ? (float)$_POST['max_weight_to_kg'] : null,
                        ':max_weight_kg' => ($_POST['max_weight_to_kg'] ?? '') !== '' ? (float)$_POST['max_weight_to_kg'] : null,
                        ':currency' => strtoupper(trim((string)($_POST['currency'] ?? 'EUR'))),
                        ':valid_from' => ($_POST['valid_from'] ?? '') !== '' ? $_POST['valid_from'] : null,
                        ':valid_to' => ($_POST['valid_to'] ?? '') !== '' ? $_POST['valid_to'] : null,
                        ':matrix_key' => strtoupper(trim((string)($_POST['country_code'] ?? ''))) . '|' . ($postedZoneModelId ?: $postedZoneModelName) . '|' . trim((string)($_POST['pallet_type_code'] ?? '')) . '|' . (($_POST['max_weight_from_kg'] ?? '') !== '' ? (string)$_POST['max_weight_from_kg'] : '0') . '-' . (($_POST['max_weight_to_kg'] ?? '') !== '' ? (string)$_POST['max_weight_to_kg'] : 'open'),
                        ':is_default' => isset($_POST['is_default']) ? 1 : 0,
                        ':is_active' => isset($_POST['is_active']) ? 1 : 0,
                        ':uid' => current_user_id(),
                    ];

                    if ($data[':is_default'] === 1) {
                        $pdo->prepare('UPDATE freight_tariff_sets SET is_default=0 WHERE id<>:id')->execute([':id'=>$setId]);
                    }

                    $pdo->prepare('UPDATE freight_tariff_sets SET name=:name, description=:description, country_code=:country_code, zone_model_id=:zone_model_id, country_scope=:country_scope, pallet_type_code=:pallet_type_code, pallet_type_name=:pallet_type_name, pallet_length_cm=:pallet_length_cm, pallet_width_cm=:pallet_width_cm, loading_equipment_code=:loading_equipment_code, loading_equipment_name=:loading_equipment_name, max_weight_from_kg=:max_weight_from_kg, max_weight_to_kg=:max_weight_to_kg, max_weight_kg=:max_weight_kg, currency=:currency, valid_from=:valid_from, valid_to=:valid_to, matrix_key=:matrix_key, is_default=:is_default, is_active=:is_active, updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute($data);
                    freight_sync_country_zones_to_set($pdo, $setId);
                    redirect($matrixBasePath.'?set_id='.$setId.'&saved=1');
                }

                $prices = $_POST['price'] ?? [];
                if ($action === 'add_price_row') {
                    // v211: Zeilenanlage robust machen. In älteren Ständen konnte die Seite
                    // zwar mit row_added=1 zurückkommen, die Zeile war aber wegen doppeltem
                    // Fetch bzw. Konflikten bei pallet_count nicht sichtbar/zuverlässig angelegt.
                    $pdo->beginTransaction();
                    try {
                        $existingStmt = $pdo->prepare('SELECT pallet_count FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id ORDER BY pallet_count');
                        $existingStmt->execute([':set_id' => $setId]);
                        $used = array_map('intval', array_column($existingStmt->fetchAll(), 'pallet_count'));
                        $nextPallet = 1;
                        while (in_array($nextPallet, $used, true)) { $nextPallet++; }

                        $sortStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id');
                        $sortStmt->execute([':set_id' => $setId]);
                        $nextSort = max(10, (int)$sortStmt->fetchColumn());

                        $rowStmt = $pdo->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id, pallet_count, row_label, sort_order, created_at, updated_at) VALUES (:set_id,:pallet_count,:row_label,:sort_order,NOW(),NOW())');
                        $rowStmt->execute([
                            ':set_id' => $setId,
                            ':pallet_count' => $nextPallet,
                            ':row_label' => $nextPallet . ' PAL',
                            ':sort_order' => $nextSort,
                        ]);
                        $newRowId = (int)$pdo->lastInsertId();
                        $pdo->commit();
                        redirect($matrixBasePath.'?set_id='.$setId.'&row_added=1&new_row_id='.$newRowId);
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        redirect($matrixBasePath.'?set_id='.$setId.'&row_error='.urlencode($e->getMessage()));
                    }
                }

                if ($action === 'delete_price_row') {
                    $rowId = (int)($_POST['row_id'] ?? ($_POST['delete_row_id'] ?? 0));
                    if ($rowId > 0) {
                        $stmt = $pdo->prepare('DELETE FROM freight_tariff_price_rows WHERE id=:row_id AND tariff_set_id=:set_id');
                        $stmt->execute([':row_id' => $rowId, ':set_id' => $setId]);
                    }
                    redirect($matrixBasePath.'?set_id='.$setId.'&row_deleted=1');
                }

                if ($action === 'delete_zone') {
                    $zoneId = (int)($_POST['zone_id'] ?? $_POST['delete_zone_id'] ?? 0);
                    if ($zoneId <= 0) {
                        redirect($matrixBasePath.'?set_id='.$setId.'&zone_error=missing_zone_id');
                    }

                    $check = $pdo->prepare('SELECT z.id, z.zone_number, z.zone_name, s.zone_model_id, s.country_code FROM freight_tariff_zones z JOIN freight_tariff_sets s ON s.id=z.tariff_set_id WHERE z.id=:zone_id AND z.tariff_set_id=:set_id LIMIT 1');
                    $check->execute([':zone_id'=>$zoneId, ':set_id'=>$setId]);
                    $zoneToDelete = $check->fetch();
                    if (!$zoneToDelete) {
                        redirect($matrixBasePath.'?set_id='.$setId.'&zone_error=not_found');
                    }

                    $pdo->beginTransaction();
                    try {
                        $zoneNumber = (int)($zoneToDelete['zone_number'] ?? 0);
                        $zoneModelId = (int)($zoneToDelete['zone_model_id'] ?? 0);
                        $countryCode = strtoupper(trim((string)($zoneToDelete['country_code'] ?? '')));

                        // Persistenz-Guard zuerst setzen: selbst wenn alte Sync-Quellen noch Daten enthalten,
                        // darf genau diese Zone für diese Matrix nicht wieder angelegt werden.
                        if ($zoneNumber > 0 && freight_deleted_zone_guard_ready($pdo)) {
                            $guard = $pdo->prepare('INSERT INTO freight_tariff_deleted_zones (tariff_set_id, zone_number, zone_model_id, country_code, deleted_by, deleted_at) VALUES (:set_id,:zone_number,:zone_model_id,:country_code,:uid,NOW()) ON DUPLICATE KEY UPDATE zone_model_id=VALUES(zone_model_id), country_code=VALUES(country_code), deleted_by=VALUES(deleted_by), deleted_at=NOW()');
                            $guard->execute([':set_id'=>$setId, ':zone_number'=>$zoneNumber, ':zone_model_id'=>($zoneModelId > 0 ? $zoneModelId : null), ':country_code'=>($countryCode !== '' ? $countryCode : null), ':uid'=>current_user_id(),':created_by'=>current_user_id(),':updated_by'=>current_user_id()]);
                        }

                        // Optionale Quellbereinigung: Das Zonenmodell/Land wird mitbereinigt, wenn eindeutig zuordenbar.
                        // Der Guard oben verhindert zusätzlich jede Wiederherstellung durch Fallback- oder Altdaten.
                        if ($zoneNumber > 0 && $zoneModelId > 0 && db_table_exists($pdo, 'freight_zone_model_zones')) {
                            $srcZoneIds = [];
                            $src = $pdo->prepare('SELECT id FROM freight_zone_model_zones WHERE zone_model_id=:model_id AND zone_number=:zone_number');
                            $src->execute([':model_id'=>$zoneModelId, ':zone_number'=>$zoneNumber]);
                            foreach ($src->fetchAll() as $row) { $srcZoneIds[] = (int)$row['id']; }
                            if ($srcZoneIds && db_table_exists($pdo, 'freight_zone_model_plz_ranges')) {
                                $in = implode(',', array_fill(0, count($srcZoneIds), '?'));
                                $pdo->prepare('DELETE FROM freight_zone_model_plz_ranges WHERE zone_id IN ('.$in.')')->execute($srcZoneIds);
                            }
                            $pdo->prepare('DELETE FROM freight_zone_model_zones WHERE zone_model_id=:model_id AND zone_number=:zone_number')->execute([':model_id'=>$zoneModelId, ':zone_number'=>$zoneNumber]);
                        } elseif ($zoneNumber > 0 && $countryCode !== '' && db_table_exists($pdo, 'freight_country_zones')) {
                            $srcZoneIds = [];
                            $src = $pdo->prepare('SELECT id FROM freight_country_zones WHERE country_code=:country AND zone_number=:zone_number');
                            $src->execute([':country'=>$countryCode, ':zone_number'=>$zoneNumber]);
                            foreach ($src->fetchAll() as $row) { $srcZoneIds[] = (int)$row['id']; }
                            if ($srcZoneIds && db_table_exists($pdo, 'freight_country_zone_plz_ranges')) {
                                $in = implode(',', array_fill(0, count($srcZoneIds), '?'));
                                $pdo->prepare('DELETE FROM freight_country_zone_plz_ranges WHERE country_zone_id IN ('.$in.')')->execute($srcZoneIds);
                            }
                            $pdo->prepare('DELETE FROM freight_country_zones WHERE country_code=:country AND zone_number=:zone_number')->execute([':country'=>$countryCode, ':zone_number'=>$zoneNumber]);
                        }

                        // Abhängigkeiten explizit lösen, damit es unabhängig von FK-CASCADE/SET NULL stabil ist.
                        if (db_table_exists($pdo, 'offer_freight_tariff_lines')) {
                            $pdo->prepare('UPDATE offer_freight_tariff_lines SET zone_id=NULL, updated_at=NOW() WHERE zone_id=:zone_id')->execute([':zone_id'=>$zoneId]);
                        }
                        if (db_table_exists($pdo, 'freight_tariff_prices')) {
                            $pdo->prepare('DELETE FROM freight_tariff_prices WHERE zone_id=:zone_id')->execute([':zone_id'=>$zoneId]);
                        }
                        if (db_table_exists($pdo, 'freight_tariff_zone_plz_ranges')) {
                            $pdo->prepare('DELETE FROM freight_tariff_zone_plz_ranges WHERE zone_id=:zone_id')->execute([':zone_id'=>$zoneId]);
                        }
                        $delete = $pdo->prepare('DELETE FROM freight_tariff_zones WHERE id=:zone_id AND tariff_set_id=:set_id');
                        $delete->execute([':zone_id'=>$zoneId, ':set_id'=>$setId]);

                        // Restliche Matrix-Zonen nummerisch sortiert normalisieren.
                        $remaining = $pdo->prepare('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=:set_id ORDER BY CAST(zone_number AS UNSIGNED) ASC, id ASC');
                        $remaining->execute([':set_id'=>$setId]);
                        $sort = 10;
                        $updSort = $pdo->prepare('UPDATE freight_tariff_zones SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id');
                        foreach ($remaining->fetchAll() as $rz) { $updSort->execute([':sort_order'=>$sort, ':id'=>(int)$rz['id']]); $sort += 10; }

                        $pdo->commit();
                        redirect($matrixBasePath.'?set_id='.$setId.'&zone_deleted=1&deleted_zone='.(int)$zoneNumber);
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        redirect($matrixBasePath.'?set_id='.$setId.'&zone_error='.urlencode($e->getMessage()));
                    }
                }

                $postedRows = $_POST['row'] ?? [];
                if (is_array($postedRows)) {
                    $rowUpdate = $pdo->prepare('UPDATE freight_tariff_price_rows SET pallet_count=:pallet_count, weight_from_kg=:weight_from_kg, weight_to_kg=:weight_to_kg, row_label=:row_label, info_text=:info_text, sort_order=:sort_order, updated_at=NOW() WHERE id=:row_id AND tariff_set_id=:set_id');
                    foreach ($postedRows as $rowId => $rowData) {
                        if (!is_array($rowData)) { continue; }
                        $rowId = (int)$rowId;
                        $palletCount = max(0, (int)($rowData['pallet_count'] ?? 0));
                        $rowLabel = trim((string)($rowData['row_label'] ?? ''));
                        $weightFromRaw = str_replace(',', '.', trim((string)($rowData['weight_from_kg'] ?? '')));
                        $weightToRaw = str_replace(',', '.', trim((string)($rowData['weight_to_kg'] ?? '')));
                        $weightFrom = $weightFromRaw !== '' && is_numeric($weightFromRaw) ? max(0, (float)$weightFromRaw) : null;
                        $weightTo = $weightToRaw !== '' && is_numeric($weightToRaw) ? max(0, (float)$weightToRaw) : null;
                        $infoText = mb_substr(trim((string)($rowData['info_text'] ?? '')), 0, 500);
                        $sortOrder = (int)($rowData['sort_order'] ?? 100);
                        if ($rowId <= 0 || $rowLabel === '') { continue; }
                        if ($palletCount <= 0) { $palletCount = $rowId; }
                        if ($weightFrom !== null && $weightTo !== null && $weightFrom > $weightTo) { continue; }
                        try {
                            $rowUpdate->execute([
                                ':pallet_count' => $palletCount,
                                ':weight_from_kg' => $weightFrom,
                                ':weight_to_kg' => $weightTo,
                                ':row_label' => $rowLabel,
                                ':info_text' => $infoText !== '' ? $infoText : null,
                                ':sort_order' => $sortOrder,
                                ':row_id' => $rowId,
                                ':set_id' => $setId,
                            ]);
                        } catch (Throwable $e) {
                            // Bei doppelter Palettenanzahl die Zeile nicht abbrechen lassen; die Preise werden trotzdem gespeichert.
                        }
                    }
                }

                if (is_array($prices)) {
                    foreach ($prices as $rowId => $zonePrices) {
                        $rowId = (int)$rowId;
                        if (!is_array($zonePrices)) continue;
                        foreach ($zonePrices as $zoneId => $value) {
                            $zoneId = (int)$zoneId;
                            $raw = trim((string)$value);
                            if ($raw === '') {
                                continue;
                            }
                            $normalized = str_replace([' ', '.'], ['', ''], $raw);
                            $normalized = str_replace(',', '.', $normalized);
                            $price = round((float)$normalized, 2);

                            $stmt = $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at) VALUES (:set_id,:row_id,:zone_id,:net_price,:currency,NOW(),NOW()) ON DUPLICATE KEY UPDATE net_price=VALUES(net_price), currency=VALUES(currency), updated_at=NOW()');
                            $stmt->execute([
                                ':set_id' => $setId,
                                ':row_id' => $rowId,
                                ':zone_id' => $zoneId,
                                ':net_price' => $price,
                                ':currency' => trim((string)($_POST['currency'] ?? 'EUR')) ?: 'EUR',
                            ]);
                        }
                    }
                }
                redirect($matrixBasePath.'?set_id='.$setId.'&saved=1');
            }

            $sets = $pdo->query('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.is_active=1 ORDER BY s.country_code, zm.sort_order, zm.name, s.pallet_type_code, s.max_weight_from_kg, s.max_weight_to_kg, s.name')->fetchAll();

            // v270: Wartungs-/Filterlogik nach Land → Zonenmodell → Lademittel → Gewicht.
            $filterCountry = strtoupper(substr(wenzel_matrix_filter_value((string)($_GET['filter_country'] ?? '')), 0, 2));
            $filterZoneModel = wenzel_matrix_filter_value((string)($_GET['filter_zone_model'] ?? ''));
            $filterSize = wenzel_matrix_filter_value((string)($_GET['filter_size'] ?? ''));
            $filterWeight = wenzel_matrix_filter_value((string)($_GET['filter_weight'] ?? ''));
            $countryOptions = [];
            $zoneModelOptions = [];
            $sizeOptions = [];
            $weightOptions = [];
            foreach ($sets as $matrixSet) {
                $countryOptions[strtoupper((string)($matrixSet['country_code'] ?? ''))] = strtoupper((string)($matrixSet['country_code'] ?? ''));
                $zoneModelKey = (string)($matrixSet['zone_model_id'] ?? '');
                $zoneModelLabel = wenzel_zone_model_label($matrixSet);
                if ($zoneModelKey !== '') { $zoneModelOptions[$zoneModelKey] = $zoneModelLabel; }
                $sizeKey = trim((string)($matrixSet['pallet_type_code'] ?? ''));
                $sizeLabel = trim((string)($matrixSet['pallet_type_name'] ?? $sizeKey));
                if ($sizeKey !== '') { $sizeOptions[$sizeKey] = $sizeLabel ?: $sizeKey; }
                $weightKey = (string)($matrixSet['max_weight_from_kg'] ?? 0).'|'.(string)($matrixSet['max_weight_to_kg'] ?? ($matrixSet['max_weight_kg'] ?? ''));
                $weightOptions[$weightKey] = wenzel_weight_class_label($matrixSet);
            }
            ksort($countryOptions); asort($zoneModelOptions); asort($sizeOptions); asort($weightOptions);
            $visibleSets = array_values(array_filter($sets, static function(array $matrixSet) use ($filterCountry, $filterZoneModel, $filterSize, $filterWeight): bool {
                if ($filterCountry !== '' && strtoupper((string)($matrixSet['country_code'] ?? '')) !== $filterCountry) { return false; }
                if ($filterZoneModel !== '' && (string)($matrixSet['zone_model_id'] ?? '') !== $filterZoneModel) { return false; }
                if ($filterSize !== '' && (string)($matrixSet['pallet_type_code'] ?? '') !== $filterSize) { return false; }
                if ($filterWeight !== '') {
                    $weightKey = (string)($matrixSet['max_weight_from_kg'] ?? 0).'|'.(string)($matrixSet['max_weight_to_kg'] ?? ($matrixSet['max_weight_kg'] ?? ''));
                    if ($weightKey !== $filterWeight) { return false; }
                }
                return true;
            }));
            if (!$visibleSets) { $visibleSets = $sets; }

            $set = null;
            if ($setId > 0) {
                $stmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
                $stmt->execute([':id'=>$setId]);
                $set = $stmt->fetch() ?: null;
            }
        echo $this->render('settings/tariff-matrix', get_defined_vars());
    }
    public function legacyTariffMatrix(): never { $this->redirect('/admin/settings/tariff-matrix'); }
    public function matrixAdmin(): void
    {
            require_login(); Auth::requirePermission('offers.tariffs'); require_offers_ready(); require_offer_blocks_ready(); require_freight_tariff_ready(); $pdo=Database::pdo();

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $action = (string)($_POST['action'] ?? '');
                if ($action === 'clone_matrix') {
                    $sourceId = (int)($_POST['source_set_id'] ?? 0);
                    $countryCode = strtoupper(substr(trim((string)($_POST['country_code'] ?? '')), 0, 2));
                    $name = trim((string)($_POST['name'] ?? ''));
                    $palletName = trim((string)($_POST['pallet_type_name'] ?? ''));
                    $palletCode = trim((string)($_POST['pallet_type_code'] ?? ''));
                    $palletType = null;
                    if (db_table_exists($pdo, 'freight_pallet_types') && $palletCode !== '') {
                        $ptStmt = $pdo->prepare('SELECT * FROM freight_pallet_types WHERE code=:code AND is_active=1 LIMIT 1');
                        $ptStmt->execute([':code'=>$palletCode]);
                        $palletType = $ptStmt->fetch() ?: null;
                    }
                    if (!$palletType) { redirect('/admin/offers/matrix-admin?error=loading_unit_required'); }
                    $palletCode = (string)$palletType['code'];
                    $palletName = (string)$palletType['name'];
                    $weightFrom = ($_POST['max_weight_from_kg'] ?? '') !== '' ? (float)$_POST['max_weight_from_kg'] : 0.0;
                    $weightTo = ($_POST['max_weight_to_kg'] ?? '') !== '' ? (float)$_POST['max_weight_to_kg'] : null;
                    wenzel_ensure_freight_pallet_height_column($pdo);
            $sourceStmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id LIMIT 1');
                    $sourceStmt->execute([':id'=>$sourceId]); $src=$sourceStmt->fetch();
                    if ($src && $countryCode !== '' && $name !== '') {
                        $pdo->beginTransaction();
                        try {
                            $pdo->prepare('INSERT INTO freight_tariff_sets (name, description, tariff_basis, country_code, country_scope, pallet_type_code, pallet_type_name, pallet_length_cm, pallet_width_cm, max_weight_kg, max_weight_from_kg, max_weight_to_kg, matrix_key, valid_from, valid_to, currency, is_default, is_active, created_by, updated_by, created_at, updated_at) VALUES (:name,:description,:tariff_basis,:country_code,:country_scope,:pallet_type_code,:pallet_type_name,:pallet_length_cm,:pallet_width_cm,:max_weight_kg,:max_weight_from_kg,:max_weight_to_kg,:matrix_key,:valid_from,:valid_to,:currency,0,1,:created_by,:updated_by,NOW(),NOW())')->execute([
                                ':name'=>$name, ':description'=>(string)($src['description'] ?? ''), ':tariff_basis'=>(string)($src['tariff_basis'] ?? 'PAL'), ':country_code'=>$countryCode, ':country_scope'=>trim((string)($_POST['country_scope'] ?? ($src['country_scope'] ?? ''))), ':pallet_type_code'=>$palletCode ?: (string)($src['pallet_type_code'] ?? ''), ':pallet_type_name'=>$palletName ?: (string)($src['pallet_type_name'] ?? ''), ':pallet_length_cm'=>($palletType['length_cm'] ?? '') !== '' ? (float)$palletType['length_cm'] : null, ':pallet_width_cm'=>($palletType['width_cm'] ?? '') !== '' ? (float)$palletType['width_cm'] : null, ':max_weight_kg'=>$weightTo, ':max_weight_from_kg'=>$weightFrom, ':max_weight_to_kg'=>$weightTo, ':matrix_key'=>$countryCode.'|'.($palletCode ?: ($src['pallet_type_code'] ?? '')).'|'.$weightFrom.'-'.($weightTo ?? 'open'), ':valid_from'=>($_POST['valid_from'] ?? '') ?: null, ':valid_to'=>($_POST['valid_to'] ?? '') ?: null, ':currency'=>(string)($src['currency'] ?? 'EUR'), ':created_by'=>current_user_id(), ':updated_by'=>current_user_id()
                            ]);
                            $newSetId=(int)$pdo->lastInsertId();
                            $zoneMap=[]; $zones=$pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:id ORDER BY CAST(zone_number AS UNSIGNED) ASC, sort_order ASC, id ASC'); $zones->execute([':id'=>$sourceId]);
                            foreach($zones->fetchAll() as $z){ $pdo->prepare('INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at) VALUES (:set,:zone_number,:zone_name,:description,:sort_order,NOW(),NOW())')->execute([':set'=>$newSetId, ':zone_number'=>$z['zone_number'], ':zone_name'=>$z['zone_name'], ':description'=>$z['description'], ':sort_order'=>$z['sort_order']]); $newZone=(int)$pdo->lastInsertId(); $zoneMap[(int)$z['id']]=$newZone; $plz=$pdo->prepare('SELECT * FROM freight_tariff_zone_plz_ranges WHERE zone_id=:id'); $plz->execute([':id'=>(int)$z['id']]); foreach($plz->fetchAll() as $pr){ $pdo->prepare('INSERT INTO freight_tariff_zone_plz_ranges (zone_id,country_code,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:country_code,:plz_from,:plz_to,:label,:sort_order,NOW(),NOW())')->execute([':zone'=>$newZone, ':country_code'=>$countryCode, ':plz_from'=>$pr['plz_from'], ':plz_to'=>$pr['plz_to'], ':label'=>$pr['label'], ':sort_order'=>$pr['sort_order']]); } }
                            $rowMap=[]; $rows=$pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:id ORDER BY sort_order,pallet_count'); $rows->execute([':id'=>$sourceId]);
                            foreach($rows->fetchAll() as $r){ $pdo->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id,pallet_count,weight_from_kg,weight_to_kg,row_label,info_text,sort_order,created_at,updated_at) VALUES (:set,:pallet_count,:weight_from_kg,:weight_to_kg,:row_label,:info_text,:sort_order,NOW(),NOW())')->execute([':set'=>$newSetId, ':pallet_count'=>$r['pallet_count'], ':weight_from_kg'=>$r['weight_from_kg'] ?? null, ':weight_to_kg'=>$r['weight_to_kg'] ?? null, ':row_label'=>$r['row_label'], ':info_text'=>$r['info_text'] ?? null, ':sort_order'=>$r['sort_order']]); $rowMap[(int)$r['id']]=(int)$pdo->lastInsertId(); }
                            $prices=$pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:id'); $prices->execute([':id'=>$sourceId]);
                            foreach($prices->fetchAll() as $pr){ if(isset($rowMap[(int)$pr['price_row_id']],$zoneMap[(int)$pr['zone_id']])){ $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id,price_row_id,zone_id,net_price,currency,created_at,updated_at) VALUES (:set,:row,:zone,:price,:currency,NOW(),NOW())')->execute([':set'=>$newSetId, ':row'=>$rowMap[(int)$pr['price_row_id']], ':zone'=>$zoneMap[(int)$pr['zone_id']], ':price'=>$pr['net_price'], ':currency'=>$pr['currency']]); } }
                            $pdo->commit(); redirect('/admin/settings/tariff-matrix?set_id='.$newSetId.'&created=1');
                        } catch (Throwable $e) { if($pdo->inTransaction()){$pdo->rollBack();} redirect('/admin/offers/matrix-admin?error=clone'); }
                    }
                }
            }

            $sets=$pdo->query('SELECT s.*, COUNT(DISTINCT z.id) AS zone_count, COUNT(DISTINCT r.id) AS row_count FROM freight_tariff_sets s LEFT JOIN freight_tariff_zones z ON z.tariff_set_id=s.id LEFT JOIN freight_tariff_price_rows r ON r.tariff_set_id=s.id GROUP BY s.id ORDER BY s.country_code,s.pallet_type_code,s.max_weight_from_kg,s.name')->fetchAll();
            if (db_table_exists($pdo, 'freight_pallet_types')) { wenzel_ensure_freight_pallet_short_label_column($pdo); }
            $palletTypeOptionsForClone = db_table_exists($pdo, 'freight_pallet_types') ? $pdo->query('SELECT * FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name')->fetchAll() : [];
        echo $this->render('settings/matrix-admin', get_defined_vars());
    }
    public function priceAdjustments(): void { (new OfferPriceAdjustmentSettingsService())->handle(); }
}
