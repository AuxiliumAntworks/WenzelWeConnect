<?php
declare(strict_types=1);
// Konzept Grundmandant, Paket GM-2 (26.11.2026, G3, GM2-1..GM2-5): migration 552 fills the base values once from the legacy
// owner (neutralised cover lines, no locations), empties the 5 Wenzel design base keys and stops offering the setup template
// "wenzel-initial"; start values of a new tenant come from the base tenant (templates, text templates, warehouse, intro), mail
// and PDF design are inherited, no grants/letterheads; existing copies and the legacy owner stay unchanged. Isolated DB only.
require __DIR__.'/../app/bootstrap.php';
function baseCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
function current_user_id(): int {return 1;}
final class BaseValuesTestPdo extends PDO
{
    public function lastInsertIdForTable(string $table): string|false {return parent::lastInsertId();}
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;$web='/private/tmp/weconnect-web-'.$uid;
foreach([$runtime=>'weconnect-local-synthetic-only-v1',$web=>'weconnect-local-web-synthetic-only-v1'] as $path=>$marker){
    baseCheck(!is_link($path)&&is_dir($path)&&fileowner($path)===$uid&&trim((string)file_get_contents($path.'/instance-marker'))===$marker,'Only isolated synthetic runtime allowed');
}
$manifest=json_decode((string)file_get_contents($web.'/ready.json'),true);$source=$manifest['database']??'';
baseCheck(($manifest['synthetic_only']??false)===true&&preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$source)===1,'Synthetic source required');
$pdo=new BaseValuesTestPdo('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
baseCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_base_values_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
    foreach($pdo->query('SHOW TABLES FROM `'.$source.'`')->fetchAll(PDO::FETCH_COLUMN) as $table){
        baseCheck(preg_match('/^[a-zA-Z0-9_]+$/D',$table)===1,'Unexpected table name');
        $pdo->exec('CREATE TABLE `'.$db.'`.`'.$table.'` LIKE `'.$source.'`.`'.$table.'`');
        $pdo->exec('INSERT INTO `'.$db.'`.`'.$table.'` SELECT * FROM `'.$source.'`.`'.$table.'`');
    }
    $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    // Production schema of the involved tables (schema-only fixture).
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');$pdo->exec((string)file_get_contents(__DIR__.'/support/grundmandant_gm2_schema.sql'));$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec('INSERT INTO tenant_operation_primary(id,tenant_id) VALUES(1,1)');
    $pdo->exec("INSERT IGNORE INTO app_tenants(id,code,name,access_enabled) VALUES(4,'neumandant','Neumandant',1)");
    $cover=json_encode(['layout'=>'heading_top','company_line_1'=>'Wenzel Logistics GmbH','company_line_2'=>'Am Terminal 5A, 8402 Werndorf | office@wenzel-logistics.com','left_mm'=>20],JSON_UNESCAPED_UNICODE);
    $ins=$pdo->prepare('INSERT INTO offer_templates(name,description,template_type,intro_text,footer_text,terms_text,is_default,is_active,created_at,updated_at,pdf_layout_key,pdf_cover_layout_json,pdf_contact_defaults_json) VALUES(?,?,?,?,?,?,?,1,NOW(),NOW(),?,?,?)');
    $ins->execute(['Standardangebot','','standard','Einleitung','Fuß','Bedingungen',1,null,null,null]);$std=(int)$pdo->lastInsertId();
    $ins->execute(['Jahresofferte','','standard','','','',0,'annual',json_encode(['layout'=>'heading_top']),'{"processor_label":"Kontaktperson für dieses Angebot"}']);$annual=(int)$pdo->lastInsertId();
    $ins->execute(['Tagespreisofferte','','standard','','','',0,'daily',$cover,'{"processor":1}']);$daily=(int)$pdo->lastInsertId();
    $tins=$pdo->prepare("INSERT INTO offer_text_templates(block_id,title,freight_type,content,text_align,is_default,is_active,sort_order,created_at,updated_at) VALUES(NULL,?,'general',?,'left',0,1,?,NOW(),NOW())");
    $tins->execute(['Allgemein – Angebotsabschluss','Text A',10]);$textA=(int)$pdo->lastInsertId();
    $tins->execute(['Schiff – Containerentladung','Text B',20]);$textB=(int)$pdo->lastInsertId();
    $own=$pdo->prepare('INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES(?,?,?)');
    foreach([$std,$annual,$daily] as $id)$own->execute(['template',$id,1]);
    foreach([$textA,$textB] as $id)$own->execute(['text_template',$id,1]);
    // WeCombi already has its own copy of the standard template from the previous start values (must stay unchanged).
    $ins->execute(['Standardangebot','','standard','WeCombi eigen','','',1,null,null,null]);$wcCopy=(int)$pdo->lastInsertId();
    $own->execute(['template',$wcCopy,3]);
    $pdo->prepare("INSERT INTO tenant_start_value_copies(tenant_id,kind,source_id,target_id,created_by) VALUES(3,'template',?,?,1)")->execute([$std,$wcCopy]);
    $pdo->prepare('INSERT INTO tenant_warehouse_catalogs(tenant_id,values_json,revision) VALUES(1,?,1)')->execute([json_encode(['services_json'=>'["Kommissionierung"]','module_types_text'=>'Paletten','unit_options_text'=>'Stück','storage_types_text'=>'Regal','locations_json'=>'[{"name":"Wenzel Lager Werndorf"}]','external_locations_json'=>'[]'],JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare('INSERT INTO tenant_cooperation_intro_settings(tenant_id,template_text,revision,updated_by) VALUES(1,?,1,1)')->execute(['Einleitung der Kooperationsvereinbarung {kunde.name}']);
    $designBase=['admin_footer_company_name'=>'Wenzel WeConnect','customer_document_sender_line'=>'Wenzel Logistics GmbH - Am Terminal 5A - 8402 Werndorf','customer_portal_footer_label'=>'Wenzel Logistics','customer_portal_footer_website_url'=>'https://www.wenzel-logistics.com','customer_portal_footer_imprint_url'=>'https://www.wenzel-logistics.com/impressum-2/','pdf_margin_left_mm'=>'20'];
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json,revision) VALUES(0,?,1),(1,?,1)')->execute([json_encode($designBase,JSON_UNESCAPED_UNICODE),json_encode($designBase,JSON_UNESCAPED_UNICODE)]);
    $pdo->exec("INSERT INTO tenant_setup_templates(code,name,source_code,schema_version,values_json) VALUES('wenzel-initial','Wenzel–Grundkonfiguration','wenzel',1,'{\"customer_defaults\":{},\"design\":{},\"menu\":{}}')");

    // Migration 552, repeatable.
    $migration=(string)file_get_contents(__DIR__.'/../_database/migrations/552_tenant_base_values.sql');
    $pdo->exec($migration);
    $snapshot=static fn(): string => json_encode([$pdo->query('SELECT area,values_json,revision FROM tenant_base_values ORDER BY area')->fetchAll(),$pdo->query('SELECT scope_id,values_json,revision FROM tenant_design_parameter_profiles ORDER BY scope_id')->fetchAll(),$pdo->query('SELECT code,is_offered FROM tenant_setup_templates')->fetchAll()]);
    $first=$snapshot();$pdo->exec($migration);
    baseCheck($snapshot()===$first,'Migration 552 must be repeatable without changes');
    $base=new App\Tenancy\TenantBaseValues($pdo);
    $templates=$base->rows('offer_templates');
    baseCheck(array_column($templates,'source_id')===[$std,$annual,$daily,],'Base templates = legacy owner templates in order, without foreign copies');
    $dailyBase=json_decode((string)$templates[2]['pdf_cover_layout_json'],true);
    baseCheck($dailyBase['company_line_1']===''&&$dailyBase['company_line_2']===''&&$dailyBase['left_mm']===20,'GM2-2: cover lines empty, other layout kept');
    baseCheck(array_column($base->rows('text_templates'),'source_id')===[$textA,$textB],'Base text templates');
    $warehouse=$base->get('warehouse_catalog');
    baseCheck($warehouse['module_types_text']==='Paletten'&&$warehouse['locations_json']==='[]'&&!str_contains(json_encode($warehouse),'Werndorf'),'Warehouse base without locations');
    baseCheck(($base->get('cooperation_intro')['template_text']??'')==='Einleitung der Kooperationsvereinbarung {kunde.name}','Cooperation intro base');
    $scope0=json_decode((string)$pdo->query('SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=0')->fetchColumn(),true);
    $scope1=json_decode((string)$pdo->query('SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=1')->fetchColumn(),true);
    foreach(['admin_footer_company_name','customer_document_sender_line','customer_portal_footer_label','customer_portal_footer_website_url','customer_portal_footer_imprint_url'] as $key){
        baseCheck(($scope0[$key]??null)==='','GM2-1: base design key empty: '.$key);
    }
    baseCheck($scope0['pdf_margin_left_mm']==='20'&&$scope1===$designBase,'Other base keys and the legacy owner profile unchanged');
    baseCheck((int)$pdo->query("SELECT is_offered FROM tenant_setup_templates WHERE code='wenzel-initial'")->fetchColumn()===0,'GM2-5: setup template no longer offered');
    baseCheck((new App\Tenancy\TenantSetupTemplates($pdo))->available(1)===[],'GM2-5: setup template not listed for the registry');

    // Start values of a new tenant come from the base tenant.
    $start=new App\Tenancy\TenantStartValues($pdo);
    $state=$start->state(4);
    baseCheck($state['available']&&$state['source_name']==='Grundmandant'&&array_column($state['items'],'key')===['template','text_template','warehouse','intro'],'State lists base areas only (no mail/design): '.json_encode(array_column($state['items'],'key')));
    $templateCount=static fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM offer_templates')->fetchColumn();
    $before=$templateCount();
    $copied=$start->apply(1,4,'Startwerte Grundmandant Test',$state['version']);
    baseCheck($copied['template']===3&&$copied['text_template']===2&&$copied['warehouse']===4&&$copied['intro']===1,'Copied from base: '.json_encode($copied));
    baseCheck($templateCount()===$before+3,'Three own templates for the new tenant');
    $newDaily=$pdo->query("SELECT t.* FROM offer_templates t JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id AND r.owner_tenant_id=4 WHERE t.pdf_layout_key='daily'")->fetch();
    $newCover=json_decode((string)$newDaily['pdf_cover_layout_json'],true);
    baseCheck($newCover['company_line_1']===''&&$newCover['company_line_2']==='','New tenant daily cover without Wenzel lines');
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_resource_grants WHERE tenant_id=4")->fetchColumn()===0,'No grants of the legacy owner templates');
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM offer_template_letterheads WHERE tenant_id=4")->fetchColumn()===0,'No letterheads copied');
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM tenant_mail_templates WHERE tenant_id=4")->fetchColumn()===0,'GM2-4: mail templates inherited, not copied');
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM tenant_design_parameter_profiles WHERE scope_id=4")->fetchColumn()===0,'GM2-4: PDF design inherited, not copied');
    $wh=json_decode((string)$pdo->query('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=4')->fetchColumn(),true);
    baseCheck($wh['storage_types_text']==='Regal'&&$wh['locations_json']==='[]','Warehouse copied without locations');
    baseCheck((string)$pdo->query('SELECT template_text FROM tenant_cooperation_intro_settings WHERE tenant_id=4')->fetchColumn()==='Einleitung der Kooperationsvereinbarung {kunde.name}','Intro copied');
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM tenant_start_value_copies WHERE tenant_id=4")->fetchColumn()===5,'Copies registered per base source');
    $after=$start->state(4);
    baseCheck($after['complete'],'State complete after the copy');
    try{$start->apply(1,4,'Nochmals übernehmen',$after['version']);throw new LogicException('Second apply accepted');}catch(App\Tenancy\PermissionConflict){}

    // Existing copies of WeCombi and the legacy owner stay unchanged.
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_resources WHERE owner_tenant_id=3 AND resource_kind='template'")->fetchColumn()===1,'WeCombi copies unchanged');
    $wcState=$start->state(3);
    baseCheck($wcState['items'][0]['done']===1&&$wcState['items'][0]['total']===3,'WeCombi: previous copy counts for its base source');
    baseCheck(!$start->state(1)['available'],'Legacy owner receives no start values');
    baseCheck((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_resources WHERE owner_tenant_id=1")->fetchColumn()===5,'Legacy owner resources unchanged');

    echo "Tenant base start values MariaDB: migration 552 repeatable (base areas, neutralised cover lines, design base keys, setup template), start values from the base tenant (templates, text templates, warehouse, intro), mail/design inherited, no grants/letterheads, idempotent apply, existing copies and legacy owner unchanged passed.\n";
}finally{
    try{$pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');}catch(Throwable){}
}
