<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
require_once dirname(__DIR__).'/app/Helpers/helpers.php';

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime path');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdoClass=defined('TENANT_OFFER_GROUP_MUTATION_TEST')?GroupMutationTestPdo::class:(defined('TENANT_OFFER_SHOW_MAINTENANCE_TEST')?ShowMaintenanceTestPdo::class:(defined('TENANT_OFFER_DISPATCH_TEST')?OfferDispatchTestPdo::class:(defined('TENANT_OFFER_SHOW_OVERVIEW_TEST')?OfferOverviewTestPdo::class:PDO::class)));
if(defined('TENANT_OFFER_CUSTOMER_LETTER_PDF_TEST'))$pdoClass=LetterPdfTestPdo::class;
if(defined('TENANT_OFFER_CUSTOMER_DOCUMENT_DETAIL_TEST'))$pdoClass=DocumentDetailTestPdo::class;
if(defined('TENANT_OFFER_DOCUMENT_SOURCES_TEST'))$pdoClass=OfferDocumentSourcesTestPdo::class;
if(defined('TENANT_OFFER_ADDRESS_MAP_TEST'))$pdoClass=OfferAddressMapTestPdo::class;
if(defined('TENANT_OFFER_SOURCE_MAIL_IMPORT_TEST'))$pdoClass=SourceMailImportTestPdo::class;
if(defined('TENANT_OFFER_DOCUMENT_PAGE_TEST'))$pdoClass=OfferDocumentPageTestPdo::class;
if(defined('TENANT_ADDRESS_MAP_READER_TEST'))$pdoClass=AddressMapReaderTestPdo::class;
if(defined('TENANT_ADDRESS_MAP_OWNERSHIP_TEST'))$pdoClass=AddressMapOwnershipTestPdo::class;
if(defined('TENANT_ADDRESS_MAP_WRITER_TEST'))$pdoClass=AddressMapWriterTestPdo::class;
if(defined('TENANT_OFFER_MAP_FILES_TEST'))$pdoClass=OfferMapFilesTestPdo::class;
if(defined('TENANT_ADDRESS_MAP_PDF_TEST'))$pdoClass=AddressMapPdfTestPdo::class;
$pdo = new $pdoClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_offer_workflow_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    $pdo->exec("CREATE TABLE customers (id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),hidden_at DATETIME NULL,FOREIGN KEY(customer_id) REFERENCES customers(id)) ENGINE=InnoDB");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-action-permissions.sql','tenant-offer-ownership.sql','tenant-offer-scopes.sql','tenant-action-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $pdo->exec("ALTER TABLE app_tenants ADD entry_domain VARCHAR(253) NULL; UPDATE app_tenants SET entry_domain=CASE code WHEN 'wenzel' THEN 'weconnect.wenzel-logistics.com' WHEN 'globalmind' THEN 'weconnect.global-mind.at' ELSE CONCAT(code,'.example.invalid') END");
    // Additional legacy list columns. No production data or schemas are used.
    $pdo->exec("ALTER TABLE offers ADD project_name VARCHAR(100), ADD offer_date DATE, ADD valid_until DATE, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP, ADD spot_dispatcher_user_id INT, ADD offer_company_id INT, ADD customer_contact_id INT NULL");
    $pdo->exec("ALTER TABLE customers ADD main_customer_number VARCHAR(30)");
    $pdo->exec("ALTER TABLE users ADD name VARCHAR(100), ADD email VARCHAR(100)");
    $pdo->exec("CREATE TABLE offer_companies (id INT PRIMARY KEY,name VARCHAR(100),number_prefix VARCHAR(10))");
    $pdo->exec("INSERT INTO offer_companies VALUES (1,'Visible company','VC'),(2,'Foreign company','FC'),(3,'Hidden company','HC')");
    $pdo->exec("ALTER TABLE offers ADD currency CHAR(3) NOT NULL DEFAULT 'EUR'");
    $pdo->exec("CREATE TABLE offer_items (id INT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,item_type VARCHAR(20),title VARCHAR(240),description TEXT,quantity DECIMAL(12,3),unit VARCHAR(40),unit_price DECIMAL(12,2),discount_percent DECIMAL(5,2),tax_rate DECIMAL(5,2),net_total DECIMAL(12,2),is_optional TINYINT,sort_order INT,unit_cost DECIMAL(12,2),calculation_json TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE offer_block_instances (id INT PRIMARY KEY,offer_id INT UNSIGNED,title VARCHAR(220),sort_order INT,document_sort_order INT,is_enabled TINYINT,data_json TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines (id INT PRIMARY KEY,offer_id INT UNSIGNED,block_instance_id INT NULL,route_label VARCHAR(220),from_text VARCHAR(220),to_text VARCHAR(220),pallet_count INT,quantity DECIMAL(12,3),net_price DECIMAL(12,2),net_total DECIMAL(12,2),sort_order INT,note TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE leads (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED NULL,customer_id INT UNSIGNED NOT NULL,customer_contact_id INT UNSIGNED NULL,offer_id INT UNSIGNED NULL,responsible_user_id INT UNSIGNED NOT NULL,created_by INT UNSIGNED NULL,updated_by INT UNSIGNED NULL,lead_type_code VARCHAR(40) NOT NULL,status_code VARCHAR(40) NOT NULL,subject VARCHAR(255) NOT NULL,location VARCHAR(255) NULL,is_teams_meeting TINYINT NOT NULL DEFAULT 0,description LONGTEXT NULL,result_text LONGTEXT NULL,start_at DATETIME NULL,end_at DATETIME NULL,follow_up_at DATETIME NULL,completed_at DATETIME NULL,source VARCHAR(40) NOT NULL,source_reference VARCHAR(190) NULL,metadata_json LONGTEXT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NULL,deleted_at DATETIME NULL,UNIQUE KEY(source,source_reference)) ENGINE=InnoDB");
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) VALUES (1,$w,'active'),(1,$g,'active'),(2,$w,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes (tenant_id,scope_code,is_enabled) VALUES ($w,'offers',1),($g,'offers',1),($w,'tenders.documents',1),($w,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Leser'),(2,$w,'writer','Bearbeiter'),(3,$g,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($w,1,'offers',2),($w,2,'offers',3),($g,3,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,1),(1,$w,2),(1,$g,3)");
    $pdo->exec("UPDATE tenant_roles SET code='sales_external' WHERE id=1");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES ($w,'offers',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.view',1),($w,1,'offers','action.offers.edit',1),($w,1,'offers','action.offers.internal.send',1)");
    $pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES ($w,1,'own',1)");
    $pdo->exec("INSERT INTO customers (id,name,tenant_id) VALUES (1,'Wenzel Test',$w),(2,'Foreign Test',$g),(3,'Unassigned',NULL)");
    require __DIR__.'/support/tenant_customer_relation_fixture.php';
    $pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (1,1,'OWN-CREATOR','By creator','draft',NULL,$w),(2,1,'OWN-SALES','By sales','draft',NULL,$w),(3,1,'OTHER','Other 100%','draft',NULL,$w),(4,2,'FOREIGN','Foreign','draft',NULL,$g),(5,3,'UNASSIGNED','None','draft',NULL,NULL),(6,1,'HIDDEN','Hidden','draft',NOW(),$w)");
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES ($w,1,1)");
    $pdo->exec("INSERT INTO tenant_offer_assignments VALUES ($w,2,1)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (2,$w,'offers',3)");
    $pdo->exec("UPDATE offers SET offer_company_id=CASE WHEN id IN (1,2) THEN 1 WHEN id=6 THEN 3 ELSE 2 END, spot_dispatcher_user_id=CASE WHEN id IN (1,2) THEN 1 ELSE 3 END");
    $pdo->exec("UPDATE users SET name=CASE WHEN id=1 THEN 'Visible person' ELSE 'Private person' END, email='synthetic@example.invalid'");

    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-status.sql')) as $sql)$pdo->exec($sql);
    $pdo->exec('ALTER TABLE offers ADD updated_at DATETIME NULL,ADD updated_by INT,ADD sent_at DATETIME NULL,ADD approval_status VARCHAR(30)');
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.status.change',1)");
    $pdo->exec("CREATE TABLE offer_statuses(status_key VARCHAR(40) PRIMARY KEY,is_active TINYINT); INSERT INTO offer_statuses VALUES('draft',1),('created',1),('review',1)");
    $pdo->exec("CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT);INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec("CREATE TABLE tenant_internal_contacts(tenant_id INT UNSIGNED,contact_id INT UNSIGNED,PRIMARY KEY(tenant_id,contact_id));INSERT INTO tenant_internal_contacts VALUES($w,11)");
    $pdo->exec("CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY,is_active TINYINT,email VARCHAR(254));INSERT INTO wenzel_contacts(id,is_active) VALUES(11,1),(12,1)");
    $pdo->exec("ALTER TABLE offers ADD version_root_id INT NULL, ADD source_offer_id INT NULL");
    foreach(['offer_templates','offer_blocks','offer_block_template_sets','offer_text_templates','freight_tariff_sets','freight_zone_models'] as $table){$pdo->exec("CREATE TABLE $table(id INT UNSIGNED PRIMARY KEY);INSERT INTO $table VALUES(1),(2)");}
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-resources.sql')) as $sql)$pdo->exec($sql);
    foreach(['create','duplicate','version.create','pdf.open','pdf.download','pdf.send','approval.request','approval.approve','approval.reject','analytics.export','analytics.view'] as $action){$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers',?,1)")->execute([$w,'action.offers.'.$action]);}
    if(defined('TENANT_ADDRESS_MAP_PDF_TEST')){require __DIR__.'/support/tenant_address_map_pdf_cases.php';return;}
    if(defined('TENANT_OFFER_MAP_FILES_TEST')){require __DIR__.'/support/tenant_offer_map_files_cases.php';return;}
    if(defined('TENANT_ADDRESS_MAP_OWNERSHIP_TEST')){require __DIR__.'/support/tenant_address_map_ownership_cases.php';return;}
    if(defined('TENANT_ADDRESS_MAP_WRITER_TEST')){require __DIR__.'/support/tenant_address_map_writer_cases.php';return;}
    if(defined('TENANT_ADDRESS_MAP_READER_TEST')){require __DIR__.'/support/tenant_address_map_reader_cases.php';return;}
    if(defined('TENANT_OFFER_DOCUMENT_PAGE_TEST')){require __DIR__.'/support/tenant_offer_document_page_cases.php';return;}
    if(defined('TENANT_OFFER_SALES_DEFAULTS_TEST')){require __DIR__.'/support/tenant_offer_sales_defaults_cases.php';return;}
    if(defined('TENANT_OFFER_SOURCE_MAIL_IMPORT_TEST')){require __DIR__.'/support/tenant_offer_source_mail_import_cases.php';return;}
    if(defined('TENANT_OFFER_DOCUMENT_SOURCES_TEST')){require __DIR__.'/support/tenant_offer_document_sources_cases.php';return;}
    if(defined('TENANT_OFFER_ADDRESS_MAP_TEST')){require __DIR__.'/support/tenant_offer_address_map_cases.php';return;}
    if(defined('TENANT_OFFER_FULL_STATUS_TEST')){require __DIR__.'/support/tenant_offer_full_status_cases.php';return;}
    if(defined('TENANT_OFFER_NOTE_TEST'))require __DIR__.'/support/tenant_offer_note_cases.php';
    if(defined('TENANT_OFFER_BLOCKS_FINISH_TEST'))require __DIR__.'/support/tenant_offer_blocks_finish_cases.php';
    if(defined('TENANT_OFFER_OPERATIONAL_TEST'))require __DIR__.'/support/tenant_offer_operational_cases.php';
    if(defined('TENANT_OFFER_SALES_POTENTIAL_TEST'))require __DIR__.'/support/tenant_offer_sales_potential_cases.php';
    if(defined('TENANT_CUSTOMER_OFFER_VIEWS_TEST')){require __DIR__.'/support/tenant_customer_offer_views_cases.php';return;}
    if(defined('TENANT_OFFER_COOPERATION_DELETE_TEST'))require __DIR__.'/support/tenant_offer_cooperation_delete_cases.php';
    if(defined('TENANT_OFFER_COOPERATION_LIST_TEST'))require __DIR__.'/support/tenant_offer_cooperation_list_cases.php';
    if(defined('TENANT_OFFER_COOPERATION_CREATE_TEST'))require __DIR__.'/support/tenant_offer_cooperation_create_cases.php';
    if(defined('TENANT_OFFER_DOWNLOAD_LOG_TEST'))require __DIR__.'/support/tenant_offer_download_log_cases.php';
    if(defined('TENANT_OFFER_SOURCE_MAIL_TEST'))require __DIR__.'/support/tenant_offer_source_mail_cases.php';
    if(defined('TENANT_OFFER_LEAD_DOCUMENT_TEST'))require __DIR__.'/support/tenant_offer_lead_document_cases.php';
    if(defined('TENANT_OFFER_CUSTOMER_DOCUMENT_TEST'))require __DIR__.'/support/tenant_offer_customer_document_cases.php';
    if(defined('TENANT_OFFER_CUSTOMER_DOCUMENT_DETAIL_TEST')){require __DIR__.'/support/tenant_offer_customer_document_detail_cases.php';return;}
    if(defined('TENANT_OFFER_CUSTOMER_LETTER_PDF_TEST')){require __DIR__.'/support/tenant_offer_customer_letter_pdf_cases.php';return;}
    if(defined('TENANT_OFFER_CUSTOMER_LETTER_CAPTURE_TEST'))require __DIR__.'/support/tenant_offer_customer_letter_capture_cases.php';
    if(defined('TENANT_OFFER_CONTACT_ASSET_TEST'))require __DIR__.'/support/tenant_offer_contact_asset_cases.php';
    if(defined('TENANT_OFFER_RELATED_DOCUMENT_DELETE_TEST'))require getenv('TENANT_OFFER_RELATED_DOCUMENT_DELETE_CASES_PATH') ?: __DIR__.'/support/tenant_offer_related_document_delete_cases.php';
    $access=new App\Tenancy\TenantOfferAccess($pdo);
    $resources=new App\Tenancy\TenantOfferResources($pdo);
    $fails=static function(callable $fn):void{try{$fn();}catch(DomainException){return;}throw new RuntimeException('Expected access rejection');};
    repairAssert((int)$access->editable(1,$w,1)['id']===1,'Editable own offer denied');
    foreach([3,4,5,6] as $id)$fails(fn()=>$access->offer(1,$w,$id,'edit'));
    $access->requireAction(1,$w,'create');
    $fails(fn()=>$access->requireAction(1,$g,'create'));
    $access->contact($w,11);$fails(fn()=>$access->contact($g,11));
    repairAssert($resources->permitted($w,'template',1),'Wenzel resource ownership missing');
    repairAssert(!$resources->permitted($g,'template',1),'Resources shared implicitly');
    $pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('template',1,$g,1,NOW())");
    repairAssert($resources->permitted($g,'template',1),'Explicit grant ignored');
    repairAssert(!$resources->permitted($g,'template',2),'Resource grant leaked');
    $pdo->exec("DELETE FROM tenant_offer_resource_grants");
    repairAssert(!$resources->permitted($g,'template',1),'Revoked grant cached');
    $pdo->exec("INSERT INTO offer_block_instances(id,offer_id,title) VALUES(101,1,'Own'),(102,4,'Foreign')");
    repairAssert((int)$access->child(1,$w,1,'block',101,'edit')['id']===101,'Own block denied');
    $fails(fn()=>$access->child(1,$w,1,'block',102,'edit'));
    $pdo->exec("UPDATE offers SET version_root_id=4 WHERE id=1");
    $fails(fn()=>$access->sameTenantSource(1,$w,1,'version.create'));
    $pdo->exec("UPDATE offers SET version_root_id=NULL,sent_at=NOW() WHERE id=1");
    $fails(fn()=>$access->editable(1,$w,1));
    $access->offer(1,$w,1,'pdf.open');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.open',0)");
    $fails(fn()=>$access->offer(1,$w,1,'pdf.open'));
    $filter=App\Tenancy\TenantOfferReportScope::forActor($pdo,1,$w);
    $s=$pdo->prepare('SELECT o.id FROM offers o WHERE '.implode(' AND ',$filter['where']).' ORDER BY o.id');$s->execute($filter['params']);$exportIds=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    repairAssert(in_array(1,$exportIds,true)&&!array_intersect([3,4,5,6],$exportIds),'Report/export predicate crossed object/tenant boundary');
    require __DIR__.'/support/tenant_offer_approval_cases.php';
    require __DIR__.'/support/tenant_offer_sysadmin_decision_cases.php';
    require __DIR__.'/support/tenant_offer_archive_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_rule_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_design_cases.php';
    $pdo->exec('CREATE TABLE customer_address_maps(id INT PRIMARY KEY,tenant_id INT,customer_id INT,title VARCHAR(180),rows_json TEXT,image_name VARCHAR(80))');
    $pdo->exec('CREATE TABLE offer_address_maps(offer_id INT,map_id INT,created_at DATETIME)');
    require __DIR__.'/support/tenant_offer_snapshot_cases.php';
    require __DIR__.'/support/tenant_offer_calculation_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_catalog_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_asset_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_image_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_load_securing_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_map_cases.php';
    require __DIR__.'/support/tenant_offer_delivery_cases.php';
    require __DIR__.'/support/tenant_offer_approval_history_workflow_cases.php';
    require __DIR__.'/support/tenant_offer_mail_history_workflow_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_settings_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_payment_cases.php';
    require __DIR__.'/support/tenant_offer_pdf_list_cases.php';
    if(defined('TENANT_PUBLIC_OFFER_DOWNLOAD_TEST')) require __DIR__.'/support/tenant_public_offer_download_cases.php';
    if(defined('TENANT_PUBLIC_OFFER_ACCEPTANCE_ARCHIVE_TEST')) require __DIR__.'/support/tenant_public_offer_acceptance_archive_cases.php';
    if(defined('TENANT_PUBLIC_OFFER_NOTIFICATION_TEST')) require __DIR__.'/support/tenant_public_offer_notification_cases.php';
    if(defined('TENANT_PUBLIC_OFFER_PORTAL_TEST')) require __DIR__.'/support/tenant_public_offer_portal_cases.php';
    if(defined('TENANT_OFFER_MAIL_PORTAL_CONTEXT_TEST')) require __DIR__.'/support/tenant_offer_mail_portal_context_cases.php';
    if(defined('TENANT_OFFER_MAIL_TEMPLATES_TEST')) require __DIR__.'/support/tenant_offer_mail_templates_cases.php';
    if(defined('TENANT_OFFER_MAIL_SIGNATURES_TEST')) require __DIR__.'/support/tenant_offer_mail_signatures_cases.php';
    if(defined('TENANT_OFFER_MAIL_PREPARATION_TEST')) require __DIR__.'/support/tenant_offer_mail_preparation_cases.php';
    if(defined('TENANT_OFFER_MAIL_HTML_TEST')) require __DIR__.'/support/tenant_offer_mail_html_cases.php';
    if(defined('TENANT_OFFER_SALES_NOTICE_TEST')) require __DIR__.'/support/tenant_offer_sales_notice_cases.php';
    if(defined('TENANT_OFFER_MAIL_EDITED_TEST')) require __DIR__.'/support/tenant_offer_mail_edited_cases.php';
    if(defined('TENANT_OFFER_DISPATCH_TEST')) require __DIR__.'/support/tenant_offer_mail_dispatch_cases.php';
    if(defined('TENANT_OFFER_AUTOMATIC_INTRO_TEST'))require __DIR__.'/support/tenant_offer_automatic_intro_cases.php';
    if(defined('TENANT_OFFER_AUTOMATIC_STRUCTURE_TEST'))require __DIR__.'/support/tenant_offer_automatic_structure_cases.php';
    if(defined('TENANT_OFFER_SHOW_MAINTENANCE_TEST'))require __DIR__.'/support/tenant_offer_show_maintenance_cases.php';
    if(defined('TENANT_OFFER_SHOW_OVERVIEW_TEST'))require __DIR__.'/support/tenant_offer_show_overview_cases.php';
    if(defined('TENANT_OFFER_SHOW_STAFF_TEST'))require __DIR__.'/support/tenant_offer_show_staff_cases.php';
    if(defined('TENANT_OFFER_SHOW_SUPPLEMENT_TEST'))require __DIR__.'/support/tenant_offer_show_supplement_cases.php';
    if(defined('TENANT_OFFER_SHOW_POSITIONS_TEST'))require __DIR__.'/support/tenant_offer_show_positions_cases.php';
    if(defined('TENANT_OFFER_SHOW_BLOCKS_TEST'))require __DIR__.'/support/tenant_offer_show_blocks_cases.php';
    if(defined('TENANT_OFFER_SHOW_CATALOG_TEST'))require __DIR__.'/support/tenant_offer_show_catalog_cases.php';
    if(defined('TENANT_OFFER_VALIDATION_SNAPSHOT_TEST'))require __DIR__.'/support/tenant_offer_validation_snapshot_cases.php';
    if(defined('TENANT_OFFER_CHECKLIST_TEST'))require __DIR__.'/support/tenant_offer_checklist_cases.php';
    if(defined('TENANT_OFFER_SHOW_STATE_TEST'))require __DIR__.'/support/tenant_offer_show_state_cases.php';
    if(defined('TENANT_OFFER_SHOW_RELATIONS_TEST'))require __DIR__.'/support/tenant_offer_show_relations_cases.php';
    if(defined('TENANT_OFFER_SHOW_HISTORY_TEST'))require __DIR__.'/support/tenant_offer_show_history_cases.php';
    if(defined('TENANT_OFFER_SHOW_SERVICE_GROUPS_TEST'))require __DIR__.'/support/tenant_offer_show_service_groups_cases.php';
    if(defined('TENANT_OFFER_GROUP_MUTATION_TEST'))require __DIR__.'/support/tenant_offer_service_groups_cases.php';
    if(defined('TENANT_OFFER_LEGACY_GROUP_REMOVAL_TEST'))require __DIR__.'/support/tenant_offer_legacy_group_removal_cases.php';
    if(defined('TENANT_OFFER_BLOCK_REMOVAL_TEST'))require __DIR__.'/support/tenant_offer_block_removal_cases.php';
    if(defined('TENANT_OFFER_REMOVAL_LINK_TEST'))require __DIR__.'/support/tenant_offer_removal_link_cases.php';
    if(defined('TENANT_OFFER_CREATION_TEMPLATE_TEST'))require __DIR__.'/support/tenant_offer_creation_template_cases.php';
    if(defined('TENANT_OFFER_GROUP_FORM_TEST'))require __DIR__.'/support/tenant_offer_service_group_form_cases.php';
    if(defined('TENANT_OFFER_GROUP_OVERVIEW_TEST'))require __DIR__.'/support/tenant_offer_group_overview_cases.php';
    if(defined('TENANT_OFFER_COOPERATION_PDF_CAPTURE_TEST'))require __DIR__.'/support/tenant_offer_cooperation_pdf_capture_cases.php';
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    $fails(fn()=>$access->requireAction(1,$w,'create'));
    echo "Offer workflow boundary: actions, own/all scope, foreign child IDs, source family, delivery lock, resource ownership/grant/revocation and membership passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
