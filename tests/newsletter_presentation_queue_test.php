<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $canEdit=true;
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
require __DIR__.'/support/newsletter_test_autoload.php';
require __DIR__.'/../app/Services/NewsletterService.php';
require __DIR__.'/../app/Http/Controller/NewsletterController.php';
function require_login(): void {}
function verify_csrf(): void {}
$assert=static function(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); };
$reject=static function(callable $action,string $message) use ($assert): void {
    try { $action(); } catch (RuntimeException $e) { $assert(str_contains($e->getMessage(),$message),$e->getMessage()); return; }
    throw new RuntimeException('Expected rejection: '.$message);
};
$uid=posix_geteuid(); $runtime=getenv('WECONNECT_NEWSLETTER_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
$assert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Local runtime ownership mismatch');
$assert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
$assert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1,'Server must be isolated');
$db='weconnect_presentation_queue_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`'); App\Core\Database::$connection=$pdo;
    $create=static function(string $table,string $columns) use ($pdo): void { $pdo->exec('CREATE TABLE '.$table.' (id INT PRIMARY KEY AUTO_INCREMENT,'.$columns.') ENGINE=InnoDB'); };
    $create('customers','name TEXT,email TEXT,main_customer_number TEXT,city TEXT,country_code TEXT,language_code TEXT');
    $create('customer_contacts','customer_id INT,salutation TEXT,title TEXT,first_name TEXT,last_name TEXT,email TEXT');
    $create('leads','customer_id INT,customer_contact_id INT,offer_id INT,responsible_user_id INT,created_by INT,updated_by INT,lead_type_code TEXT,status_code TEXT,subject TEXT,description TEXT,result_text TEXT,start_at DATETIME,end_at DATETIME,follow_up_at DATETIME,completed_at DATETIME,source TEXT,source_reference TEXT,metadata_json TEXT,created_at DATETIME,updated_at DATETIME');
    $create('lead_entries','lead_id INT,user_id INT,entry_text TEXT,result_code TEXT,follow_up_at DATETIME,created_at DATETIME,updated_at DATETIME');
    $create('newsletter_recipient_lists','name TEXT,recipient_count INT,archived_at DATETIME');
    $create('newsletter_campaigns','title TEXT,subject TEXT,preview_text TEXT,list_id INT,recipient_mode TEXT,design_style TEXT,direct_recipients_json LONGTEXT,system_customer_id INT,system_customer_contact_id INT,system_lead_id INT UNIQUE,content_json LONGTEXT,sender_name TEXT,reply_to TEXT,cc_recipients TEXT,bcc_recipients TEXT,sender_mode TEXT,sender_user_id INT,sender_contact_id INT,sender_snapshot_json LONGTEXT,status VARCHAR(20),created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,scheduled_at DATETIME,queued_at DATETIME,recipient_count INT,deleted_at DATETIME,deleted_by INT');
    $create('newsletter_campaign_attachments','campaign_id INT,original_name TEXT,storage_path TEXT,mime_type TEXT,size_bytes INT,created_by INT,created_at DATETIME');
    $create('newsletter_deliveries','campaign_id INT,recipient_id INT,email VARCHAR(320),first_name TEXT,last_name TEXT,company_name TEXT,country_code TEXT,language_code TEXT,department TEXT,custom_fields_json LONGTEXT,customer_id INT,customer_linked_at DATETIME,customer_linked_by INT,unsubscribe_token TEXT,status TEXT,created_at DATETIME,updated_at DATETIME,UNIQUE KEY(campaign_id,email)');
    $create('newsletter_suppressions','email TEXT');
    $create('newsletter_campaign_templates','name TEXT,system_key TEXT,category TEXT,description TEXT,design_style TEXT,subject TEXT,preview_text TEXT,content_json LONGTEXT');
    $pdo->exec("INSERT INTO customers VALUES(1,'Muster GmbH','office@example.test','K1','Wien','AT','de'),(2,'Other','invalid','K2','Wien','AT','de')");
    $pdo->exec("INSERT INTO customer_contacts VALUES(1,1,'Frau','Dr.','Erika','Muster','erika@example.test'),(2,2,'Herr','','Other','Contact','other@example.test')");
    $pdo->exec("INSERT INTO newsletter_campaign_templates VALUES(1,'Vorstellung','company_presentation','presentation','','info_mail','Hallo','','[{\"type\":\"heading\",\"text\":\"Hallo\"}]'),(2,'Allgemein',NULL,'general','','info_mail','Other','','[]')");
    $service=new App\Services\NewsletterService($pdo);
    $count=static fn(string $table): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
    $input=['title'=>'Vorstellung','subject'=>'Vorstellung','recipient_mode'=>'system','system_customer_id'=>1,'system_customer_contact_id'=>0,'design_style'=>'info_mail','sender_mode'=>'weconnect','content_json'=>'[{"type":"heading","text":"Hallo"}]','preset'=>'company_presentation','presentation_template_id'=>1];
    $snapshot=static function(int $id) use ($pdo): void {
        $s=$pdo->prepare('UPDATE newsletter_campaigns SET sender_snapshot_json=? WHERE id=?');
        $s->execute([json_encode(['name'=>'Test','email'=>'sender@example.test','phone'=>'','signature'=>'','signature_values'=>[],'signature_html'=>'<p>Test</p>','mail_from_email'=>'sender@example.test']),$id]);
    };
    $preset=$service->companyPresentationRecipientPreset(1,0);
    $assert($preset['recipient_context']['email']==='office@example.test' && $count('leads')===0,'Preparing must not create a lead');
    $reject(fn()=>$service->companyPresentationRecipientPreset(1,2),'gehört nicht');
    $reject(fn()=>$service->companyPresentationRecipientPreset(2,0),'gültige allgemeine');
    $reject(fn()=>$service->saveCampaign(array_replace($input,['presentation_template_id'=>2]),10),'Kategorie');
    $draft=$service->saveCampaign($input,10); $id=(int)$draft['id'];
    $assert($count('leads')===0 && $count('lead_entries')===0 && !$draft['system_lead_id'],'Saving must not create a lead');
    $assert($service->campaignTemplateFilterForCampaign($draft)==='presentation','Presentation template restriction must survive without lead');
    $pdo->exec("UPDATE customers SET email='changed@example.test' WHERE id=1");
    $draft=$service->saveCampaign(array_replace($input,['id'=>$id,'preset'=>'','system_customer_id'=>2,'direct_recipients'=>'forged@example.test']),20);
    $assert($draft['direct_recipients'][0]['email']==='office@example.test' && $count('leads')===0,'Resaving must preserve recipient snapshot and defer lead');
    $snapshot($id);
    $service->testCampaign($id,'test@example.test');
    $assert($count('leads')===0 && $count('lead_entries')===0 && $service->findCampaign($id)['status']==='draft','Successful test mail must leave no lead');
    $assert(App\Services\MailDeliveryService::$calls[0][0]==='test@example.test','Test mail must use test recipient');
    App\Services\MailDeliveryService::$succeed=false;
    $reject(fn()=>$service->testCampaign($id,'test@example.test'),'Mailserver');
    App\Services\MailDeliveryService::$succeed=true;
    $assert($count('leads')===0,'Failed test mail must leave no lead');
    $reject(fn()=>$service->queueCampaign($id,'invalid'),'gültiges Versanddatum');
    $assert($count('leads')===0 && $count('newsletter_deliveries')===0,'Rejected scheduling must leave no writes');
    // Fail after the lead INSERT, proving the entire queue/lead/entry/link transaction rolls back.
    $pdo->exec("CREATE TRIGGER reject_presentation_entry BEFORE INSERT ON lead_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='injected entry failure'");
    $reject(fn()=>$service->queueCampaign($id),'injected entry failure');
    $assert($count('leads')===0 && $count('newsletter_deliveries')===0 && $service->findCampaign($id)['status']==='draft','Failed queue must roll back deliveries, lead and status');
    $assert(App\Services\CustomerActivityNotificationService::$events===[],'Failed queue must not notify');
    $pdo->exec('DROP TRIGGER reject_presentation_entry');
    $queued=$service->queueCampaign($id,(new DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i'));
    $lead=$pdo->query('SELECT * FROM leads')->fetch();
    $assert($count('leads')===1 && $count('lead_entries')===1 && (int)$queued['system_lead_id']===(int)$lead['id'],'Queue creates and links exactly one lead');
    $assert($lead['customer_contact_id']===null && $lead['status_code']==='open' && (int)$lead['responsible_user_id']===10,'General recipient and original responsible user');
    $meta=json_decode($lead['metadata_json'],true);
    $assert($meta['recipient_email']==='office@example.test' && $meta['newsletter_campaign_id']===$id && $meta['recipient_kind']==='company_email','Lead uses delivery snapshot');
    $assert(count(App\Services\CustomerActivityNotificationService::$events)===1,'Notify once after commit');
    $reject(fn()=>$service->queueCampaign($id),'bereits zum Versand');
    $assert($count('leads')===1,'Repeated queue must not duplicate leads');
    // Existing lead links (including legacy drafts) are retained when queued again.
    $pdo->exec('UPDATE newsletter_campaigns SET status="draft" WHERE id='.$id);
    $service->queueCampaign($id);
    $assert($count('leads')===1 && count(App\Services\CustomerActivityNotificationService::$events)===1,'Existing lead must be reused');
    $personal=$service->saveCampaign(array_replace($input,['system_customer_contact_id'=>1]),10); $snapshot((int)$personal['id']);
    $pdo->exec("UPDATE customer_contacts SET email='new-erika@example.test' WHERE id=1");
    $service->queueCampaign((int)$personal['id']);
    $personalLead=$pdo->query('SELECT * FROM leads ORDER BY id DESC LIMIT 1')->fetch();
    $assert((int)$personalLead['customer_contact_id']===1 && str_contains($personalLead['subject'],'Dr. Erika Muster') && json_decode($personalLead['metadata_json'],true)['recipient_email']==='erika@example.test','Personal introduction uses original contact snapshot');
    $ordinary=$service->saveCampaign(array_replace($input,['preset'=>'','system_customer_contact_id'=>1]),10); $snapshot((int)$ordinary['id']);
    $service->queueCampaign((int)$ordinary['id']);
    $assert($count('leads')===2,'Ordinary system campaign must not create presentation lead');
    $empty=$service->saveCampaign($input,10); $snapshot((int)$empty['id']);
    $pdo->exec('UPDATE newsletter_campaigns SET direct_recipients_json="[]" WHERE id='.(int)$empty['id']);
    $reject(fn()=>$service->queueCampaign((int)$empty['id']),'keine versandfähigen');
    $assert($count('leads')===2 && $service->findCampaign((int)$empty['id'])['status']==='draft','No eligible recipient means no lead');
    $pdo->exec('UPDATE newsletter_campaigns SET status="sent" WHERE id='.$id);
    $copy=$service->duplicateCampaignForAnotherSystemContact($id,10);
    $assert(!$copy['system_lead_id'] && $count('leads')===2,'Resend draft must defer its new lead');
    $snapshot((int)$copy['id']);
    $reject(fn()=>$service->queueCampaign((int)$copy['id']),'keine versandfähigen');
    $assert($count('leads')===2,'Unselected resend recipient must not create a lead');
    $copy=$service->saveCampaign(array_replace($input,['id'=>(int)$copy['id'],'preset'=>'','system_customer_contact_id'=>1]),10);
    $snapshot((int)$copy['id']);
    $service->queueCampaign((int)$copy['id']);
    $assert($count('leads')===3,'Resent presentation must create its lead at queue transition');
    $deletable=$service->saveCampaign($input,10);
    $service->deleteDraftCampaign((int)$deletable['id'],10);
    $assert($count('leads')===3 && $service->findCampaign((int)$deletable['id'])===null,'Deleting unused draft must leave no lead');
    $guarded=$service->saveCampaign($input,10); $snapshot((int)$guarded['id']);
    $_POST=['id'=>(int)$guarded['id']]; $_SESSION=['user_id'=>20];
    $controller=new App\Http\Controller\NewsletterController();
    App\Auth\Auth::$canEdit=false;
    try { $controller->queueCampaign(); } catch (LogicException $e) { $assert(str_starts_with($e->getMessage(),'redirect:'),'Controller did not redirect'); }
    $assert($service->findCampaign((int)$guarded['id'])['status']==='draft' && $count('leads')===3 && $_SESSION['newsletter_flash']['type']==='danger','Missing customer-edit permission must block queue and lead creation');
    App\Auth\Auth::$canEdit=true;
    try { $controller->queueCampaign(); } catch (LogicException $e) { $assert(str_starts_with($e->getMessage(),'redirect:'),'Controller did not redirect'); }
    $assert($service->findCampaign((int)$guarded['id'])['status']==='queued' && $count('leads')===4 && $_SESSION['newsletter_flash']['type']==='success','Authorized controller must queue and create lead');
    $assert(in_array('newsletter.company_presentation_lead_created',array_column(App\Core\Audit::$events,0),true),'Lead creation must be audited at queue transition');
    echo "newsletter presentation queue tests passed\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
}
