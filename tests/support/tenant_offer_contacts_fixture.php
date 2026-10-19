<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/tenant_offer_contacts_database.php';
$db=(string)getenv('WECONNECT_OFFER_CONTACTS_TEST_DB');
$action=$argv[1]??'';
$pdo=offerContactsTestDatabase($action!=='create' && $action!=='drop');
if ($action==='drop') { $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`'); exit; }
if ($action==='switch-off') {
    App\Tenancy\TenantContactScope::lockRollout($pdo);
    try {
        echo "locked\n";flush();
        if (trim((string)fgets(STDIN))!=='release') throw new RuntimeException('Test release missing');
        $pdo->exec('UPDATE tenant_contact_rollout SET enabled=0 WHERE id=1');
    } finally { App\Tenancy\TenantContactScope::unlockRollout($pdo); }
    exit;
}
if ($action==='snapshot') {
    $rows=[];
    foreach (['wenzel_contacts','tenant_contact_settings','tenant_internal_contacts','tenant_contact_settings_audit','wenzel_contact_department_roles','wenzel_contact_area_roles','tenant_department_contact_settings','tenant_department_contact_leads'] as $table) {
        $rows[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
    }
    echo json_encode($rows,JSON_THROW_ON_ERROR);exit;
}
if ($action==='sql') {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $s=$pdo->prepare($input['sql']);$s->execute($input['params']??[]);
    echo json_encode($s->columnCount()?$s->fetchAll():[]);exit;
}
if ($action!=='create') throw new RuntimeException('Unknown fixture action');
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
 $pdo->exec('USE `'.$db.'`');
 $ddl=[
 'CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(120) DEFAULT "",email VARCHAR(180) DEFAULT "",wenzel_contact_id INT UNSIGNED NULL,signature_text TEXT NULL)',
 'CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(80))',
 'CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id))',
 'CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(80),access_enabled TINYINT)',
 'CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id))',
 'CREATE TABLE wenzel_contact_departments(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150),sort_order INT,is_active TINYINT,order_mail_contact_id INT UNSIGNED NULL,created_at DATETIME,updated_at DATETIME)',
 'CREATE TABLE wenzel_contact_areas(id INT UNSIGNED PRIMARY KEY,name VARCHAR(150),sort_order INT,is_active TINYINT)',
 'CREATE TABLE wenzel_contact_roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(150),sort_order INT,is_active TINYINT)',
 'CREATE TABLE wenzel_contacts(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,department_id INT UNSIGNED NULL,area_id INT UNSIGNED NULL,role_id INT UNSIGNED NULL,name VARCHAR(255),first_name VARCHAR(120),last_name VARCHAR(120),salutation VARCHAR(40),role_title VARCHAR(180),function_title VARCHAR(180),email VARCHAR(180),email_secondary VARCHAR(180),phone VARCHAR(100),mobile VARCHAR(100),signature_text LONGTEXT,photo_path VARCHAR(500),signature_svg_path VARCHAR(500),signature_height_mm DECIMAL(6,2),signature_offset_y_mm DECIMAL(6,2),is_sales TINYINT,is_processor TINYINT,is_active TINYINT,show_on_pdf_default TINYINT,sort_order INT,created_at DATETIME,updated_at DATETIME,deleted_at DATETIME NULL,deleted_by INT UNSIGNED NULL)',
 'CREATE TABLE tenant_internal_contacts(tenant_id INT UNSIGNED,contact_id INT UNSIGNED,PRIMARY KEY(tenant_id,contact_id))',
 'CREATE TABLE wenzel_department_leads(department_id INT UNSIGNED,contact_id INT UNSIGNED,PRIMARY KEY(department_id,contact_id))',
 'CREATE TABLE wenzel_department_lead_scopes(department_id INT UNSIGNED PRIMARY KEY)',
 'CREATE TABLE wenzel_department_area_assignment(department_id INT UNSIGNED PRIMARY KEY,area_id INT UNSIGNED)',
 'CREATE TABLE wenzel_contact_department_roles(contact_id INT UNSIGNED,department_id INT UNSIGNED,role_code VARCHAR(40),PRIMARY KEY(contact_id,department_id,role_code))',
 'CREATE TABLE wenzel_contact_area_roles(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,area_id INT UNSIGNED,contact_id INT UNSIGNED,role_code VARCHAR(40),source VARCHAR(30),sort_order INT,is_active TINYINT,created_at DATETIME,updated_at DATETIME,UNIQUE KEY(area_id,contact_id,role_code))'
 ];foreach($ddl as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
 $migration=file_get_contents(dirname(__DIR__,2).'/_database/migrations/395_tenant_internal_contact_settings.sql');
 foreach([1,2] as $_)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO users(id,status) VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");
 $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'superadmin','Superadmin')");
 $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,3)');
 $pdo->exec("INSERT INTO permissions VALUES(1,'offers.blocks')");$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1)");
 $pdo->exec("INSERT INTO user_tenant_memberships VALUES(2,1,'active'),(4,1,'active')");
 $pdo->exec("INSERT INTO wenzel_contact_departments VALUES(10,'Disposition',10,1,NULL,NOW(),NOW())");
 $pdo->exec("INSERT INTO wenzel_contact_areas VALUES(20,'Logistik',10,1)");
 $pdo->exec("INSERT INTO wenzel_contact_roles VALUES(30,'mailbox','Auftragsmail',10,1)");

 $pdo->exec('ALTER TABLE users ADD device_authentication_required TINYINT NOT NULL DEFAULT 1');
 $pdo->exec("CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL)");
 $pdo->exec('INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL),(14,4,NULL),(15,5,NULL)');
 $pdo->exec("INSERT INTO users(id,status) VALUES(5,'active')");
 $pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,is_active TINYINT)");
 $pdo->exec("INSERT INTO offer_settings VALUES('auth_sysadmin_device_required','1',1)");
 foreach(['offer_templates','offers','offer_sections','offer_items','offer_documents','offer_block_categories','offer_blocks','offer_block_instances','offer_locations','offer_surcharge_types','offer_contact_assignments'] as $table) {
    $pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY) ENGINE=InnoDB');
 }
 $pdo->exec("CREATE TABLE tenant_company_contacts(tenant_id INT PRIMARY KEY,central_json LONGTEXT,branches_json LONGTEXT,pdf_title VARCHAR(80),page_break_mode VARCHAR(20),revision INT)");
 $pdo->exec("INSERT INTO tenant_company_contacts VALUES(1,'{}',NULL,'','',1),(2,'{}',NULL,'','',1)");
 $editor=new App\Tenancy\TenantContactEditor($pdo);
 $post=['first_name'=>'Wenzel','last_name'=>'Fixture','email'=>'wenzel@example.test','phone'=>'+43 3136 6060-12','signature_text'=>'Wenzel Signatur','department_id'=>'10','area_id'=>'20','role_id'=>'30','is_active'=>1,'show_on_pdf_default'=>1,'contact_departments_present'=>1];
 $a=$editor->save(2,1,0,0,$post);
 $post['first_name']='Globalmind'; $post['email']='globalmind@example.test';$post['signature_text']='Globalmind Signatur';
 $b=$editor->save(1,2,0,0,$post);
 // A pre-rollout Wenzel record keeps revision zero for old, still-open forms.
 $post['first_name']='Legacy';$post['email']='legacy@example.test';$legacy=$editor->save(1,1,0,0,$post);
 $pdo->exec('UPDATE tenant_contact_settings SET revision=0 WHERE contact_id='.$legacy);
 $pdo->exec("UPDATE tenant_contact_rollout SET enabled=1 WHERE id=1");
 echo json_encode(['wenzel'=>$a,'globalmind'=>$b,'legacy'=>$legacy]);
} catch (Throwable $e) { $pdo->exec('DROP DATABASE `'.$db.'`'); throw $e; }
