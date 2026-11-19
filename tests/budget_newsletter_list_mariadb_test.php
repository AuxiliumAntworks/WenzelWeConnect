<?php
declare(strict_types=1);
// Nutzerauftrag 18.11.2026: dynamische Newsletter-Liste „Budget-Bearbeiter“ (Migration 512, BudgetNewsletterRecipients,
// NewsletterService::budgetEditorList/queueCampaign). Läuft gegen die isolierte lokale MariaDB mit dem echten
// Newsletter-Schema aus den Migrationen 276–298 (Altmodus ohne Mandantenbindung wie produktiv).
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/bootstrap.php';
use App\Services\{BudgetAccess,BudgetNewsletterRecipients,NewsletterService};
function checkList(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkList(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Wrong local runtime');
checkList(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker');
$pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkList(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not isolated synthetic database');
$db='weconnect_budget_newsletter_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$login=static function(int $user): void { $_SESSION=['user_id'=>$user]; BudgetAccess::reset(); };
$migrate=static function(string $file) use ($pdo): void {
    $sql=file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file);
    foreach (App\Database\MigrationRunner::splitStatements($sql) as $statement) {
        try { $pdo->exec($statement); }
        catch (PDOException $e) {
            // 283 replaces foreign keys under the same name in one statement; MariaDB refuses that (errno 121/150).
            // Production kept the original rules (deliveries → recipients ON DELETE CASCADE); the test keeps them too.
            if ($file==='283_newsletter_excel_list_management.sql' && (str_contains($e->getMessage(),'errno: 121') || str_contains($e->getMessage(),'errno: 150'))) continue;
            throw $e;
        }
    }
    App\Core\DatabaseSchema::forget($pdo);
};
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    foreach ([
        'CREATE TABLE audit_logs(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NULL,event_type VARCHAR(100) NOT NULL,entity_type VARCHAR(100) NULL,entity_id VARCHAR(100) NULL,ip_address VARCHAR(45) NULL,user_agent TEXT NULL,old_data LONGTEXT NULL,new_data LONGTEXT NULL,message TEXT NULL,created_at DATETIME NOT NULL) ENGINE=InnoDB',
        "CREATE TABLE app_tenants(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(32) NOT NULL UNIQUE,name VARCHAR(190) NOT NULL,access_enabled TINYINT(1) NOT NULL DEFAULT 0,entry_domain VARCHAR(253) NULL) ENGINE=InnoDB",
        'CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED NOT NULL PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB',
        "CREATE TABLE users(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL,first_name VARCHAR(100) NULL,last_name VARCHAR(100) NULL,email VARCHAR(190) NOT NULL,status ENUM('invited','active','locked','disabled') NOT NULL DEFAULT 'active') ENGINE=InnoDB",
        'CREATE TABLE roles(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,code VARCHAR(80) NOT NULL UNIQUE) ENGINE=InnoDB',
        'CREATE TABLE user_roles(user_id INT UNSIGNED NOT NULL,role_id INT UNSIGNED NOT NULL,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB',
        'CREATE TABLE permissions(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(120) NOT NULL UNIQUE,name VARCHAR(150) NOT NULL,description TEXT NULL,category VARCHAR(80) NOT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL) ENGINE=InnoDB',
        'CREATE TABLE role_permissions(role_id INT UNSIGNED NOT NULL,permission_id INT UNSIGNED NOT NULL,PRIMARY KEY(role_id,permission_id)) ENGINE=InnoDB',
        "CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED NOT NULL,tenant_id INT UNSIGNED NOT NULL,status ENUM('active','disabled') NOT NULL DEFAULT 'disabled',PRIMARY KEY(user_id,tenant_id)) ENGINE=InnoDB",
        "CREATE TABLE offer_settings(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,setting_key VARCHAR(120) NOT NULL UNIQUE,setting_value LONGTEXT NULL,setting_type VARCHAR(30) NOT NULL DEFAULT 'text',label VARCHAR(190) NULL,description TEXT NULL,is_active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NULL,updated_at DATETIME NULL) ENGINE=InnoDB",
        'CREATE TABLE customers(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL,email VARCHAR(190) NULL) ENGINE=InnoDB',
        'CREATE TABLE customer_contacts(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,email VARCHAR(190) NULL) ENGINE=InnoDB',
        'CREATE TABLE leads(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NULL,customer_contact_id INT UNSIGNED NULL,source VARCHAR(80) NULL,metadata_json LONGTEXT NULL,created_at DATETIME NULL,updated_at DATETIME NULL) ENGINE=InnoDB',
    ] as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled,entry_domain) VALUES(1,'wenzel','Wenzel',1,'weconnect.example.test'),(2,'globalmind','GlobalMind',1,'gm.example.test')");
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $pdo->exec("INSERT INTO users(id,name,first_name,last_name,email,status) VALUES
        (1,'Sys Admin',NULL,NULL,'sys@example.test','active'),
        (2,'Anna Admin','Anna','Admin','Anna.Admin@example.test','active'),
        (3,'Erika Maria Bearbeiter',NULL,NULL,'erika@example.test','active'),
        (4,'Gesperrt Bearbeiter',NULL,NULL,'locked@example.test','locked'),
        (5,'Inaktiv Abteilung',NULL,NULL,'inactive-dept@example.test','active'),
        (6,'Fremd Mandant',NULL,NULL,'fremd@example.test','active'),
        (7,'Neu Bearbeiter',NULL,NULL,'neu@example.test','active'),
        (8,'Ohne Mitgliedschaft',NULL,NULL,'ohne@example.test','active')");
    $pdo->exec("INSERT INTO roles(id,name,code) VALUES(1,'Sysadmin','sysadmin'),(2,'Administrator','admin'),(3,'Innendienst','office')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(4,3),(5,3),(6,2),(7,3),(8,2)');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,1,'active'),(3,1,'active'),(4,1,'active'),(5,1,'active'),(6,2,'active'),(7,1,'active'),(8,1,'disabled')");

    foreach (['276_newsletter_system.sql','277_newsletter_image_library.sql','278_newsletter_signature_block.sql','279_newsletter_scheduled_delivery.sql','282_newsletter_excel_custom_fields.sql','283_newsletter_excel_list_management.sql','284_newsletter_queue_cancellation.sql','285_newsletter_queue_status_mail.sql','286_newsletter_attachment_links.sql','287_newsletter_campaign_feedback.sql','288_newsletter_campaign_templates.sql','289_newsletter_feedback_customer.sql','290_newsletter_system_recipient_mode.sql','291_newsletter_system_source_links.sql','292_newsletter_campaign_cc_bcc.sql','293_newsletter_campaign_unique_lead.sql','294_newsletter_campaign_soft_delete.sql','295_newsletter_global_attachments.sql','297_newsletter_template_categories.sql','298_newsletter_attachment_categories.sql','506_budget_planning.sql'] as $file) $migrate($file);
    $pdo->exec("UPDATE budget_settings SET notify_email='Budgeting@example.test' WHERE tenant_id=1");
    $pdo->exec("INSERT INTO budget_departments(id,tenant_id,number,name,cost_center,is_active,sort_order,created_at,updated_at) VALUES
        (1,1,'801','Strassenverkehre','2004',1,10,NOW(),NOW()),(2,1,'802','Seefracht','2005',1,20,NOW(),NOW()),(3,1,'803','Alt','2006',0,30,NOW(),NOW())");
    $pdo->exec('INSERT INTO budget_department_users(department_id,user_id,created_at) VALUES(1,3,NOW()),(2,3,NOW()),(1,4,NOW()),(3,5,NOW())');

    // Vor Migration 512: Liste kann nicht angelegt werden, klare Meldung, nichts gespeichert.
    $login(2);
    try { NewsletterService::forRequest($pdo)->budgetEditorList(2); throw new LogicException('expected failure'); }
    catch (RuntimeException $e) { checkList(str_contains($e->getMessage(),'Migration 512'),'Missing migration message: '.$e->getMessage()); }
    checkList((int)$pdo->query('SELECT COUNT(*) FROM newsletter_recipient_lists')->fetchColumn()===0,'No list without migration');
    checkList(!$pdo->inTransaction(),'Transaction left open');

    $migrate('512_newsletter_budget_editor_list.sql');
    $migrate('512_newsletter_budget_editor_list.sql');

    // Empfänger: zugeordnete aktive Benutzer aktiver Abteilungen, Rollenrecht budget.manage mit aktiver Mitgliedschaft, Benachrichtigungsadresse.
    $expected=['anna.admin@example.test','budgeting@example.test','erika@example.test'];
    $service=NewsletterService::forRequest($pdo);
    checkList($service->tenantScope()===null,'Legacy newsletter mode expected');
    $list=$service->budgetEditorList(2);
    $rows=$pdo->query('SELECT * FROM newsletter_recipients ORDER BY email')->fetchAll();
    checkList(array_column($rows,'email')===$expected,'Recipients: '.json_encode(array_column($rows,'email')));
    checkList((string)$list['source_type']==='budget_editors' && (string)$list['name']==='Budget-Bearbeiter' && (int)$list['recipient_count']===3,'List row');
    $byEmail=array_column($rows,null,'email');
    checkList($byEmail['erika@example.test']['first_name']==='Erika Maria' && $byEmail['erika@example.test']['last_name']==='Bearbeiter','Name split from users.name');
    checkList($byEmail['erika@example.test']['department']==='801 Strassenverkehre, 802 Seefracht','Departments joined');
    checkList($byEmail['anna.admin@example.test']['first_name']==='Anna' && $byEmail['anna.admin@example.test']['source']==='budget_user','Name columns and source');
    $link='https://weconnect.example.test/system/controlling/budget';
    foreach ($rows as $row) checkList(json_decode((string)$row['custom_fields_json'],true)===[BudgetNewsletterRecipients::LINK_KEY=>$link],'Link variable for '.$row['email']);
    $ids=array_column($rows,'id','email');

    // Unveränderte Daten: keine neue Liste, keine neuen IDs.
    $again=NewsletterService::forRequest($pdo)->budgetEditorList(2);
    checkList((int)$again['id']===(int)$list['id'] && (int)$pdo->query('SELECT COUNT(*) FROM newsletter_recipient_lists')->fetchColumn()===1,'Exactly one list');
    checkList(array_column($pdo->query('SELECT id,email FROM newsletter_recipients ORDER BY email')->fetchAll(),'id','email')===$ids,'Recipient ids stable');

    // Listenauswahl im Editor: Personalisierungsfelder inklusive {budget_link}.
    $available=array_values(array_filter(NewsletterService::forRequest($pdo)->lists(),static fn(array $l):bool=>(int)$l['id']===(int)$list['id']));
    checkList(count($available)===1 && in_array('first_name',$available[0]['personalization_fields'],true) && $available[0]['personalization_custom_fields']===[['key'=>'budget_link','label'=>'Link zur Budgetplanung']],'Personalization fields');

    // Kampagne: Info-Mail an die Liste, Button mit {budget_link}.
    $content=json_encode([['type'=>'text','text'=>'<p>Guten Tag {vorname} {nachname},</p>'],['type'=>'button','text'=>'Budgetplanung öffnen','url'=>'{budget_link}'],['type'=>'signature','text'=>'<p>Freundliche Grüße</p>']],JSON_UNESCAPED_UNICODE);
    $campaign=NewsletterService::forRequest($pdo)->saveCampaign(['title'=>'Einladung Budget 2027','subject'=>'Budgetplanung 2027','design_style'=>'info_mail','recipient_mode'=>'list','list_id'=>(string)$list['id'],'content_json'=>$content,'sender_mode'=>'weconnect'],2);
    $service=NewsletterService::forRequest($pdo);
    checkList($service->isBudgetEditorCampaign($campaign),'Budget campaign detected');
    checkList(!$service->isBudgetEditorCampaign(['design_style'=>'newsletter_classic']+$campaign),'Newsletter type is not a budget campaign');
    $excel=$pdo->prepare("INSERT INTO newsletter_recipient_lists(name,source_type,filter_json,recipient_count,created_at,updated_at) VALUES('Excel','excel','{}',0,NOW(),NOW())");$excel->execute();
    $excelId=(int)$pdo->query("SELECT id FROM newsletter_recipient_lists WHERE source_type='excel'")->fetchColumn();
    checkList(!$service->isBudgetEditorCampaign(['list_id'=>$excelId]+$campaign),'Other list is not a budget campaign');
    checkList((int)$service->latestBudgetEditorDraft((int)$list['id'])['id']===(int)$campaign['id'],'Latest draft');
    $preview=$service->previewHtml($service->findCampaign((int)$campaign['id']));
    checkList(str_contains($preview,'href="'.$link.'"') && str_contains($preview,'Budgetplanung öffnen'),'Preview renders the link as button');
    checkList(!str_contains($preview,'/newsletter/unsubscribe'),'Info mail without unsubscribe link');

    // Zuordnung ändert sich vor dem Einreihen: Erika entfernt, Neu hinzugefügt → Einreihen verwendet den aktuellen Stand.
    $pdo->exec('DELETE FROM budget_department_users WHERE user_id=3');
    $pdo->exec('INSERT INTO budget_department_users(department_id,user_id,created_at) VALUES(2,7,NOW())');
    $queued=NewsletterService::forRequest($pdo)->queueCampaign((int)$campaign['id']);
    $deliveries=$pdo->query('SELECT email,status,unsubscribe_token,custom_fields_json FROM newsletter_deliveries WHERE campaign_id='.(int)$campaign['id'].' ORDER BY email')->fetchAll();
    checkList(array_column($deliveries,'email')===['anna.admin@example.test','budgeting@example.test','neu@example.test'] && (int)$queued['recipient_count']===3,'Queue uses current assignments: '.json_encode(array_column($deliveries,'email')));
    foreach ($deliveries as $delivery) checkList($delivery['status']==='pending' && $delivery['unsubscribe_token']===null && json_decode((string)$delivery['custom_fields_json'],true)===['budget_link'=>$link],'Delivery '.$delivery['email']);
    checkList((int)$pdo->query("SELECT COUNT(*) FROM newsletter_recipients WHERE email='erika@example.test'")->fetchColumn()===0,'Unused recipient deleted');

    // Recht entzogen nach Versand: Empfänger mit Zustellhistorie wird „invalid“, Historie bleibt, nächste Kampagne ohne ihn.
    $pdo->exec('DELETE FROM user_roles WHERE user_id=2');
    $login(1);
    $second=NewsletterService::forRequest($pdo)->saveCampaign(['title'=>'Erinnerung','subject'=>'Erinnerung','design_style'=>'info_mail','recipient_mode'=>'list','list_id'=>(string)$list['id'],'content_json'=>$content,'sender_mode'=>'weconnect'],1);
    NewsletterService::forRequest($pdo)->queueCampaign((int)$second['id']);
    checkList($pdo->query("SELECT status FROM newsletter_recipients WHERE email='anna.admin@example.test'")->fetchColumn()==='invalid','Recipient with history marked invalid');
    checkList((int)$pdo->query("SELECT COUNT(*) FROM newsletter_deliveries WHERE email='anna.admin@example.test'")->fetchColumn()===1,'Delivery history kept');
    $secondDeliveries=$pdo->query('SELECT email FROM newsletter_deliveries WHERE campaign_id='.(int)$second['id'].' ORDER BY email')->fetchAll(PDO::FETCH_COLUMN);
    checkList($secondDeliveries===['budgeting@example.test','neu@example.test'],'Invalid recipient not queued: '.json_encode($secondDeliveries));
    checkList((int)$pdo->query('SELECT recipient_count FROM newsletter_recipient_lists WHERE id='.(int)$list['id'])->fetchColumn()===2,'Recipient count updated');

    // Wieder zugeordnet: derselbe Datensatz wird reaktiviert.
    $pdo->exec('INSERT INTO budget_department_users(department_id,user_id,created_at) VALUES(1,2,NOW())');
    NewsletterService::forRequest($pdo)->budgetEditorList(1);
    checkList($pdo->query("SELECT status FROM newsletter_recipients WHERE email='anna.admin@example.test'")->fetchColumn()==='active','Reactivated');

    // Budgetplanung ausgeschaltet: keine Liste.
    $pdo->exec('UPDATE budget_settings SET is_enabled=0 WHERE tenant_id=1');
    checkList(NewsletterService::forRequest($pdo)->budgetEditorList(1)===null,'Disabled budget planning gives no list');
    checkList(!NewsletterService::forRequest($pdo)->isBudgetEditorCampaign($campaign),'No budget campaign without enabled budget planning');
    echo "budget_newsletter_list_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
