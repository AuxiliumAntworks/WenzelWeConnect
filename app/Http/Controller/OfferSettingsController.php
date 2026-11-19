<?php

namespace App\Http\Controller;

use App\Services\ZoneModelImportService;
use App\Services\FreightMatrixImportService;
use App\Services\FreightMatrixCatalogService;
use App\Services\OfferBlockCatalogActionService;
use App\Services\OfferBlockCatalogDataService;
use App\Services\OfferBlockGroupSettingsService;
use App\Services\OfferNumberingSettingsService;
use App\Services\OfferServicesSettingsService;
use App\Services\OfferSvsInsuranceSettingsService;
use App\Services\OfferTariffCountrySettingsService;
use App\Services\OfferPriceAdjustmentSettingsService;
use App\Services\LoadEquipmentCatalogService;
use App\Services\OfferWarehouseCatalogService;
use App\Tenancy\TenantWarehouseCatalogSettings;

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
        \App\Http\OfferModuleAccess::requireReady();
        $groups = \App\Admin\SettingsNavigationCatalog::groups();
        if (\App\Http\Controller\TenantDesignController::enabled()) {
            $navigation=\App\Tenancy\TenantMenuPresentation::navigation(['settings'=>['label'=>'Einstellungen','sections'=>$groups]],Auth::user());
            $groups=$navigation['settings']['sections'];
        }
        return $this->render('settings/offers', ['settingsGroups'=>$groups]);
    }

    public function weightClasses(): void
    {
        \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Services\FreightMatrixCatalogService::requireReady(); $pdo=Database::pdo();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check(); $id=(int)($_POST['id'] ?? 0); $code=strtoupper(trim((string)($_POST['code'] ?? ''))); $name=trim((string)($_POST['name'] ?? ''));
            if($code===''||$name===''){redirect('/system/settings/weight-classes?error=missing');}
            $data=[':code'=>$code,':name'=>$name,':weight_from_kg'=>(float)($_POST['weight_from_kg'] ?? 0),':weight_to_kg'=>(($_POST['weight_to_kg'] ?? '')!==''?(float)$_POST['weight_to_kg']:null),':description'=>trim((string)($_POST['description'] ?? '')),':is_active'=>isset($_POST['is_active'])?1:0,':sort_order'=>(int)($_POST['sort_order'] ?? 100)];
            if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_weight_classes SET code=:code,name=:name,weight_from_kg=:weight_from_kg,weight_to_kg=:weight_to_kg,description=:description,is_active=:is_active,sort_order=:sort_order,updated_at=NOW() WHERE id=:id')->execute($data);}
            else{$pdo->prepare('INSERT INTO freight_weight_classes (code,name,weight_from_kg,weight_to_kg,description,is_active,sort_order,created_at,updated_at) VALUES (:code,:name,:weight_from_kg,:weight_to_kg,:description,:is_active,:sort_order,NOW(),NOW())')->execute($data);}
            redirect('/system/settings/weight-classes?saved=1');
        }
        $editId=(int)($_GET['edit'] ?? 0);$edit=null;if($editId>0){$stmt=$pdo->prepare('SELECT * FROM freight_weight_classes WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        $form=$edit ?: ['id'=>0,'code'=>'','name'=>'','weight_from_kg'=>0,'weight_to_kg'=>'','description'=>'','sort_order'=>100,'is_active'=>1];
        $rows=$pdo->query('SELECT * FROM freight_weight_classes ORDER BY is_active DESC,sort_order,weight_from_kg,name')->fetchAll();
        echo $this->render('settings/weight-classes',['form'=>$form,'rows'=>$rows]);
    }

    public function countryRegions(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
        $result = \App\Services\CountryRegionSettingsService::process(Database::pdo(), $_GET, $_POST, $_SERVER);
        if (isset($result['redirect'])) { $this->redirect($result['redirect']); }
        if (isset($result['migration'])) { echo $this->render('settings/migration-required', ['title'=>'Bundesländer & Regionen', 'subtitle'=>'Regionen je Land zentral verwalten.', 'migration'=>$result['migration']]); return; }
        echo $this->render('settings/country-regions', $result['data']);
    }

    public function globalVariables(): void
    {
        \App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();
        if(!\App\Services\OfferTextVariableService::globalVariablesReady()){echo $this->render('settings/migration-required',['title'=>'Globale Variablen noch nicht installiert','subtitle'=>'Die Variablenverwaltung benötigt ein Datenbankupdate.','migration'=>'047_text_templates_variables_alignment.sql']);return;}
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action'] ?? 'save_variable');$id=(int)($_POST['id'] ?? 0);
            if($action==='delete_variable'){if($id>0){$pdo->prepare('UPDATE global_text_variables SET is_active=0,updated_by=:user,updated_at=NOW() WHERE id=:id')->execute([':user'=>current_user_id(),':id'=>$id]);}redirect('/system/settings/global-variables?saved=1');}
            $key=trim(trim((string)($_POST['variable_key'] ?? '')),'{} ');$key=preg_replace('/[^a-zA-Z0-9_.-]+/','.',$key) ?: '';$label=trim((string)($_POST['label'] ?? '')) ?: $key;
            if($key===''){redirect('/system/settings/global-variables?error=key');}
            $params=[':variable_key'=>$key,':label'=>$label,':variable_value'=>\App\Services\OfferTextVariableService::globalPlainValue($_POST['variable_value'] ?? ''),':description'=>\App\Services\OfferTextVariableService::globalPlainValue($_POST['description'] ?? ''),':is_active'=>isset($_POST['is_active'])?1:0,':sort_order'=>(int)($_POST['sort_order'] ?? 100),':updated_by'=>current_user_id()];
            if($id>0){$params[':id']=$id;$pdo->prepare('UPDATE global_text_variables SET variable_key=:variable_key,label=:label,variable_value=:variable_value,description=:description,is_active=:is_active,sort_order=:sort_order,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute($params);}
            else{$params[':created_by']=current_user_id();$pdo->prepare('INSERT INTO global_text_variables (variable_key,label,variable_value,description,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:variable_key,:label,:variable_value,:description,:is_active,:sort_order,:created_by,:updated_by,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),variable_value=VALUES(variable_value),description=VALUES(description),is_active=VALUES(is_active),sort_order=VALUES(sort_order),updated_by=VALUES(updated_by),updated_at=NOW()')->execute($params);$id=(int)$pdo->lastInsertIdForTable('global_text_variables');}
            redirect('/system/settings/global-variables'.($id?'?edit='.$id.'&saved=1':'?saved=1'));
        }
        $edit=null;$editId=(int)($_GET['edit'] ?? 0);if($editId>0){$stmt=$pdo->prepare('SELECT * FROM global_text_variables WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        $form=$edit ?: ['id'=>0,'variable_key'=>'','label'=>'','variable_value'=>'','description'=>'','is_active'=>1,'sort_order'=>100];
        $form['variable_value']=\App\Services\OfferTextVariableService::globalPlainValue($form['variable_value'] ?? '');$form['description']=\App\Services\OfferTextVariableService::globalPlainValue($form['description'] ?? '');
        echo $this->render('settings/global-variables',['form'=>$form,'edit'=>$edit,'systemVariables'=>\App\Services\OfferTextVariableService::systemVariableCatalog(),'rows'=>$pdo->query('SELECT * FROM global_text_variables ORDER BY is_active DESC,sort_order,variable_key')->fetchAll()]);
    }

    public function warehouseLogistics(): void
    {
        $pdo=Database::pdo();$settings=new TenantWarehouseCatalogSettings($pdo);
        if(!$settings->ready()){echo $this->render('settings/migration-required',['title'=>'Lagerlogistik je Mandant noch nicht installiert','subtitle'=>'Die Lagerlogistik-Kataloge benötigen ein Datenbankupdate.','migration'=>'354_tenant_warehouse_catalogs.sql']);return;}
        try{
            $tenant=$settings->currentTenant();$code=$pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$code->execute([$tenant]);
            $isWenzel=$code->fetchColumn()==='wenzel';
            if($isWenzel&&\App\Core\DatabaseSchema::tableExists($pdo,'offer_block_categories')&&(int)$pdo->query('SELECT COUNT(*) FROM offer_block_categories')->fetchColumn()>0)OfferWarehouseCatalogService::ensureBlock($pdo,(int)current_user_id());
            $error='';
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                csrf_check();$postedTenant=filter_var($_POST['tenant_id']??null,FILTER_VALIDATE_INT);$revision=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT);
                if($postedTenant!==$tenant||$revision===false||$revision<0)throw new \DomainException('Arbeitsmandant wurde gewechselt oder der Formularstand ist ungültig. Bitte neu laden.');
                $settings->save((int)current_user_id(),$tenant,$revision,$_POST);redirect('/system/settings/warehouse-logistics?saved=1');
            }
            echo $this->render('settings/warehouse-logistics',$settings->load($tenant)+compact('error'));
        }catch(\App\Tenancy\PermissionConflict $exception){http_response_code(409);$tenant=$settings->currentTenant();echo $this->render('settings/warehouse-logistics',$settings->load($tenant)+['error'=>$exception->getMessage()]);}
        catch(\DomainException|\InvalidArgumentException $exception){http_response_code(422);$tenant=$settings->currentTenant();echo $this->render('settings/warehouse-logistics',$settings->load($tenant)+['error'=>$exception->getMessage()]);}
    }

    public function offerValidation(): void
    {
        \App\Http\OfferModuleAccess::requireReady();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$defaults=\App\Services\OfferValidationService::baseRuleDefaults();$action=trim((string)($_POST['action'] ?? 'save'));$save=[];
            foreach($defaults as $key=>$rule){
                if($action==='reset_defaults'){$save[$key]=['active'=>(int)$rule['active'],'level'=>(string)$rule['level']];continue;}
                $level=strtolower(trim((string)($_POST['level'][$key] ?? $rule['level'])));if(!in_array($level,['red','yellow'],true)){$level=(string)$rule['level'];}
                $save[$key]=['active'=>isset($_POST['active'][$key])?1:0,'level'=>$level];
            }
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'offer_validation_base_rules_json',json_encode($save,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'json','Angebotsprüfung: Grundprüfungen','Aktivierung und Schweregrad der globalen Angebots-Grundprüfungen.');
            Audit::log('settings.offer_validation.updated',current_user_id(),'settings','offer_validation',['action'=>$action,'rules'=>$save]);
            redirect('/system/settings/offer-validation?saved=1');
        }
        $grouped=[];foreach(\App\Services\OfferValidationService::baseRules() as $key=>$rule){$grouped[(string)($rule['group'] ?? 'Sonstige')][$key]=$rule;}
        echo $this->render('settings/offer-validation',['groupedRules'=>$grouped]);
    }

    public function packageSizes(): void
    {
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();
        FreightMatrixCatalogService::requireReady();
        $pdo = Database::pdo();
        $service = new LoadEquipmentCatalogService();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            try {
                $service->save($pdo, $_POST);
                redirect('/system/settings/package-sizes?saved=1');
            } catch (RuntimeException $exception) {
                $error = in_array($exception->getMessage(), ['missing', 'migration'], true) ? $exception->getMessage() : 'save';
                redirect('/system/settings/package-sizes?error='.$error);
            }
        }
        echo $this->render('settings/package-sizes', $service->pageData($pdo, (int)($_GET['edit'] ?? 0)));
    }

    public function sectors(): void
    {
        \App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();\App\Services\OfferBlockSectorSchemaService::ensure($pdo);
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action'] ?? 'save_sector');$original=\App\Services\OfferBlockSectorService::codeFromName((string)($_POST['original_code'] ?? ''));
            if($action==='delete_sector'){if($original!==''){$pdo->prepare('UPDATE offer_block_sectors SET is_active=0,updated_at=NOW() WHERE code=:code')->execute([':code'=>$original]);}redirect('/system/settings/sectors?saved=1');}
            $name=trim((string)($_POST['name'] ?? ''));$code=\App\Services\OfferBlockSectorService::codeFromName((string)(trim((string)($_POST['code'] ?? '')) ?: $name));
            if($name===''||$code===''){redirect('/system/settings/sectors?error=required');}
            try{
                if($original!==''&&$code!==$original){$check=$pdo->prepare('SELECT 1 FROM offer_block_sectors WHERE code=:code LIMIT 1');$check->execute([':code'=>$code]);if($check->fetchColumn()){redirect('/system/settings/sectors?error=duplicate');}}
                $data=[':code'=>$code,':name'=>$name,':description'=>trim((string)($_POST['description'] ?? '')),':sort_order'=>(int)($_POST['sort_order'] ?? 100),':is_active'=>isset($_POST['is_active'])?1:0];
                if($original!==''){$data[':original_code']=$original;$pdo->prepare('UPDATE offer_block_sectors SET code=:code,name=:name,description=:description,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE code=:original_code')->execute($data);}
                else{$pdo->prepare('INSERT INTO offer_block_sectors (code,name,description,sort_order,is_active,created_at,updated_at) VALUES (:code,:name,:description,:sort_order,:is_active,NOW(),NOW())')->execute($data);}
            }catch(Throwable $e){error_log('sector save failed: '.$e->getMessage());redirect('/system/settings/sectors?error=duplicate');}
            redirect('/system/settings/sectors?saved=1');
        }
        $edit=['code'=>'','name'=>'','description'=>'','sort_order'=>100,'is_active'=>1];$editCode=\App\Services\OfferBlockSectorService::codeFromName((string)($_GET['edit'] ?? ''));
        if($editCode!==''){$stmt=$pdo->prepare('SELECT * FROM offer_block_sectors WHERE code=:code LIMIT 1');$stmt->execute([':code'=>$editCode]);$edit=$stmt->fetch() ?: $edit;}
        echo $this->render('settings/code-catalog',['pageTitle'=>'Sparten','subtitle'=>'Zentrale Sparten für Bausteine, Leistungen und Angebotslogik.','description'=>'Diese Liste wird für Bausteine und die Leistungsdatenbasis verwendet.','basePath'=>'/system/settings/sectors','entityLabel'=>'Sparte','edit'=>$edit,'rows'=>$pdo->query('SELECT * FROM offer_block_sectors ORDER BY is_active DESC,sort_order,name,code')->fetchAll(),'deleteAction'=>'delete_sector']);
    }

    public function serviceCategories(): void
    {
        \App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();\App\Services\OfferServiceCatalogService::categoriesSchemaEnsure();
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action'] ?? 'save');$original=trim((string)($_POST['original_code'] ?? ''));
            if($action==='delete_category'&&$original!==''){$pdo->prepare('UPDATE offer_service_categories SET is_active=0,updated_at=NOW() WHERE code=:code')->execute([':code'=>$original]);redirect('/system/settings/service-categories?saved=1');}
            $name=trim((string)($_POST['name'] ?? ''));if($name===''){redirect('/system/settings/service-categories?error=name');}
            $code=\App\Services\OfferServiceCatalogService::categoryCodeFromName((string)($_POST['code'] ?? $name)) ?: \App\Services\OfferServiceCatalogService::categoryCodeFromName($name);
            $params=[':code'=>$code,':name'=>$name,':description'=>trim((string)($_POST['description'] ?? '')),':sort_order'=>(int)($_POST['sort_order'] ?? 100),':is_active'=>isset($_POST['is_active'])?1:0];
            if($original!==''&&$original!==$code){
                $check=$pdo->prepare('SELECT 1 FROM offer_service_categories WHERE code=:code LIMIT 1');$check->execute([':code'=>$code]);if($check->fetchColumn()){redirect('/system/settings/service-categories?edit='.rawurlencode($original).'&error=code');}
                $params[':original_code']=$original;$pdo->prepare('UPDATE offer_service_categories SET code=:code,name=:name,description=:description,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE code=:original_code')->execute($params);
                $pdo->prepare('UPDATE offer_service_options SET category_code=:code WHERE category_code=:original_code')->execute([':code'=>$code,':original_code'=>$original]);
                if(\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options','category_codes_json')){
                    $rows=$pdo->prepare('SELECT id,category_code,category_codes_json FROM offer_service_options WHERE category_code=:original_code OR category_codes_json LIKE :needle');$rows->execute([':original_code'=>$original,':needle'=>'%"'.$original.'"%']);
                    $update=$pdo->prepare('UPDATE offer_service_options SET category_code=:category_code,category_codes_json=:category_codes_json WHERE id=:id');
                    foreach($rows->fetchAll() as $row){$decoded=json_decode((string)($row['category_codes_json']??''),true);$raw=is_array($decoded)?$decoded:(preg_split('/[,;\s]+/u',(string)($row['category_codes_json']??''))?:[]);if(!$raw&&trim((string)($row['category_code']??''))!==''){$raw=[(string)$row['category_code']];}$codes=array_values(array_unique(array_filter(array_map(static fn($value): string=>trim((string)$value)===$original?$code:trim((string)$value),$raw))));$update->execute([':category_code'=>($codes[0]??'')!==''?$codes[0]:null,':category_codes_json'=>json_encode($codes,JSON_UNESCAPED_UNICODE),':id'=>(int)$row['id']]);}
                }
            }elseif($original!==''){$params[':original_code']=$original;$pdo->prepare('UPDATE offer_service_categories SET code=:code,name=:name,description=:description,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE code=:original_code')->execute($params);}
            else{$pdo->prepare('INSERT INTO offer_service_categories (code,name,description,sort_order,is_active,created_at,updated_at) VALUES (:code,:name,:description,:sort_order,:is_active,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),sort_order=VALUES(sort_order),is_active=VALUES(is_active),updated_at=NOW()')->execute($params);}
            redirect('/system/settings/service-categories?saved=1');
        }
        $edit=['code'=>'','name'=>'','description'=>'','sort_order'=>100,'is_active'=>1];$editCode=trim((string)($_GET['edit'] ?? ''));if($editCode!==''){$stmt=$pdo->prepare('SELECT * FROM offer_service_categories WHERE code=:code LIMIT 1');$stmt->execute([':code'=>$editCode]);$edit=$stmt->fetch() ?: $edit;}
        echo $this->render('settings/code-catalog',['pageTitle'=>'Leistungskategorien','subtitle'=>'Kategorien für zentrale Leistungen wie Stückgut, Teilladung und Komplettladung.','description'=>'Kategorien steuern die Sichtbarkeit zentraler Leistungen in speziellen Baustein-Kontexten.','basePath'=>'/system/settings/service-categories','entityLabel'=>'Kategorie','edit'=>$edit,'rows'=>$pdo->query('SELECT * FROM offer_service_categories ORDER BY is_active DESC,sort_order,name')->fetchAll(),'deleteAction'=>'delete_category']);
    }

    public function offerRejectionReasons(): void
    {
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            \App\Services\OfferRejectionService::save($pdo, $_POST);
            redirect('/system/settings/offer-rejection-reasons?saved=1');
        }
        echo $this->render('settings/offer-rejection-reasons', [
            'rejectionReasons'=>\App\Services\OfferRejectionService::options($pdo, false),
        ]);
    }

    public function offerStatuses(): void
    {
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        \App\Services\OfferApprovalSchemaService::ensureStatuses($pdo);
        \App\Services\OfferStatusSchemaService::seed($pdo);
        \App\Services\OfferRejectionSchemaService::ensure($pdo);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            \App\Services\OfferStatusService::save($pdo, $_POST);
            \App\Services\OfferRejectionService::save($pdo, $_POST);
            \App\Services\OfferStatusColorService::save($pdo, $_POST);
            redirect('/system/settings/offer-statuses?saved=1');
        }
        echo $this->render('settings/offer-statuses', [
            'rows'=>\App\Services\OfferStatusService::rows($pdo),
            'editLockAvailable'=>\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_statuses', 'is_edit_locked'),
            'statusColors'=>\App\Services\OfferStatusColorService::load($pdo),
            'rejectionReasons'=>\App\Services\OfferRejectionService::options($pdo, false),
        ]);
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
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();
        $pdo = Database::pdo();
        if (!\App\Services\OfferTextTemplateService::ready()) {
            echo $this->render('settings/migration-required', ['title'=>'Mustertexte noch nicht installiert','subtitle'=>'Die Mustertexte benötigen ein Datenbankupdate.','migration'=>'047_text_templates_variables_alignment.sql']);
            return;
        }
        // CSRF first for POST (before any tenant lookup), as before.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { csrf_check(); }
        // Paket C-II-c1/T8: tenant tabs; the selected tenant's offer administration maintains its own text templates.
        $tenant = null; $tenantContexts = []; $tenantSuffix = '';
        if (\App\Tenancy\TenantOfferTemplateMaintenance::tabsReady($pdo)) {
            $actor = (int)(Auth::user()['id'] ?? 0);
            try {
                $tenantContexts = \App\Tenancy\TenantOfferTemplateMaintenance::contexts($pdo, $actor);
                $tenant = \App\Tenancy\TenantOfferTemplateMaintenance::selected($pdo, $actor, $tenantContexts);
            } catch (\DomainException $error) { http_response_code(403); echo \e($error->getMessage()); return; }
            \App\Tenancy\TenantOfferTemplateMaintenance::requireTenant($pdo, $actor, $tenant);
            $tenantSuffix = '&tenant='.$tenant;
        } else {
            \App\Tenancy\TenantOfferTemplateMaintenance::requireAdministration();
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['action'] ?? 'save_template');
            $id = (int)($_POST['id'] ?? 0);
            $userId = current_user_id();
            if ($action === 'delete_template') {
                \App\Services\OfferTextTemplateService::deactivate($pdo, $id, $userId, $tenant);
                redirect('/system/settings/text-templates?saved=1'.$tenantSuffix);
            }
            if ($action === 'apply_justify_existing_texts') {
                // Changes the shared block library and all offer instances: previous path only.
                if (\App\Tenancy\TenantOfferTemplateMaintenance::active() || ($tenant !== null && $tenant !== \App\Tenancy\TenantLegacyOwner::id($pdo))) { http_response_code(403); echo \e('Die Blocksatz-Übernahme für alle Texte ist nur für den Bestandsmandanten auf dem bisherigen Weg verfügbar.'); return; }
                $counts = \App\Services\OfferTextAlignmentService::justifyAll($userId);
                redirect('/system/settings/text-templates?saved=1&bulk_justify=1&blocks='.$counts['blocks'].'&instances='.$counts['instances'].$tenantSuffix);
            }
            $id = \App\Services\OfferTextTemplateService::save($pdo, $id, $_POST, $userId, $tenant);
            redirect('/system/settings/text-templates?edit='.$id.'&saved=1'.$tenantSuffix);
        }
        $tenantTabs = $tenant === null ? '' : \App\Tenancy\TenantOfferTemplateMaintenance::tabs($tenantContexts, $tenant, '/system/settings/text-templates', 'Mandanten');
        $legacyTenantSelected = !\App\Tenancy\TenantOfferTemplateMaintenance::active() && ($tenant === null || $tenant === \App\Tenancy\TenantLegacyOwner::id($pdo));
        echo $this->render('settings/text-templates', \App\Services\OfferTextTemplateService::settingsData($pdo, (int)($_GET['edit'] ?? 0), $tenant) + compact('tenantTabs', 'tenant', 'legacyTenantSelected'));
    }

    public function intermodalTerminals(): void
    {
        \App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();\App\Services\IntermodalOfferService::schemaEnsure($pdo);
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$id=(int)($_POST['id']??0);
            if(($_POST['action']??'')==='delete'){if($id<=0){redirect('/system/settings/intermodal-terminals?error=delete');}try{$stmt=$pdo->prepare('SELECT name FROM offer_intermodal_terminals WHERE id=:id');$stmt->execute([':id'=>$id]);$name=(string)($stmt->fetchColumn()?:'');$pdo->prepare('DELETE FROM offer_intermodal_terminals WHERE id=:id LIMIT 1')->execute([':id'=>$id]);Audit::log('intermodal_terminal.deleted',current_user_id(),'offer_intermodal_terminals',(string)$id,['name'=>$name]);redirect('/system/settings/intermodal-terminals?deleted=1');}catch(Throwable $e){error_log('intermodal terminal delete failed: '.$e->getMessage());redirect('/system/settings/intermodal-terminals?error=delete');}}
            $name=trim((string)($_POST['name']??''));$code=trim((string)($_POST['code']??''))?:\App\Services\OfferBlockSectorService::codeFromName($name);$direction=trim((string)($_POST['direction']??'both'));if(!isset(\App\Services\IntermodalOfferService::directionOptions()[$direction])){$direction='both';}if($name===''){redirect('/system/settings/intermodal-terminals?error=required');}
            // Koordinaten werden seit 05.11.2026 nicht mehr gepflegt; gespeicherte Werte bleiben unverändert.
            $params=[':code'=>$code,':name'=>$name,':direction'=>$direction,':street'=>trim((string)($_POST['street']??'')),':zip'=>trim((string)($_POST['zip']??'')),':city'=>trim((string)($_POST['city']??'')),':country_code'=>strtoupper(substr(trim((string)($_POST['country_code']??'')),0,5)),':notes'=>trim((string)($_POST['notes']??'')),':sort_order'=>(int)($_POST['sort_order']??100),':is_active'=>isset($_POST['is_active'])?1:0];
            try{$check=$pdo->prepare('SELECT 1 FROM offer_intermodal_terminals WHERE code=:code'.($id>0?' AND id<>:id':'').' LIMIT 1');$checkParams=[':code'=>$code];if($id>0){$checkParams[':id']=$id;}$check->execute($checkParams);if($check->fetchColumn()){redirect('/system/settings/intermodal-terminals?error=duplicate');}if($id>0){$params[':id']=$id;$pdo->prepare('UPDATE offer_intermodal_terminals SET code=:code,name=:name,direction=:direction,street=:street,zip=:zip,city=:city,country_code=:country_code,notes=:notes,sort_order=:sort_order,is_active=:is_active,updated_at=NOW() WHERE id=:id')->execute($params);}else{$pdo->prepare('INSERT INTO offer_intermodal_terminals (code,name,direction,street,zip,city,country_code,notes,sort_order,is_active,created_at,updated_at) VALUES (:code,:name,:direction,:street,:zip,:city,:country_code,:notes,:sort_order,:is_active,NOW(),NOW())')->execute($params);}}catch(Throwable $e){error_log('intermodal terminal save failed: '.$e->getMessage());redirect('/system/settings/intermodal-terminals?error=save');}redirect('/system/settings/intermodal-terminals?saved=1');
        }
        $edit=null;$editId=(int)($_GET['edit']??0);if($editId>0){$stmt=$pdo->prepare('SELECT * FROM offer_intermodal_terminals WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;}
        echo $this->render('settings/intermodal-terminals',['edit'=>$edit,'rows'=>$pdo->query('SELECT * FROM offer_intermodal_terminals ORDER BY is_active DESC,sort_order,name')->fetchAll(),'directions'=>\App\Services\IntermodalOfferService::directionOptions(),'countries'=>\App\Services\IntermodalOfferService::countryOptions()]);
    }

    public function offerStructure(): void
    {
        \App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();\App\Services\OfferStructureService::rulesSchemaEnsure($pdo);
        $blockSettings = new \App\Services\OfferStructureBlockSettings($pdo);
        $assignmentError = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'assign_structure_block') {
            csrf_check();
            try {
                [$blockId, $revision] = array_pad(explode(':', (string)($_POST['structure_block'] ?? ''), 2), 2, '');
                $blockSettings->assign((int)current_user_id(), Auth::viewAsRoleId(), (int)$blockId, trim((string)($_POST['insert_area'] ?? '')), $revision);
                redirect('/system/settings/offer-structure?saved=1');
            } catch (\DomainException $error) {
                $assignmentError = $error->getMessage();
                http_response_code(422);
            }
        } elseif(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();
            if(isset($_POST['move_rule'])){[$id,$direction]=array_pad(explode(':',(string)$_POST['move_rule'],2),2,'');$moved=\App\Services\OfferStructureService::ruleMove($pdo,(int)$id,strtolower(trim($direction)));Audit::log('settings.offer_structure.moved',current_user_id(),'settings','offer_structure',['id'=>(int)$id,'move'=>$direction,'moved'=>$moved]);redirect('/system/settings/offer-structure?saved=1');}
            if(($_POST['action']??'')==='reset_defaults'){\App\Services\OfferStructureService::rulesResetDefaults($pdo);Audit::log('settings.offer_structure.reset_defaults',current_user_id(),'settings','offer_structure',[]);redirect('/system/settings/offer-structure?saved=1');}
            $ids=(array)($_POST['rule_id']??[]);$labels=(array)($_POST['label']??[]);$parents=(array)($_POST['parent_key']??[]);$orders=(array)($_POST['sort_order']??[]);$numbering=(array)($_POST['numbering_enabled']??[]);$super=(array)($_POST['is_superblock']??[]);$active=(array)($_POST['is_active']??[]);
            $update=$pdo->prepare('UPDATE offer_structure_rules SET label=:label,parent_key=:parent,sort_order=:sort,numbering_enabled=:numbering,is_superblock=:super,is_active=:active,updated_at=NOW() WHERE id=:id');
            foreach($ids as $index=>$rawId){$id=(int)$rawId;if($id<=0)continue;$label=trim((string)($labels[$index]??''));$parent=trim((string)($parents[$index]??''));$update->execute([':label'=>$label?:'Bereich '.$id,':parent'=>$parent?:null,':sort'=>(int)($orders[$index]??100),':numbering'=>isset($numbering[$index])?1:0,':super'=>isset($super[$index])?1:0,':active'=>isset($active[$index])?1:0,':id'=>$id]);}
            if(trim((string)($_POST['new_area_key']??''))!==''){$key=trim((string)preg_replace('/[^a-z0-9_]/','_',strtolower(trim((string)$_POST['new_area_key']))),'_');if($key!==''){$label=trim((string)($_POST['new_label']??$key));$parent=trim((string)($_POST['new_parent_key']??''));$pdo->prepare('INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) VALUES (:key,:label,:parent,:sort,1,0,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),parent_key=VALUES(parent_key),sort_order=VALUES(sort_order),updated_at=NOW()')->execute([':key'=>$key,':label'=>$label?:$key,':parent'=>$parent?:null,':sort'=>(int)($_POST['new_sort_order']??100)]);}}
            \App\Services\OfferStructureService::rulesNormalizeHierarchy($pdo);
            \App\Services\OfferStructureService::rules(true);Audit::log('settings.offer_structure.updated',current_user_id(),'settings','offer_structure',[]);redirect('/system/settings/offer-structure?saved=1');
        }
        \App\Services\OfferStructureService::rulesNormalizeHierarchy($pdo);
        $rules=$pdo->query('SELECT * FROM offer_structure_rules ORDER BY sort_order,id')->fetchAll()?:[];$parents=array_values(array_filter($rules,static fn(array $rule): bool=>(int)($rule['is_superblock']??0)===1));
        $canAssignBlocks = false;
        try { $blockSettings->authorize((int)current_user_id(), Auth::viewAsRoleId()); $canAssignBlocks = true; } catch (\DomainException) {}
        echo $this->render('settings/offer-structure', [
            'rules'=>$rules, 'parentOptions'=>$parents, 'structureBlocks'=>$blockSettings->rows($rules),
            'blockAssignmentReady'=>$blockSettings->ready(), 'canAssignBlocks'=>$canAssignBlocks,
            'assignmentError'=>$assignmentError,
        ]);
    }

    public function zoneModels(): void
    {
        \App\Http\OfferModuleAccess::requireReady();\App\Services\FreightMatrixCatalogService::requireReady();$pdo=Database::pdo();$tablesReady=\App\Core\DatabaseSchema::cachedTableExists($pdo,'freight_zone_model_zones')&&\App\Core\DatabaseSchema::cachedTableExists($pdo,'freight_zone_model_plz_ranges');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action']??'');
            if($action==='save_zone_model'){$id=(int)($_POST['id']??0);$country=strtoupper(substr(trim((string)($_POST['country_code']??'AT')),0,2))?:'AT';$name=trim((string)($_POST['name']??''));if($name==='')redirect('/system/settings/zone-models?error=missing_name');$data=[':country'=>$country,':name'=>$name,':sender'=>trim((string)($_POST['sender_location_label']??''))?:null,':description'=>trim((string)($_POST['description']??''))?:null,':parcel'=>isset($_POST['is_parcel_shipping'])?1:0,':active'=>isset($_POST['is_active'])?1:0,':sort'=>(int)($_POST['sort_order']??100),':user'=>current_user_id()];if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_zone_models SET country_code=:country,name=:name,sender_location_label=:sender,description=:description,is_parcel_shipping=:parcel,is_active=:active,sort_order=:sort,updated_by=:user,updated_at=NOW() WHERE id=:id')->execute($data);}else{$data[':created']=$data[':user'];$pdo->prepare('INSERT INTO freight_zone_models (country_code,name,sender_location_label,description,is_parcel_shipping,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:country,:name,:sender,:description,:parcel,:active,:sort,:created,:user,NOW(),NOW())')->execute($data);}redirect('/system/settings/zone-models?saved=1&country='.urlencode($country));}
            if($action==='toggle_zone_model'){$pdo->prepare('UPDATE freight_zone_models SET is_active=IF(is_active=1,0,1),updated_by=:user,updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0),':user'=>current_user_id()]);redirect('/system/settings/zone-models?saved=1');}
            // Nutzerauftrag 09.11.2026: zone with its PLZ ranges in one step; errors keep the input on the page.
            if($action==='save_zone'&&$tablesReady){$modelId=(int)($_POST['zone_model_id']??0);$zoneResult=\App\Services\ZoneModelZoneEditor::save($pdo,$modelId,$_POST);if($zoneResult['ok'])redirect('/system/settings/zone-models?edit='.$modelId.'&saved=1&zone='.$zoneResult['zone_id'].'#zone-'.$zoneResult['zone_id']);http_response_code(422);$zoneForm=$zoneResult;}
            if($action==='delete_zone'&&$tablesReady){$modelId=(int)($_POST['zone_model_id']??0);$deleted=\App\Services\ZoneModelZoneEditor::delete($pdo,$modelId,(int)($_POST['zone_id']??0));redirect('/system/settings/zone-models?edit='.$modelId.($deleted?'&zone_deleted=1':'&zone_delete_failed=1').'#zones');}
            if($action==='save_model_zone'&&$tablesReady){$modelId=(int)($_POST['zone_model_id']??0);$id=(int)($_POST['id']??0);$data=[':model'=>$modelId,':number'=>(int)($_POST['zone_number']??1),':name'=>trim((string)($_POST['zone_name']??'')),':description'=>trim((string)($_POST['description']??''))?:null,':sort'=>(int)($_POST['sort_order']??100)];if($modelId<=0||$data[':name']==='')redirect('/system/settings/zone-models?edit='.$modelId.'&error=zone');if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_zone_model_zones SET zone_model_id=:model,zone_number=:number,zone_name=:name,description=:description,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute($data);}else{$pdo->prepare('INSERT INTO freight_zone_model_zones (zone_model_id,zone_number,zone_name,description,sort_order,created_at,updated_at) VALUES (:model,:number,:name,:description,:sort,NOW(),NOW())')->execute($data);}redirect('/system/settings/zone-models?edit='.$modelId.'&saved=1#zones');}
            if($action==='save_model_range'&&$tablesReady){$modelId=(int)($_POST['zone_model_id']??0);$id=(int)($_POST['id']??0);$data=[':zone'=>(int)($_POST['zone_id']??0),':from'=>trim((string)($_POST['plz_from']??'')),':to'=>trim((string)($_POST['plz_to']??'')),':label'=>trim((string)($_POST['label']??''))?:null,':sort'=>(int)($_POST['sort_order']??100)];if($modelId<=0||$data[':zone']<=0||$data[':from']===''||$data[':to']==='')redirect('/system/settings/zone-models?edit='.$modelId.'&error=range');if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_zone_model_plz_ranges SET zone_id=:zone,plz_from=:from,plz_to=:to,label=:label,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute($data);}else{$pdo->prepare('INSERT INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:from,:to,:label,:sort,NOW(),NOW())')->execute($data);}redirect('/system/settings/zone-models?edit='.$modelId.'&saved=1#ranges');}
        }
        $search=trim((string)($_GET['q']??''));$country=strtoupper(substr(trim((string)($_GET['country']??'')),0,2));$editId=(int)($_GET['edit']??0);$modelId=(int)($_GET['model_id']??0);
        if(($_GET['download']??'')==='xlsx'){if(!$tablesReady){http_response_code(409);echo 'Zonenmodell-Export benötigt die erweiterten Tabellen.';return;}\App\Services\FreightMatrixExportService::download('zonenmodelle-'.date('Ymd').'.xlsx',\App\Services\FreightMatrixExportService::zoneModelRows($pdo,$country,$search,$modelId));}
        $where=[];$params=[];if($country!==''){$where[]='zm.country_code=:country';$params[':country']=$country;}if($search!==''){$where[]='(zm.name LIKE :search OR zm.sender_location_label LIKE :search OR zm.description LIKE :search)';$params[':search']='%'.$search.'%';}$join=$tablesReady?'LEFT JOIN freight_zone_model_zones z ON z.zone_model_id=zm.id':'';$stmt=$pdo->prepare('SELECT zm.*,'.($tablesReady?'COUNT(DISTINCT z.id)':'0').' AS zone_count FROM freight_zone_models zm '.$join.' '.($where?'WHERE '.implode(' AND ',$where):'').' GROUP BY zm.id ORDER BY zm.country_code,zm.sort_order,zm.name LIMIT 300');$stmt->execute($params);
        $edit=['id'=>0,'country_code'=>$country?:'AT','name'=>'','sender_location_label'=>'','description'=>'','is_parcel_shipping'=>0,'sort_order'=>100,'is_active'=>1];if($editId>0){$query=$pdo->prepare('SELECT * FROM freight_zone_models WHERE id=:id');$query->execute([':id'=>$editId]);$edit=$query->fetch()?:$edit;}
        $zones=$ranges=[];$zoneEdit=['id'=>0,'zone_number'=>1,'zone_name'=>'','description'=>'','sort_order'=>100];$rangeEdit=['id'=>0,'zone_id'=>0,'plz_from'=>'','plz_to'=>'','label'=>'','sort_order'=>100];if($editId>0&&$tablesReady){$query=$pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE zone_model_id=:id ORDER BY sort_order,zone_number');$query->execute([':id'=>$editId]);$zones=$query->fetchAll();$rangeEdit['zone_id']=$zones[0]['id']??0;$zoneEditId=(int)($_GET['zone_edit']??0);if($zoneEditId>0){$query=$pdo->prepare('SELECT * FROM freight_zone_model_zones WHERE id=:id AND zone_model_id=:model');$query->execute([':id'=>$zoneEditId,':model'=>$editId]);$zoneEdit=$query->fetch()?:$zoneEdit;}$query=$pdo->prepare('SELECT r.*,z.zone_number,z.zone_name FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE z.zone_model_id=:id ORDER BY z.sort_order,r.sort_order,r.plz_from');$query->execute([':id'=>$editId]);$ranges=$query->fetchAll();$rangeEditId=(int)($_GET['range_edit']??0);if($rangeEditId>0){$query=$pdo->prepare('SELECT r.* FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE r.id=:id AND z.zone_model_id=:model');$query->execute([':id'=>$rangeEditId,':model'=>$editId]);$rangeEdit=$query->fetch()?:$rangeEdit;}}
        echo $this->render('settings/zone-models',['countries'=>$pdo->query('SELECT country_code,name FROM freight_countries WHERE is_active=1 ORDER BY name')->fetchAll(),'models'=>$stmt->fetchAll(),'edit'=>$edit,'editId'=>$editId,'country'=>$country,'search'=>$search,'tablesReady'=>$tablesReady,'zones'=>$zones,'ranges'=>$ranges,'zoneEdit'=>$zoneEdit,'rangeEdit'=>$rangeEdit,'zoneForm'=>$zoneForm??null]);
    }

    public function zoneModelImport(): void
    {
        \App\Http\OfferModuleAccess::requireReady();\App\Services\FreightMatrixCatalogService::requireReady();$pdo=Database::pdo();
        $service=new ZoneModelImportService();$raw=(string)($_POST['clipboard_data']??'');$country=strtoupper(substr(trim((string)($_POST['country_code']??'')),0,2));$preview=null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$preview=$service->parse($raw,$country);
            if(($_POST['action']??'')==='import'&& !$preview['errors']){
                $name=trim((string)($_POST['zone_model_name']??''));$mode=(string)($_POST['import_mode']??'new');$existingId=(int)($_POST['existing_zone_model_id']??0);
                if($name===''){$preview['errors'][]='Bezeichnung des Zonenmodells fehlt.';}
                if(!in_array($mode,['new','merge','replace'],true)){$preview['errors'][]='Ungültiger Importmodus.';}
                if($mode!=='new'&&$existingId<=0){$preview['errors'][]='Bitte ein bestehendes Zonenmodell auswählen.';}
                if(!$preview['errors']){
                    try{$modelId=$service->import($pdo,$preview,$name,trim((string)($_POST['sender_location_label']??'')),$mode,$existingId,current_user_id());redirect('/system/settings/zone-models?edit='.$modelId.'&saved=1');}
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
        \App\Http\OfferModuleAccess::requireReady();
        \App\Services\FreightMatrixCatalogService::requireReady();
        $pdo = Database::pdo();
        \App\Services\FreightPalletSchemaService::ensureHeight($pdo);
        \App\Services\FreightPalletSchemaService::ensureShortLabel($pdo);

        $offerId = (int)($_GET['offer_id'] ?? 0);
        $blockInstanceId = (int)($_GET['block_instance_id'] ?? 0);
        \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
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
                [$templateMatrixRows, $templateModel, $templateZoneCount] = \App\Services\FreightMatrixCatalogService::templateRows(
                    $pdo,
                    $selectedZoneModelId,
                    $selectedLoadUnit,
                    $priceRows,
                    $weightTiers
                );
                $fileModelName = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim((string)($templateModel['name'] ?? ('modell_'.$selectedZoneModelId)))) ?: ('modell_'.$selectedZoneModelId);
                $filename = 'frachtmatrix_vorlage_'.strtoupper((string)($templateModel['country_code'] ?? 'AT')).'_'.$fileModelName.'_'.$templateZoneCount.'_zonen_'.$selectedLoadUnit.($weightTiers ? '_gewichtsstaffeln' : '').'.xlsx';
                \App\Services\FreightMatrixExportService::download($filename, $templateMatrixRows);
            } catch (Throwable $e) {
                $downloadError = $e->getMessage();
            }
        }

        $zoneModels = [];
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_zones')) {
            $zoneModels = $pdo->query('SELECT zm.id,zm.country_code,zm.name,zm.sender_location_label,COUNT(DISTINCT z.id) AS zone_count FROM freight_zone_models zm LEFT JOIN freight_zone_model_zones z ON z.zone_model_id=zm.id WHERE zm.is_active=1 GROUP BY zm.id HAVING zone_count>0 ORDER BY zm.country_code,zm.sort_order,zm.name,zm.id')->fetchAll() ?: [];
        }
        $palletTypes = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')
            ? ($pdo->query('SELECT code,name,short_label FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order,name,code')->fetchAll() ?: [])
            : [];
        if ($selectedLoadUnit === '' && $palletTypes) {
            $selectedLoadUnit = trim((string)($palletTypes[0]['code'] ?? ''));
        }

        echo $this->render('offers/freight-template', get_defined_vars());
    }

    public function freight(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Services\FreightMatrixCatalogService::requireReady(); $pdo=Database::pdo(); \App\Services\FreightPalletSchemaService::ensureHeight($pdo); \App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        try {

        $offerId = (int)($_GET['offer_id'] ?? $_POST['offer_id'] ?? 0);
        $blockInstanceId = (int)($_GET['block_instance_id'] ?? $_POST['block_instance_id'] ?? 0);
        $lineId = (int)($_GET['line_id'] ?? $_POST['line_id'] ?? 0);

        // v1135: Kontext für die Matrix-Übernahme robust rekonstruieren.
        // In einzelnen Browser-/Markup-Konstellationen kann ein POST aus dem Frachtkosten-Baustein
        // ohne Hidden-Felder bei /system/offers/freight landen. Dann darf nicht die globale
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
                if (in_array(rtrim($refPath, '/'), ['/system/offers/block-edit', '/system/offers/freight'], true)) {
                    $offerId = (int)($refQuery['offer_id'] ?? 0);
                    if ($blockInstanceId <= 0) {
                        $blockInstanceId = (int)($refQuery['block_instance_id'] ?? ($refQuery['id'] ?? 0));
                    }
                } elseif (rtrim($refPath, '/') === '/system/offers/show') {
                    $offerId = (int)($refQuery['id'] ?? 0);
                }
            }
        }

        // Further tenants (offer mode): own offer and block only; no cross-tenant list of recent offers.
        \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if ($blockInstanceId > 0) \App\Tenancy\LegacyOfferTenantGate::block($offerId, $blockInstanceId);
        if ($offerId <= 0) {
            page_start('Frachtkosten', 'Bitte zuerst ein Angebot auswählen. Die Frachtkosten-Matrix ist immer einem konkreten Angebot und optional einem Frachtkosten-Baustein zugeordnet.');
            echo '<div class="w-actionbar"><div><h2 class="w-card-title">Frachtkosten / Matrix laden</h2><p class="w-card-subtitle">Diese Seite benötigt eine Angebots-ID. Öffne zuerst ein Angebot und dort den Baustein „Frachtkosten“.</p></div><div class="w-actions"><a class="uk-button w-primary" href="/system/offers"><span uk-icon="list"></span> Angebote öffnen</a><a class="uk-button uk-button-default" href="/system/offers/tariff-matrix"><span uk-icon="table"></span> Tarifmatrix verwalten</a></div></div>';
            echo '<div class="uk-alert-warning" uk-alert><h3>Kein Angebot ausgewählt</h3><p>Die Frachtkosten können nicht global bearbeitet werden, weil jede eingefügte Matrix einem Angebot und bei Bedarf einem Baustein zugeordnet wird.</p></div>';
            try {
                $recentOffers = $pdo->query('SELECT o.id, o.offer_number, o.offer_date, c.name AS customer_name FROM offers o LEFT JOIN customers c ON c.id=o.customer_id ORDER BY o.id DESC LIMIT 10')->fetchAll();
                if ($recentOffers) {
                    echo '<div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title">Letzte Angebote</h3><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Angebot</th><th>Kunde</th><th>Datum</th><th></th></tr></thead><tbody>';
                    foreach ($recentOffers as $ro) {
                        echo '<tr><td><strong>'.e((string)($ro['offer_number'] ?: '#'.$ro['id'])).'</strong></td><td>'.e((string)($ro['customer_name'] ?? '')).'</td><td>'.e((string)($ro['offer_date'] ?? '')).'</td><td><a class="uk-button uk-button-default uk-button-small" href="/system/offers/show?id='.(int)$ro['id'].'">Angebot öffnen</a></td></tr>';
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
            echo '<p><a class="uk-button w-primary" href="/system/offers">Angebote öffnen</a> <a class="uk-button uk-button-default" href="/system/offers/tariff-matrix">Tarifmatrix verwalten</a></p>';
            page_end();
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { \App\Http\OfferEditAccess::handleUnlock($pdo, $offerId); }
        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }

        $freightEditStatus = 'open';
        if ($blockInstanceId > 0) {
            $stmt = $pdo->prepare('SELECT id, edit_status FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
            $stmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
            $freightBlock = $stmt->fetch();
            if (!$freightBlock) {
                $blockInstanceId = 0;
            } else {
                $freightEditStatus = (string)$freightBlock['edit_status'];
            }
        }

        $freightImportErrors = [];
        $freightImportDraft = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            if (\App\Services\OfferFreightImportValidation::applies($_POST)) {
                $freightImportErrors = \App\Services\OfferFreightImportValidation::errors($_POST, $_FILES);
            }
            if ($freightImportErrors) {
                http_response_code(422);
                $freightImportDraft = \App\Services\OfferFreightImportValidation::draft($_POST);
            } elseif (isset($_POST['freight_ai_action'])) {
                echo (new FreightMatrixAiImportController())->handle($pdo, $offerId, $blockInstanceId);
                return;
            } else {
                (new \App\Services\OfferFreightSaveService())->handle($pdo, $offerId, $blockInstanceId, $lineId);
            }
        }

        $freightBlockData = $blockInstanceId > 0 ? \App\Services\OfferBlockInstanceService::data($pdo, $blockInstanceId) : [];
        $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForFreightBlock((int)$offerId, (int)$blockInstanceId);
        $matrixDestinationCountry = \App\Services\OfferFreightImportCountry::forBlock($freightBlockData, $recipientCountry);
        $sets = $pdo->query('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.is_active=1'.\App\Tenancy\LegacyOfferResourceFilter::scope($pdo, 'tariff', 's').' ORDER BY s.is_default DESC, s.country_code, zm.sort_order, zm.name, s.pallet_type_name, s.max_weight_from_kg, s.max_weight_to_kg, s.name')->fetchAll();
        $sets = \App\Services\OfferFreightImportCountry::setsForBlock($sets, $matrixDestinationCountry, $freightBlockData);
        // Further tenants: only tariff sets owned by or granted to them (decision C5; the tenant PDF requires it).
        $freightResourceTenant = \App\Tenancy\LegacyOfferTenantGate::tenant();
        if ($freightResourceTenant !== null) { $sets = (new \App\Tenancy\TenantOfferResources($pdo))->filter($freightResourceTenant, 'tariff', $sets); }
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
        // A tariff set chosen via URL must be readable for the tenant as well (no price view of non-granted catalogs).
        \App\Tenancy\LegacyOfferTenantGate::tariff($selectedSetId, false);

        $countryOptions = [];
        try { $countryOptions = \App\Services\CountryCatalogService::options(\App\Core\Database::pdo(), true); } catch (Throwable) { $countryOptions = []; }
        foreach ($sets as $s) {
            $cc = strtoupper(trim((string)($s['country_code'] ?? '')));
            if ($cc !== '' && !isset($countryOptions[$cc])) { $countryOptions[$cc] = $cc; }
        }
        if ($matrixDestinationCountry !== '') {
            $countryOptions = isset($countryOptions[$matrixDestinationCountry]) ? [$matrixDestinationCountry => $countryOptions[$matrixDestinationCountry]] : [$matrixDestinationCountry => \App\Views\OfferDestinationRenderer::countryLabel($matrixDestinationCountry, \App\Services\CountryCatalogService::options($pdo))];
        }
        if ($matrixDestinationCountry !== '') { $selectedCountry = $matrixDestinationCountry; }
        if ($selectedCountry === '') {
            if ($selectedSetId > 0) {
                foreach ($sets as $s) { if ((int)$s['id'] === $selectedSetId) { $selectedCountry = strtoupper((string)$s['country_code']); break; } }
            }
            if ($selectedCountry === '' && $countryOptions) { $selectedCountry = (string)array_key_first($countryOptions); }
            if ($selectedCountry === '' && $sets) { $selectedCountry = strtoupper((string)$sets[0]['country_code']); }
        }

        $zoneModelOptions = [];
        if ($selectedCountry !== '' && \App\Services\FreightMatrixCatalogService::zoneModelsReady()) {
            try {
                $zmStmt = $pdo->prepare('SELECT id, name, sender_location_label, is_active FROM freight_zone_models WHERE country_code=:country AND is_active=1 ORDER BY sort_order, name, id');
                $zmStmt->execute([':country'=>$selectedCountry]);
                $zmRows = $zmStmt->fetchAll();
                if ($freightResourceTenant !== null) { $zmRows = (new \App\Tenancy\TenantOfferResources($pdo))->filter($freightResourceTenant, 'zone_model', $zmRows); }
                foreach ($zmRows as $zmRow) {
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
            if ($zm !== '' && !isset($zoneModelOptions[$zm])) { $zoneModelOptions[$zm] = \App\Services\FreightMatrixCatalogService::zoneModelLabel($s); }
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
            $pc = \App\Services\FreightMatrixCatalogService::loadingUnitCode($s);
            if ($pc === '') { $pc = 'default'; }
            $palletOptions[$pc] = \App\Services\FreightMatrixCatalogService::loadingUnitLabel($s);
        }
        if ($selectedPallet === '') {
            if ($selectedSetId > 0) {
                foreach ($sets as $s) { if ((int)$s['id'] === $selectedSetId) { $selectedPallet = \App\Services\FreightMatrixCatalogService::loadingUnitCode($s); break; } }
            }
            if ($selectedPallet === '' && $palletOptions) { $selectedPallet = (string)array_key_first($palletOptions); }
        }
        foreach ($sets as $s) {
            $pc = \App\Services\FreightMatrixCatalogService::loadingUnitCode($s);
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
                    $selectedPallet = \App\Services\FreightMatrixCatalogService::loadingUnitCode($s);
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
            $existingOfferMatrixRows = \App\Services\OfferFreightMatrixService::lineCount($pdo, $offerId, $selectedSetId, $blockInstanceId);
            if ($existingOfferMatrixRows === 0) {
                $insertedOfferMatrixRows = \App\Services\OfferFreightMatrixService::materialize($pdo, $offerId, $selectedSetId, $blockInstanceId, current_user_id(), false);
                $autoMaterializedOfferMatrix = $insertedOfferMatrixRows > 0;
                if ($autoMaterializedOfferMatrix) { \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $selectedSetId, $blockInstanceId, current_user_id()); }
            }
        }

        $zones=[]; $rows=[]; $prices=[];
        if ($selectedSetId > 0) {
            $z=$pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:set_id ORDER BY zone_number ASC, sort_order ASC, id ASC'); $z->execute([':set_id'=>$selectedSetId]); $zones=$z->fetchAll();
            $r=$pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id ORDER BY sort_order, row_label, pallet_count'); $r->execute([':set_id'=>$selectedSetId]); $rows=$r->fetchAll(); usort($rows, [\App\Services\FreightMatrixCatalogService::class, 'compareRows']);
            $p=$pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:set_id'); $p->execute([':set_id'=>$selectedSetId]);
            foreach($p->fetchAll() as $pr) { $prices[(int)$pr['price_row_id'].'_'.(int)$pr['zone_id']] = (float)$pr['net_price']; }
        }
        $zonePlzMap = \App\Services\FreightZoneLabelService::forZones($pdo, array_map(fn($z) => (int)$z['id'], $zones));
        $selectedSet = null;
        foreach ($sets as $candidateSet) {
            if ((int)$candidateSet['id'] === (int)$selectedSetId) { $selectedSet = $candidateSet; break; }
        }
        $selectedMatrixName = $selectedSet ? \App\Services\FreightMatrixCatalogService::classificationLabel($selectedSet).' · '.(string)$selectedSet['name'] : 'Keine Matrix ausgewählt';

        $lineSelectSql = 'SELECT l.*, s.name AS tariff_name, s.country_code, s.country_scope, s.tariff_basis, s.pallet_type_code, s.pallet_type_name, s.loading_equipment_code, s.loading_equipment_name, s.pallet_height_cm, s.max_weight_from_kg, s.max_weight_to_kg, s.max_weight_kg, z.zone_name, z.zone_number, z.description AS zone_description, z.sort_order AS zone_sort_order, r.row_label, r.pallet_count AS row_pallet_count, r.sort_order AS row_sort_order'.\App\Services\OfferFreightRowHint::masterSelect($pdo).'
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
                    'row_label' => \App\Services\OfferFreightRowLabelService::display($masterRowLabel ?: ('Zeile '.$customerPriceRowId), (string)($freightLineForGrid['from_text'] ?? '')),
                    'sort_order' => (int)($freightLineForGrid['row_sort_order'] ?? $freightLineForGrid['sort_order'] ?? 0),
                    'pallet_count' => (int)($freightLineForGrid['row_pallet_count'] ?? $freightLineForGrid['pallet_count'] ?? 0),
                ];
            }
        }
        $customerRows = array_values($customerRowsById);
        // Nutzerentscheidung 12.11.2026: „Hinweis“ column of the offer matrix (offer value, otherwise master row).
        $offerRowHints = \App\Services\OfferFreightRowHint::byRow($lines);
        $offerRowHintsEditable = \App\Services\OfferFreightRowHint::ready($pdo);
        usort($customerRows, static function(array $a, array $b): int {
            return ((int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0))
                ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        });

        try { $freightPalletTypes = \App\Services\LoadEquipmentCatalogService::freightPalletRows($pdo, true); }
        catch (Throwable) { $freightPalletTypes = []; }
        $basisPalletTypes = $lines && $zones && $customerRows
            ? \App\Services\LoadEquipmentCatalogService::activePalletRows($pdo) : [];
        $countryOptions = \App\Services\CountryCatalogService::options($pdo);
        $zoneModelsByCountry = \App\Services\FreightMatrixPageDataService::zoneModels($pdo);
        $legendShort = $selectedSet ? \App\Services\FreightMatrixCatalogService::loadingUnitShortLabel($pdo, $selectedSet) : '';
        $freightNextUrl = $blockInstanceId > 0
            ? \App\Services\OfferBlockNavigationService::nextUrl($offerId, $blockInstanceId, \App\Services\OfferStructureService::nextBlockId($pdo, $offerId, $blockInstanceId))
            : '';
        $bulkiness=\App\Services\OfferFreightBulkinessService::formData($pdo,$offerId,$blockInstanceId,$selectedSetId);
        $freightTexts = $blockInstanceId > 0 ? \App\Services\OfferFreightTextService::formData($pdo, $offerId, $blockInstanceId) : null;
        // Nutzerauftrag 09.11.2026: zone model overview under "Weitere Einstellungen" only for active global sysadmins.
        $freightZoneModel = is_array($freightTexts) && !Auth::viewAsRoleId() && Auth::isSysadmin()
            ? \App\Services\OfferFreightZoneModelOverview::load($pdo, \App\Services\OfferFreightZoneModelOverview::zoneModelId($freightBlockData, $selectedSet), \App\Http\TenantAreaBoundary::opens(\App\Services\OfferFreightZoneModelOverview::SETTINGS_PATH))
            : null;
        // Nutzerauftrag 09.11.2026: comparison matrix PLZ ↔ zone model and copy action (sysadmin, open offer, exclusive tariff set).
        $freightZoneSync = null;
        if ($freightZoneModel !== null && $freightZoneModel['model'] !== null && $selectedSetId > 0 && $blockInstanceId > 0) {
            $freightZoneSync = \App\Services\OfferFreightZonePlzSync::preview($pdo, $offerId, $blockInstanceId, (int)$selectedSetId, (int)$freightZoneModel['model']['id']);
            $freightZoneSync['allowed'] = \App\Http\TenantAreaBoundary::opens('/system/offers/freight/zone-plz-sync');
            $freightZoneSync['tariff_set_id'] = (int)$selectedSetId;
            $freightZoneSync['error'] = isset($_GET['zone_plz_failed']) ? (string)($_SESSION['freight_zone_plz_error'] ?? 'Die PLZ konnten nicht übernommen werden.') : '';
            unset($_SESSION['freight_zone_plz_error']);
        }
        $freightPriceUnit = $blockInstanceId > 0 && $lines && $zones && $customerRows
            ? \App\Services\OfferFreightPriceUnit::form($offerId, $blockInstanceId, $freightBlockData, \App\Services\FreightPriceUnitCatalog::read($pdo), $freightTexts['draft'] ?? []) : null;
        $offerPdfOpenAllowed = \App\Tenancy\OfferPdfOpenVisibility::allowed($pdo, (int)$offerId);
        echo (new \App\Views\ViewRenderer())->render('offers/freight', get_defined_vars());
        exit;
        } catch (Throwable $e) {
            error_log('Frachtkosten-Seite Fehler: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            \App\Core\ServerErrorMonitor::capture($e);http_response_code(500);
            page_start('Frachtkosten konnten nicht geladen werden', 'Die Seite wurde abgefangen, damit der konkrete Fehler sichtbar wird.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Technischer Fehler in der Frachtkosten-Seite</h3><p>Bitte die untenstehende Meldung prüfen. Häufige Ursache: Live-Datenbankstruktur passt noch nicht zum aktuellen Paket.</p></div>';
            echo '<div class="w-form-panel"><h3 class="w-section-title">Fehlerdetails</h3><pre class="w-debug">'.e($e->getMessage().'\n'.$e->getFile().':'.$e->getLine()).'</pre>';
            echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)($offerId ?? 0).'">Zurück zum Angebot</a> <a class="uk-button uk-button-default" href="/system/settings/tariffs">Tarifmatrizen prüfen</a></p></div>';
            page_end(); exit;
        }
    }
    public function numbering(): void
    {
        echo (new OfferNumberingController())->index();
    }
    public function blockGroups(): void { (new OfferBlockGroupSettingsService())->handle(); }
    public function services(): void { (new OfferServicesSettingsService())->handle('/system/settings/services'); }
    public function legacyServices(): void { (new OfferServicesSettingsService())->handle('/system/offers/services'); }
    /** T6/T7: PDF template settings of the workspace tenant, reachable through the blocks having template settings. */
    private function tenantPdfTemplates(\PDO $pdo): void
    {
        \App\Tenancy\TenantOfferTemplateMaintenance::requireAdministration();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            \App\Tenancy\LegacyOfferTenantGate::denyInTenantMode('Die Pflege der gemeinsamen Bausteinbibliothek');
        }
        header('Cache-Control: no-store');
        $blocks = array_values(array_filter($pdo->query('SELECT * FROM offer_blocks WHERE is_active=1'.(\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_at') ? ' AND deleted_at IS NULL' : '').' ORDER BY sort_order,name,id')->fetchAll(\PDO::FETCH_ASSOC),
            static fn(array $block): bool => \App\Services\OfferBlockPdfTemplatePanel::supports($block)));
        $editBlock = null;
        foreach ($blocks as $block) if ((int)$block['id'] === (int)($_GET['edit'] ?? 0)) $editBlock = $block;
        $pdfTemplatePanel = $editBlock ? \App\Services\OfferBlockPdfTemplatePanel::load($pdo, $editBlock) : [];
        if ($editBlock && empty($pdfTemplatePanel['notice']) && (int)($pdfTemplatePanel['selected'] ?? 0) === 0 && !empty($pdfTemplatePanel['templates'])) {
            $pdfTemplatePanel['selected'] = (int)$pdfTemplatePanel['templates'][0]['id'];
        }
        echo $this->render('settings/blocks-tenant-pdf', compact('blocks', 'editBlock', 'pdfTemplatePanel'));
    }

    public function blocks(): void
    {
        \require_login();
        Auth::requirePermission('offers.blocks');
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();
        $pdo = Database::pdo();
        \App\Services\OfferStructureService::mappingSchemaEnsure($pdo);
        \App\Services\OfferStructureService::rulesSchemaEnsure($pdo);
        \App\Services\IntermodalOfferService::schemaEnsure($pdo);

        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_data_json')) {
            echo $this->render('settings/migration-required', [
                'title' => 'Standard-Werte noch nicht installiert',
                'subtitle' => 'Die Baustein-Bibliothek benötigt ein Datenbankupdate.',
                'migration' => '020_offer_block_default_values.sql',
            ]);
            return;
        }

        // Paket C-II-c2b (decision T6): in a further tenant's workspace this page only maintains the tenant's own PDF
        // templates; the shared block library is neither shown nor changeable there.
        if (\App\Tenancy\TenantOfferTemplateMaintenance::furtherTenant()) { $this->tenantPdfTemplates($pdo); return; }

        $tenantIntroError = '';
        $tenantIntroDraft = null;
        $tenantIntroSubmittedVersion = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if (($_POST['action'] ?? '') === 'save_tenant_cooperation_intro') {
                if (!\App\Tenancy\OfferReadMode::enabled() || Auth::isViewAsActive() || Auth::isImpersonating()) {
                    http_response_code(403); echo 'Mandanteneinstellungen sind im Ansichtswechsel gesperrt.'; return;
                }
                $tenant = filter_var($_POST['tenant_id'] ?? null, FILTER_VALIDATE_INT);
                $blockId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                $version = $_POST['tenant_cooperation_intro_version'] ?? null;
                $template = $_POST['tenant_cooperation_intro_template'] ?? null;
                if (!$tenant || !$blockId || !is_string($version) || !is_string($template)) {
                    http_response_code(422); echo 'Ungültige KV-Einleitungseingabe.'; return;
                }
                $blockStatement = $pdo->prepare('SELECT * FROM offer_blocks WHERE id=?');
                $blockStatement->execute([$blockId]);
                $block = $blockStatement->fetch(PDO::FETCH_ASSOC);
                if (!$block || !\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
                    http_response_code(404); echo 'Einleitungsbaustein nicht gefunden.'; return;
                }
                try {
                    (new \App\Tenancy\TenantCooperationIntroSettings($pdo))->save((int)Auth::user()['id'],(int)$tenant,$version,$template);
                    \redirect('/system/settings/blocks?edit='.$blockId.'&tenant='.$tenant.'&saved=1#cooperation-intro');
                } catch (\App\Tenancy\PermissionConflict $error) {
                    http_response_code(409); $tenantIntroError=$error->getMessage(); $tenantIntroDraft=$template; $tenantIntroSubmittedVersion=$version;
                } catch (\InvalidArgumentException $error) {
                    http_response_code(422); $tenantIntroError=$error->getMessage(); $tenantIntroDraft=$template; $tenantIntroSubmittedVersion=$version;
                } catch (\DomainException $error) {
                    http_response_code(403); echo 'Keine Berechtigung für diese Mandanteneinstellung.'; return;
                }
                $_GET['edit']=$blockId;
                $_GET['tenant']=$tenant;
            } else {
                (new OfferBlockCatalogActionService())->handle($pdo);
            }
        }

        $data = (new OfferBlockCatalogDataService())->load($pdo);
        $editBlock = $data['editBlock'] ?? null;
        if ($editBlock && \App\Services\OfferPdfDocumentService::isIntroBlock($editBlock) && \App\Tenancy\OfferReadMode::enabled()) {
            header('Cache-Control: no-store');
            $data['tenantCooperationIntroMode']=true;
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                $data['tenantCooperationIntroUnavailable']='Mandanteneinstellungen sind im Ansichtswechsel gesperrt.';
            } elseif (!\App\Core\DatabaseSchema::tableExists($pdo,'tenant_cooperation_intro_settings') || !\App\Core\DatabaseSchema::tableExists($pdo,'tenant_cooperation_intro_audit')) {
                $data['tenantCooperationIntroUnavailable']='Die mandantenbezogene KV-Einleitung benötigt das vorbereitete Datenbankupdate.';
            } else {
                $service=new \App\Tenancy\TenantCooperationIntroSettings($pdo);
                $contexts=$service->contexts((int)Auth::user()['id']);
                $data['tenantCooperationIntroContexts']=$contexts;
                if ($contexts) {
                    $tenant=filter_var($_GET['tenant']??$contexts[0]['tenant_id'],FILTER_VALIDATE_INT);
                    if (!$tenant) { http_response_code(400); echo 'Ungültiger Mandant.'; return; }
                    try {
                        $panel=$service->load((int)Auth::user()['id'],(int)$tenant);
                    } catch (\DomainException $error) {
                        http_response_code(403); echo 'Keine Verwaltungsberechtigung für diesen Mandanten.'; return;
                    }
                    if ($tenantIntroDraft !== null) {
                        $panel['template']=$tenantIntroDraft;
                        $panel['version']=$tenantIntroSubmittedVersion;
                    }
                    $data['tenantCooperationIntroPanel']=$panel;
                    $data['tenantCooperationIntroError']=$tenantIntroError;
                } else {
                    $data['tenantCooperationIntroUnavailable']='Keine Verwaltungsberechtigung für einen Angebotsmandanten.';
                }
            }
        }
        $data['pdfTemplatePanel'] = \App\Services\OfferBlockPdfTemplatePanel::load($pdo, $editBlock);
        $freightMatrixEditorReady = $editBlock && \App\Services\OfferBlockEditorRegistry::isFreightMatrix($editBlock) && \App\Services\FreightMatrixCatalogService::tariffReady();
        $defaults = $editBlock ? \App\Services\OfferBlockDataService::defaultData($editBlock) : [];
        $serviceOptionsForm = $editBlock && \App\Services\OfferBlockEditorRegistry::kind($editBlock) === 'service_options'
            ? \App\Services\OfferServiceOptionsService::formData($defaults['service_options'] ?? [], 'default_service', $editBlock, $defaults) : [];
        $matrixOptions = $freightMatrixEditorReady ? \App\Services\FreightMatrixPageDataService::activeMatrices($pdo) : [];
        echo $this->render('settings/blocks', $data + ['blocksSupportDeletion'=>\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks','deleted_at'), 'matrixOptions'=>$matrixOptions, 'freightMatrixEditorReady'=>$freightMatrixEditorReady, 'serviceOptionsForm'=>$serviceOptionsForm]);
    }
    public function svsInsurance(): void { (new OfferSvsInsuranceSettingsService())->handle(); }
    public function surcharges(): void
    {
        require_login(); Auth::requirePermission('offers.blocks'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks();
        $pdo=Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            redirect('/system/offers/surcharges?legacy_fuel_table_removed=1');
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
        $path = '/system/settings/tariff-matrix';
            require_login(); Auth::requirePermission('offers.tariffs'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Services\FreightMatrixCatalogService::requireReady(); $pdo=Database::pdo();

            $setId = (int)($_GET['set_id'] ?? $_POST['set_id'] ?? 0);
            $matrixBasePath = ($path === '/system/settings/tariff-matrix') ? '/system/settings/tariff-matrix' : '/system/offers/tariff-matrix';

            // v297: Die Einstellungsseite startet nicht mehr automatisch in der großen Bearbeitungsmaske.
            // Zuerst wird eine schlanke Matrix-Auswahl angezeigt; die Preisbearbeitung öffnet erst nach bewusster Auswahl.
            if ($path === '/system/settings/tariff-matrix' && $setId <= 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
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
                echo $this->render('settings/tariff-matrix-index', compact('countries', 'zoneModels', 'loadingUnits', 'sets', 'filterCountry', 'filterZoneModel', 'filterLoading', 'q'));
                return;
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

                if ($action === 'preview_matrix_import' && isset($_POST['direct_matrix_import'])) { $action = 'import_matrix_schema'; }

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
                        $priceBasis = \App\Services\FreightMatrixImportSelection::fromRequest($_POST);
                        $preview = \App\Services\FreightMatrixImportSelection::validate($importText, $priceBasis);
                        $preview = (new FreightMatrixImportService())->completePreviewCountry($pdo, $setId, $preview);
                        $importSenderLocation = trim((string)($_POST['matrix_import_sender_location'] ?? ''));
                        $zoneModelPayload = \App\Services\ZoneModelService::payloadFromValidation($preview, $importSenderLocation);
                        $senderForPreview = trim((string)($zoneModelPayload['sender_location_label'] ?? ''));
                        $matchedZoneModel = ($zoneModelPayload && $senderForPreview !== '') ? \App\Services\ZoneModelService::findMatching($pdo, $zoneModelPayload) : null;
                        $suggestedZoneModelName = $zoneModelPayload ? \App\Services\ZoneModelService::suggestedName($zoneModelPayload) : '';
                        echo $this->render('settings/tariff-matrix-preview', compact('preview', 'setId', 'importSenderLocation', 'zoneModelPayload', 'senderForPreview', 'matchedZoneModel', 'suggestedZoneModelName'));
                        return;
                    } catch (Throwable $e) {
                        echo $this->render('settings/tariff-matrix-preview-error', ['error'=>$e->getMessage(), 'setId'=>$setId]);
                        return;
                    }
                }

                if ($action === 'import_matrix_schema') {
                    try {
                        $importText = (new FreightMatrixImportService())->inputFromRequest();
                        $replace = isset($_POST['matrix_import_replace']);
                        $createZones = isset($_POST['matrix_import_create_zones']);
                        $senderLocation = trim((string)($_POST['matrix_import_sender_location'] ?? ''));
                        $result = (new FreightMatrixImportService())->import($pdo, $setId, $importText, $replace, $createZones, $senderLocation, \App\Services\FreightMatrixImportSelection::fromRequest($_POST));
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
                    if ($postedZoneModelId <= 0 && $postedZoneModelName !== '') { $postedZoneModelId = \App\Services\FreightMatrixCatalogService::ensureZoneModel($pdo, strtoupper(trim((string)($_POST['country_code'] ?? 'AT'))), $postedZoneModelName, $postedZoneModelSender); }
                    $palletLookup = null;
                    if ($postedPalletCode !== '' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) {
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
                    \App\Services\FreightMatrixCatalogService::syncCountryZonesToSet($pdo, $setId);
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
                        if ($zoneNumber > 0 && \App\Services\FreightMatrixCatalogService::deletedZoneGuardReady($pdo)) {
                            $guard = $pdo->prepare('INSERT INTO freight_tariff_deleted_zones (tariff_set_id, zone_number, zone_model_id, country_code, deleted_by, deleted_at) VALUES (:set_id,:zone_number,:zone_model_id,:country_code,:uid,NOW()) ON DUPLICATE KEY UPDATE zone_model_id=VALUES(zone_model_id), country_code=VALUES(country_code), deleted_by=VALUES(deleted_by), deleted_at=NOW()');
                            $guard->execute([':set_id'=>$setId, ':zone_number'=>$zoneNumber, ':zone_model_id'=>($zoneModelId > 0 ? $zoneModelId : null), ':country_code'=>($countryCode !== '' ? $countryCode : null), ':uid'=>current_user_id(),':created_by'=>current_user_id(),':updated_by'=>current_user_id()]);
                        }

                        // Optionale Quellbereinigung: Das Zonenmodell/Land wird mitbereinigt, wenn eindeutig zuordenbar.
                        // Der Guard oben verhindert zusätzlich jede Wiederherstellung durch Fallback- oder Altdaten.
                        if ($zoneNumber > 0 && $zoneModelId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_zones')) {
                            $srcZoneIds = [];
                            $src = $pdo->prepare('SELECT id FROM freight_zone_model_zones WHERE zone_model_id=:model_id AND zone_number=:zone_number');
                            $src->execute([':model_id'=>$zoneModelId, ':zone_number'=>$zoneNumber]);
                            foreach ($src->fetchAll() as $row) { $srcZoneIds[] = (int)$row['id']; }
                            if ($srcZoneIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_plz_ranges')) {
                                $in = implode(',', array_fill(0, count($srcZoneIds), '?'));
                                $pdo->prepare('DELETE FROM freight_zone_model_plz_ranges WHERE zone_id IN ('.$in.')')->execute($srcZoneIds);
                            }
                            $pdo->prepare('DELETE FROM freight_zone_model_zones WHERE zone_model_id=:model_id AND zone_number=:zone_number')->execute([':model_id'=>$zoneModelId, ':zone_number'=>$zoneNumber]);
                        } elseif ($zoneNumber > 0 && $countryCode !== '' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_country_zones')) {
                            $srcZoneIds = [];
                            $src = $pdo->prepare('SELECT id FROM freight_country_zones WHERE country_code=:country AND zone_number=:zone_number');
                            $src->execute([':country'=>$countryCode, ':zone_number'=>$zoneNumber]);
                            foreach ($src->fetchAll() as $row) { $srcZoneIds[] = (int)$row['id']; }
                            if ($srcZoneIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_country_zone_plz_ranges')) {
                                $in = implode(',', array_fill(0, count($srcZoneIds), '?'));
                                $pdo->prepare('DELETE FROM freight_country_zone_plz_ranges WHERE country_zone_id IN ('.$in.')')->execute($srcZoneIds);
                            }
                            $pdo->prepare('DELETE FROM freight_country_zones WHERE country_code=:country AND zone_number=:zone_number')->execute([':country'=>$countryCode, ':zone_number'=>$zoneNumber]);
                        }

                        // Abhängigkeiten explizit lösen, damit es unabhängig von FK-CASCADE/SET NULL stabil ist.
                        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_tariff_lines')) {
                            $pdo->prepare('UPDATE offer_freight_tariff_lines SET zone_id=NULL, updated_at=NOW() WHERE zone_id=:zone_id')->execute([':zone_id'=>$zoneId]);
                        }
                        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_prices')) {
                            $pdo->prepare('DELETE FROM freight_tariff_prices WHERE zone_id=:zone_id')->execute([':zone_id'=>$zoneId]);
                        }
                        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_zone_plz_ranges')) {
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
                try {
                    \App\Services\OfferFreightRowLabelService::assertNoNewWpRows($pdo, $setId, $postedRows);
                } catch (RuntimeException $e) {
                    redirect($matrixBasePath.'?set_id='.$setId.'&zone_error='.urlencode($e->getMessage()));
                }
                // Nutzerauftrag 09.11.2026: separate PDF row hint („Hinweis“) next to „Info“.
                $hintUpdate = null;
                if (is_array($postedRows) && \App\Services\FreightMatrixRowHint::ready($pdo)) {
                    foreach ($postedRows as $rowData) {
                        $hintError = is_array($rowData) && array_key_exists('hint_text', $rowData) ? \App\Services\FreightMatrixRowHint::error((string)$rowData['hint_text']) : null;
                        if ($hintError !== null) { redirect($matrixBasePath.'?set_id='.$setId.'&zone_error='.urlencode($hintError)); }
                    }
                    $hintUpdate = $pdo->prepare('UPDATE freight_tariff_price_rows SET hint_text=:hint WHERE id=:row_id AND tariff_set_id=:set_id');
                }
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
                            if ($hintUpdate !== null && array_key_exists('hint_text', $rowData)) {
                                $hintText = \App\Services\FreightMatrixRowHint::clean((string)$rowData['hint_text']);
                                $hintUpdate->execute([':hint' => $hintText !== '' ? $hintText : null, ':row_id' => $rowId, ':set_id' => $setId]);
                            }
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
            $filterCountry = strtoupper(substr(\App\Services\FreightMatrixCatalogService::filterValue((string)($_GET['filter_country'] ?? '')), 0, 2));
            $filterZoneModel = \App\Services\FreightMatrixCatalogService::filterValue((string)($_GET['filter_zone_model'] ?? ''));
            $filterSize = \App\Services\FreightMatrixCatalogService::filterValue((string)($_GET['filter_size'] ?? ''));
            $filterWeight = \App\Services\FreightMatrixCatalogService::filterValue((string)($_GET['filter_weight'] ?? ''));
            $countryOptions = [];
            $zoneModelOptions = [];
            $sizeOptions = [];
            $weightOptions = [];
            foreach ($sets as $matrixSet) {
                $countryOptions[strtoupper((string)($matrixSet['country_code'] ?? ''))] = strtoupper((string)($matrixSet['country_code'] ?? ''));
                $zoneModelKey = (string)($matrixSet['zone_model_id'] ?? '');
                $zoneModelLabel = \App\Services\FreightMatrixCatalogService::zoneModelLabel($matrixSet);
                if ($zoneModelKey !== '') { $zoneModelOptions[$zoneModelKey] = $zoneModelLabel; }
                $sizeKey = trim((string)($matrixSet['pallet_type_code'] ?? ''));
                $sizeLabel = trim((string)($matrixSet['pallet_type_name'] ?? $sizeKey));
                if ($sizeKey !== '') { $sizeOptions[$sizeKey] = $sizeLabel ?: $sizeKey; }
                $weightKey = (string)($matrixSet['max_weight_from_kg'] ?? 0).'|'.(string)($matrixSet['max_weight_to_kg'] ?? ($matrixSet['max_weight_kg'] ?? ''));
                $weightOptions[$weightKey] = \App\Services\FreightMatrixCatalogService::weightClassLabel($matrixSet);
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
        $zones = []; $zonePlzMap = [];
        if ($set) {
            \App\Services\FreightMatrixCatalogService::syncCountryZonesToSet($pdo, $setId);
            $zones = \App\Services\FreightMatrixCatalogService::zonesForSet($pdo, $setId);
            $zonePlzMap = \App\Services\FreightZoneLabelService::forZones($pdo, array_map(fn($z) => (int)$z['id'], $zones));
        }
        $palletTypeOptions = \App\Services\LoadEquipmentCatalogService::activePalletRows($pdo);
        $countryOptions = \App\Services\CountryCatalogService::options($pdo);
        extract(\App\Services\FreightMatrixPageDataService::prices($pdo, (int)$setId), EXTR_OVERWRITE);
        $zoneModelOptionsForSet = \App\Services\FreightMatrixCatalogService::zoneModelOptions($pdo, (string)($set['country_code'] ?? 'AT'));
        echo $this->render('settings/tariff-matrix', get_defined_vars());
    }
    public function legacyTariffMatrix(): never { $this->redirect('/system/settings/tariff-matrix'); }
    public function matrixAdmin(): void
    {
            require_login(); Auth::requirePermission('offers.tariffs'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Services\FreightMatrixCatalogService::requireReady(); $pdo=Database::pdo();

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $action = (string)($_POST['action'] ?? '');
                if ($action === 'clone_matrix') {
                    $sourceId = (int)($_POST['source_set_id'] ?? 0);
                    $countryCode = strtoupper(substr(trim((string)($_POST['country_code'] ?? '')), 0, 2));
                    $name = trim((string)($_POST['name'] ?? ''));
                    $palletName = trim((string)($_POST['pallet_type_name'] ?? ''));
                    $palletCode = trim((string)($_POST['pallet_type_code'] ?? ''));
                    $palletType = null;
                    if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types') && $palletCode !== '') {
                        $ptStmt = $pdo->prepare('SELECT * FROM freight_pallet_types WHERE code=:code AND is_active=1 LIMIT 1');
                        $ptStmt->execute([':code'=>$palletCode]);
                        $palletType = $ptStmt->fetch() ?: null;
                    }
                    if (!$palletType) { redirect('/system/offers/matrix-admin?error=loading_unit_required'); }
                    $palletCode = (string)$palletType['code'];
                    $palletName = (string)$palletType['name'];
                    $weightFrom = ($_POST['max_weight_from_kg'] ?? '') !== '' ? (float)$_POST['max_weight_from_kg'] : 0.0;
                    $weightTo = ($_POST['max_weight_to_kg'] ?? '') !== '' ? (float)$_POST['max_weight_to_kg'] : null;
                    \App\Services\FreightPalletSchemaService::ensureHeight($pdo);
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
                            foreach($rows->fetchAll() as $r){ $pdo->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id,pallet_count,weight_from_kg,weight_to_kg,row_label,info_text,sort_order,created_at,updated_at) VALUES (:set,:pallet_count,:weight_from_kg,:weight_to_kg,:row_label,:info_text,:sort_order,NOW(),NOW())')->execute([':set'=>$newSetId, ':pallet_count'=>$r['pallet_count'], ':weight_from_kg'=>$r['weight_from_kg'] ?? null, ':weight_to_kg'=>$r['weight_to_kg'] ?? null, ':row_label'=>$r['row_label'], ':info_text'=>$r['info_text'] ?? null, ':sort_order'=>$r['sort_order']]); $rowMap[(int)$r['id']]=(int)$pdo->lastInsertId(); if(trim((string)($r['hint_text'] ?? ''))!==''){ $pdo->prepare('UPDATE freight_tariff_price_rows SET hint_text=:hint WHERE id=:id')->execute([':hint'=>$r['hint_text'], ':id'=>$rowMap[(int)$r['id']]]); } }
                            $prices=$pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:id'); $prices->execute([':id'=>$sourceId]);
                            foreach($prices->fetchAll() as $pr){ if(isset($rowMap[(int)$pr['price_row_id']],$zoneMap[(int)$pr['zone_id']])){ $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id,price_row_id,zone_id,net_price,currency,created_at,updated_at) VALUES (:set,:row,:zone,:price,:currency,NOW(),NOW())')->execute([':set'=>$newSetId, ':row'=>$rowMap[(int)$pr['price_row_id']], ':zone'=>$zoneMap[(int)$pr['zone_id']], ':price'=>$pr['net_price'], ':currency'=>$pr['currency']]); } }
                            $pdo->commit(); redirect('/system/settings/tariff-matrix?set_id='.$newSetId.'&created=1');
                        } catch (Throwable $e) { if($pdo->inTransaction()){$pdo->rollBack();} redirect('/system/offers/matrix-admin?error=clone'); }
                    }
                }
            }

            $sets=$pdo->query('SELECT s.*, COUNT(DISTINCT z.id) AS zone_count, COUNT(DISTINCT r.id) AS row_count FROM freight_tariff_sets s LEFT JOIN freight_tariff_zones z ON z.tariff_set_id=s.id LEFT JOIN freight_tariff_price_rows r ON r.tariff_set_id=s.id GROUP BY s.id ORDER BY s.country_code,s.pallet_type_code,s.max_weight_from_kg,s.name')->fetchAll();
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) { \App\Services\FreightPalletSchemaService::ensureShortLabel($pdo); }
            $palletTypeOptionsForClone = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types') ? $pdo->query('SELECT * FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name')->fetchAll() : [];
        $countryOptions = \App\Services\CountryCatalogService::options($pdo);
        echo $this->render('settings/matrix-admin', get_defined_vars());
    }
    public function priceAdjustments(): void { (new OfferPriceAdjustmentSettingsService())->handle(); }
}
