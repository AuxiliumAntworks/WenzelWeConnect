<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $canEdit=true; public static function isViewAsActive():bool{return false;} public static function isImpersonating():bool{return false;}
        public static function can(string $permission): bool { return $permission!=='customers.edit' || self::$canEdit; }
        public static function requirePermission(string $permission): void { if (!self::can($permission)) throw new \RuntimeException('Permission denied'); }
    }
}
namespace App\Http\Controller {
    class AbstractController { protected function redirect(string $url): never { throw new \LogicException('redirect:'.$url); } }
}
namespace App\Core {
    final class Audit { public static array $events=[]; public static function log(mixed ...$args): void { self::$events[]=$args; } }
    final class Database { public static \PDO $connection; public static function pdo(): \PDO { return self::$connection; } public static function optionalPdo(): \PDO { return self::$connection; } }
    final class DatabaseSchema {
        public static function tableExists(\PDO $pdo,string $table):bool{return self::cachedTableExists($pdo,$table);}
        public static function cachedTableExists(\PDO $pdo, string $table): bool {
            $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'); $s->execute([$table]); return (bool)$s->fetchColumn();
        }
        public static function hasColumn(\PDO $pdo, string $table, string $column): bool {
            $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?'); $s->execute([$table,$column]); return (bool)$s->fetchColumn();
        }
    }
}
namespace App\Services {
    final class SettingsReader { public static function offer(?\PDO $pdo,string $key,mixed $default=null): mixed { return $default; } }
    final class MailDeliveryService {
        public static array $calls=[];
        public static bool $succeed=true;
        public static function text(mixed ...$args): bool { self::$calls[]=$args; return self::$succeed; }
    }
    final class CustomerActivityNotificationService {
        public static array $events=[];
        public static function notify(\PDO $pdo, string $event, int $id, int $userId): void {
            if ($pdo->inTransaction()) throw new \RuntimeException('Notification before commit');
            self::$events[]=[$event,$id,$userId];
        }
    }
}
namespace {
spl_autoload_register(static function(string $c):void { if(str_starts_with($c,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php'; });
use App\Tenancy\{TenantNewsletterPolicy as Policy, PermissionConflict};
use App\Database\MigrationRunner;
use App\Services\NewsletterService;
use App\Tenancy\{NewsletterTenantScope,TenantNewsletterSchema};
function check(bool $ok,string $message):void { if(!$ok) throw new RuntimeException($message); }
function denied(callable $fn,string $class=DomainException::class):void { try{$fn();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected denial'); }
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-contactgroups_1';
check(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'-(?:offer-transition-[a-z0-9_]+|leads-20261006)$~D',$runtime)===1,'Unsafe test runtime');
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_newsletter_policy_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
$pdo->exec('USE `'.$db.'`');App\Core\Database::$connection=$pdo;

$pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO users VALUES(1,'active','Sysadmin'),(2,'active','GM user'),(3,'locked','Locked'),(4,'active','Wenzel user')");
require __DIR__.'/support/tenant_administration_global_roles.php';
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'operator','Operator')");
$pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,2)');
$pdo->exec("CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100)); INSERT INTO permissions VALUES(1,'newsletters.manage'); CREATE TABLE role_permissions(role_id INT,permission_id INT);INSERT INTO role_permissions VALUES(2,1)");
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-foundation.sql')) as $sql)$pdo->exec($sql);
$pdo->exec("UPDATE app_tenants SET access_enabled=1; INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(2,2,'active'),(4,1,'active')");
$pdo->exec('CREATE TABLE customer_tenant_relations(customer_id INT,tenant_id INT,status VARCHAR(20))');
    $create=static function(string $table,string $columns) use ($pdo): void { $pdo->exec('CREATE TABLE '.$table.' (id INT PRIMARY KEY AUTO_INCREMENT,'.$columns.') ENGINE=InnoDB'); };
    $create('customers','name TEXT,email TEXT,main_customer_number TEXT,city TEXT,country_code TEXT,language_code TEXT');
    $create('customer_contacts','customer_id INT,salutation TEXT,title TEXT,first_name TEXT,last_name TEXT,email TEXT');
    $create('leads','tenant_id INT,customer_id INT,customer_contact_id INT,offer_id INT,responsible_user_id INT,created_by INT,updated_by INT,lead_type_code TEXT,status_code TEXT,subject TEXT,description TEXT,result_text TEXT,start_at DATETIME,end_at DATETIME,follow_up_at DATETIME,completed_at DATETIME,source TEXT,source_reference TEXT,metadata_json TEXT,created_at DATETIME,updated_at DATETIME');
    $create('lead_entries','lead_id INT,user_id INT,entry_text TEXT,result_code TEXT,follow_up_at DATETIME,created_at DATETIME,updated_at DATETIME');
    $create('newsletter_recipient_lists','name TEXT,recipient_count INT,archived_at DATETIME');
    $create('newsletter_campaigns','title TEXT,subject TEXT,preview_text TEXT,list_id INT,recipient_mode TEXT,design_style TEXT,direct_recipients_json LONGTEXT,system_customer_id INT,system_customer_contact_id INT,system_lead_id INT UNIQUE,content_json LONGTEXT,sender_name TEXT,reply_to TEXT,cc_recipients TEXT,bcc_recipients TEXT,sender_mode TEXT,sender_user_id INT,sender_contact_id INT,sender_snapshot_json LONGTEXT,status VARCHAR(20),created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,scheduled_at DATETIME,queued_at DATETIME,recipient_count INT,deleted_at DATETIME,deleted_by INT');
    $create('newsletter_campaign_attachments','campaign_id INT,original_name TEXT,storage_path TEXT,mime_type TEXT,size_bytes INT,created_by INT,created_at DATETIME');
    $create('newsletter_deliveries','campaign_id INT,recipient_id INT,email VARCHAR(320),first_name TEXT,last_name TEXT,company_name TEXT,country_code TEXT,language_code TEXT,department TEXT,custom_fields_json LONGTEXT,customer_id INT,customer_linked_at DATETIME,customer_linked_by INT,unsubscribe_token TEXT,status TEXT,created_at DATETIME,updated_at DATETIME,UNIQUE KEY(campaign_id,email)');
    $create('newsletter_suppressions','email TEXT');
    $create('newsletter_campaign_templates','name VARCHAR(190),system_key TEXT,category TEXT,description TEXT,design_style TEXT,subject TEXT,preview_text TEXT,content_json LONGTEXT,is_system INT DEFAULT 0,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME');
    $pdo->exec("INSERT INTO customers VALUES(1,'Muster GmbH','office@example.test','K1','Wien','AT','de'),(2,'Other','invalid','K2','Wien','AT','de')");
    $pdo->exec("INSERT INTO customer_contacts VALUES(1,1,'Frau','Dr.','Erika','Muster','erika@example.test'),(2,2,'Herr','','Other','Contact','other@example.test')");
    $pdo->exec("INSERT INTO newsletter_campaign_templates(id,name,system_key,category,description,design_style,subject,preview_text,content_json) VALUES(1,'Vorstellung','company_presentation','presentation','','info_mail','Hallo','','[{\"type\":\"heading\",\"text\":\"Hallo\"}]'),(2,'Allgemein',NULL,'general','','info_mail','Other','','[]')");

$create('newsletter_images','public_token VARCHAR(64),original_name TEXT,storage_path TEXT,mime_type TEXT,size_bytes INT,width_px INT,height_px INT,alt_text TEXT,is_active INT,created_at DATETIME,updated_at DATETIME');
$create('newsletter_global_attachments','category_id INT,display_name TEXT,original_name TEXT,public_token TEXT,mime_type TEXT,size_bytes INT,is_active INT,archived_at DATETIME,created_at DATETIME');
$create('newsletter_attachment_categories','name VARCHAR(100),sort_order INT,is_active INT,is_system INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,archived_at DATETIME');
$pdo->exec('ALTER TABLE newsletter_campaigns ADD sent_count INT DEFAULT 0, ADD failed_count INT DEFAULT 0, ADD cancelled_at DATETIME, ADD cancelled_by INT, ADD sent_at DATETIME');
$pdo->exec("ALTER TABLE newsletter_deliveries ADD sent_at DATETIME, ADD attempt_count INT DEFAULT 0, ADD error_message TEXT");
$schema=new TenantNewsletterSchema($pdo,dirname(__DIR__));$schema->install();$schema->bind(1);$schema->install();
$pdo->exec('CREATE TABLE tenant_lead_newsletter_templates(template_id INT PRIMARY KEY,tenant_id INT); INSERT INTO tenant_lead_newsletter_templates VALUES(1,2)');
denied(fn()=>$schema->activate(1),RuntimeException::class);
check((int)$pdo->query('SELECT is_active FROM tenant_newsletter_binding')->fetchColumn()===0 && $pdo->query('SELECT tenant_id FROM newsletter_campaign_templates WHERE id=1')->fetchColumn()===null,'Failed activation changed owner or activated module');
$pdo->exec('UPDATE tenant_lead_newsletter_templates SET tenant_id=1');
$schema->activate(1);$schema->activate(1);
check((int)$pdo->query('SELECT activated_by FROM tenant_newsletter_binding')->fetchColumn()===1,'Activation actor');
denied(fn()=>$schema->activate(2));
$gmScope=new NewsletterTenantScope($pdo,2,2,1);$gm=new NewsletterService($pdo,$gmScope);
$wenzel=new NewsletterService($pdo,new NewsletterTenantScope($pdo,1,4,1));
check($gm->dispatchTypes()===['presentation'],'GM policy');
check(count($wenzel->dispatchTypes())===4,'Wenzel policy');
check($gm->campaignTemplates()===[],'Global templates leaked');
check(count($wenzel->campaignTemplates())===2,'Wenzel templates missing');
check($gm->settings()['company_presentation_body']==='' && $gm->settings()['header_title']==='' && $gm->settings()['status_recipient_email']==='','Wenzel settings leaked');
check(str_contains($wenzel->settings()['company_presentation_body'],'Wenzel'),'Wenzel settings changed');
$input=['name'=>'Vorstellung','category'=>'presentation','design_style'=>'info_mail','subject'=>'Global Mind','content_json'=>'[{"type":"text","text":"Global Mind"}]'];
$template=$gm->createCampaignTemplate($input,2);
check((int)$template['tenant_id']===2,'Template ownership');
check(count($gm->campaignTemplates())===1 && count($wenzel->campaignTemplates())===2,'Template separation');
denied(fn()=>$gm->createCampaignTemplate(array_replace($input,['category'=>'general']),2),DomainException::class);
denied(fn()=>$gm->updateCampaignTemplate(1,$input,2),RuntimeException::class);
check($gm->findCampaignTemplate(1)===null,'Direct template read');
check($gm->lists()===[],'GM list visibility');
$campaign=['title'=>'GM Vorstellung','subject'=>'Global Mind','recipient_mode'=>'system','system_customer_id'=>1,'system_customer_contact_id'=>0,'design_style'=>'info_mail','sender_mode'=>'weconnect','content_json'=>$input['content_json'],'preset'=>'company_presentation','presentation_template_id'=>$template['id']];
$c=$gm->saveCampaign($campaign,2);$id=(int)$c['id'];
check((int)$c['tenant_id']===2&&$c['dispatch_kind']==='presentation','Campaign ownership/type');
check($wenzel->findCampaign($id)===null,'Cross tenant campaign');
check(count($gm->dashboard()['campaigns'])===1,'GM dashboard');
denied(fn()=>$gm->saveCampaign(array_replace($campaign,['preset'=>'']),2),DomainException::class);
denied(fn()=>$gm->saveCampaign(array_replace($campaign,['design_style'=>'newsletter_classic']),2),RuntimeException::class);
denied(fn()=>$gm->saveCampaign(array_replace($campaign,['presentation_template_id'=>1]),2),RuntimeException::class);
$pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,2,'blocked')");
denied(fn()=>$gm->saveCampaign($campaign,2));$pdo->exec('DELETE FROM customer_tenant_relations');
// Own sender and signature are used for queue snapshots and rendered mails.
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INT PRIMARY KEY,values_json LONGTEXT); CREATE TABLE tenant_mail_configuration(tenant_id INT PRIMARY KEY,values_json LONGTEXT,revision INT)');
$profile=\App\Tenancy\TenantMailCatalog::defaults();$profile['from_name']='Global Mind';$profile['from_email']='gm@example.test';
$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(2,?)')->execute([json_encode($profile)]);
$pdo->prepare('INSERT INTO tenant_mail_configuration VALUES(2,?,1)')->execute([json_encode(['offer_mail_signature_text'=>'<p>Global Mind {email}</p>'])]);
$options=$gm->senderOptions(2);check($options['senderContacts']===[]&&$options['weconnectSender']['email']==='gm@example.test','Own sender options');
$html=$gm->previewHtml($c);check(!str_contains($html,'Wenzel')&&str_contains($html,'Global Mind'),'Own HTML branding');
$pdo->exec('ALTER TABLE customer_tenant_relations ADD default_sales_contact_id INT');
$queued=$gm->queueCampaign($id);$lead=$pdo->query('SELECT * FROM leads')->fetch();
check((int)$lead['tenant_id']===2 && (int)$queued['system_lead_id']===(int)$lead['id'],'Queue lead ownership');
check((int)$queued['dispatch_actor_id']===2,'Worker actor not bound');
check(json_decode($queued['sender_snapshot_json'],true)['tenant_id']===2,'Sender snapshot tenant missing');
$pdo->exec('CREATE TABLE newsletter_recipients(id INT PRIMARY KEY,list_id INT,email VARCHAR(320),first_name TEXT,last_name TEXT,company_name TEXT,country_code TEXT,language_code TEXT,department TEXT,custom_fields_json TEXT,unsubscribe_token VARCHAR(64),status VARCHAR(20))');
// Revocation blocks delivery without modifying queued records or notifying Wenzel.
$policy=new Policy($pdo);$policy->save(1,2,1,[]);
$stats=(new NewsletterService($pdo))->processCronQueue();check($stats['processed']===0&&$stats['blocked']===1,'Revoked queue processed');
check($pdo->query('SELECT status FROM newsletter_deliveries')->fetchColumn()==='pending','Revoked queue changed pending delivery');
$policy->save(1,2,2,['presentation']);
$_ENV['APP_ENV']='local';$stats=(new NewsletterService($pdo))->processCronQueue();
check($stats['processed']===1 && App\Services\MailDeliveryService::$calls===[],'Own queue invoked global delivery');
check($pdo->query('SELECT status FROM newsletter_deliveries')->fetchColumn()==='failed','Local send safety not enforced');
// Public unsubscribe token applies only to its owner, despite a forged campaign parameter.
$token=str_repeat('a',64);$pdo->exec("INSERT INTO newsletter_recipient_lists(id,name,recipient_count,tenant_id) VALUES(1,'W',1,NULL),(2,'G',1,2)");
$pdo->prepare('INSERT INTO newsletter_recipients(id,list_id,email,unsubscribe_token,status) VALUES(1,1,?,?,"active"),(2,2,?,?,"active")')->execute(['same@example.test',str_repeat('b',64),'same@example.test',$token]);
check((new NewsletterService($pdo))->unsubscribe($token,999),'Own token rejected');
check($pdo->query('SELECT status FROM newsletter_recipients WHERE id=1')->fetchColumn()==='active','Cross tenant unsubscribe');
check($pdo->query('SELECT status FROM newsletter_recipients WHERE id=2')->fetchColumn()==='suppressed','Own unsubscribe not persisted');
check((int)$pdo->query('SELECT COUNT(*) FROM newsletter_suppressions')->fetchColumn()===0,'Own unsubscribe wrote global suppressions');
// Delayed lead notices retain the tenant and recheck the recipient's membership.
$pdo->exec('ALTER TABLE users ADD email VARCHAR(254), ADD wenzel_contact_id INT');
$pdo->exec("UPDATE users SET email='gm-user@example.test',wenzel_contact_id=7 WHERE id=2; UPDATE users SET email='wenzel-user@example.test',wenzel_contact_id=7 WHERE id=4");
$pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,2,'active',7)");
$pdo->exec("ALTER TABLE app_tenants ADD COLUMN IF NOT EXISTS entry_domain VARCHAR(190); UPDATE app_tenants SET entry_domain='gm.example.test' WHERE id=2");
$pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/329_lead_notification_queue.sql'));
\App\Tenancy\TenantNewsletterLeadNotification::notify($gmScope,(int)$lead['id']);
$notice=$pdo->query('SELECT * FROM lead_notification_queue')->fetch();
check($notice!==false && (int)$notice['recipient_user_id']===2,'Own lead notification recipient missing');
check((int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn()===1,'Wenzel recipient received own notice');
$payload=json_decode($notice['payload_json'],true);check($payload['tenant_id']===2&&str_contains($payload['body'],'https://gm.example.test/'),'Own notification lost tenant URL');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2");
$noticeResult=\App\Services\LeadNotificationQueueService::process($pdo,null,time()+400);
check($noticeResult['skipped']===1&&App\Services\MailDeliveryService::$calls===[],'Revoked notification escaped into global transport');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2");
// Actor/tenant/revision signatures reject stale and forged context.
$_SESSION=['user_id'=>2,'tenant_workspace'=>['revision'=>'a']];$fields=$gmScope->formFields();$gmScope->verifyForm($fields);
$_SESSION['tenant_workspace']['revision']='b';$gmScope->verifyForm($fields); // Returning to the same signed tenant preserves open forms.
denied(fn()=>$gmScope->verifyForm([]));
$_SESSION['tenant_workspace']['revision']='a';$other=new NewsletterTenantScope($pdo,1,2,1);denied(fn()=>$other->verifyForm($fields),PermissionConflict::class);
// Global sysadmin needs no membership; current account/role revocation still wins.
$admin=new NewsletterService($pdo,new NewsletterTenantScope($pdo,2,1,1));check(count($admin->dispatchTypes())===4,'Sysadmin restricted');
$viewWorker=NewsletterTenantScope::worker($pdo,['tenant_id'=>2,'dispatch_actor_id'=>1,'dispatch_restricted_view'=>1,'dispatch_view_role_id'=>2]);
check($viewWorker->types()===['presentation'],'Worker lost selected role view');
$pdo->exec('DELETE FROM role_permissions WHERE role_id=2');denied(fn()=>$viewWorker->types());
$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
$plainWorker=NewsletterTenantScope::worker($pdo,['tenant_id'=>2,'dispatch_actor_id'=>1]);check(count($plainWorker->types())===4,'Worker Sysadmin restricted');
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");denied(fn()=>$gm->createCampaignTemplate($input,2));check(!$pdo->inTransaction(),'Guard failure left open transaction');
$pdo->exec("UPDATE users SET status='active' WHERE id=2");$pdo->exec('DELETE FROM user_roles WHERE user_id=2');denied(fn()=>$gmScope->guard());
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$admin->dispatchTypes());
echo "OK: runtime tenant types, templates, campaigns, settings, direct access, context signatures, live roles and atomic failures\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
}
