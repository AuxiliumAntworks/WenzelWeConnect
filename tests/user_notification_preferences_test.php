<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\UserNotificationPreferenceService as Preferences;
use App\Services\UserPreferenceService;
use App\Services\UserNotificationSettingsService as Settings;
use App\Services\CustomerActivityNotificationService as Activity;
function db_table_exists(PDO $pdo,string $table): bool { return App\Core\DatabaseSchema::tableExists($pdo,$table); }
function db_column_exists(string $table,string $column): bool { return App\Core\DatabaseSchema::hasColumn(App\Core\Database::pdo(),$table,$column); }
function wenzel_public_base_url(): string { return 'https://example.test'; }
function branding_asset_path(string $key): ?string { return null; }
$pdo=new MailTestPdo();
$pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/329_lead_notification_queue.sql'));
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,email TEXT,wenzel_contact_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$pdo->exec('CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER)');
$pdo->exec('CREATE TABLE user_preferences (user_id INTEGER,preference_key TEXT,preference_value TEXT,created_at TEXT,updated_at TEXT,PRIMARY KEY(user_id,preference_key))');
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY,name TEXT,email TEXT,is_active INTEGER,is_sales INTEGER)');
$pdo->exec("INSERT INTO wenzel_contacts VALUES (8,'Vertrieb','sales-contact@example.test',1,1),(9,'Legacy','legacy@example.test',1,1)");
$pdo->exec("INSERT INTO users VALUES (1,'Vertrieb','sales-user@example.test',8,'active'),(2,'Legacy','legacy@example.test',NULL,'active'),(3,'Administrator','admin@example.test',NULL,'active')");
$pdo->exec("INSERT INTO roles VALUES (1,'sysadmin','Sysadmin')");
$pdo->exec('INSERT INTO user_roles VALUES (3,1)');
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT,default_sales_contact_id INTEGER)');
$pdo->exec("INSERT INTO customers VALUES (10,'Müller <Söhne>',8),(11,'Fremder Kunde',NULL)");
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY,customer_id INTEGER,title TEXT)');
$pdo->exec("INSERT INTO offers VALUES (20,10,'Transport'),(21,11,'Andere Firma')");
$pdo->exec('CREATE TABLE leads (id INTEGER PRIMARY KEY,customer_id INTEGER,subject TEXT)');
$pdo->exec("INSERT INTO leads VALUES (30,10,'Gespräch')");
mailSame([1],array_column(Preferences::usersForContact($pdo,8),'id'),'Explicit contact association must work with differing email addresses.');
mailSame([2],array_column(Preferences::usersForContact($pdo,9),'id'),'Legacy email association must work.');
mailSame(false,Preferences::enabled($pdo,1,'customer_offer_created'),'Offer creation is opt-in without saved preferences.');
mailSame(true,Preferences::enabled($pdo,1,'offer_sent'),'Successful customer delivery remains enabled by default.');
$defaultTransport=new class implements App\Services\MailTransport {
    public array $messages=[];
    public function send(App\Services\MailMessage $message): bool { $this->messages[]=$message; return true; }
};
mailSame([],Activity::notify($pdo,'customer_offer_created',20,3,transport:$defaultTransport),'Default settings must suppress the premature creation email.');
mailSame([], $defaultTransport->messages, 'Creation must not reach the transport by default.');
$defaultHtml=(new App\Views\ViewRenderer())->render('users/notification-preferences',['id'=>1,'definitions'=>Preferences::definitions(),'values'=>[],'error'=>'','saved'=>false]);
mailCheck((bool)preg_match('/<input\b(?=[^>]*name="preferences\[notify_customer_offer_created\]")[^>]*>/', $defaultHtml, $creationInput), 'Creation toggle remains configurable.');
mailCheck(!str_contains($creationInput[0], 'checked'), 'Creation toggle must render unchecked by default.');
mailCheck((bool)preg_match('/<input\b(?=[^>]*name="preferences\[notify_offer_sent\]")[^>]*checked[^>]*>/', $defaultHtml), 'Delivery toggle must render checked by default.');
$input=[];foreach (Preferences::definitions() as $definition) { $input[$definition['input_name']]='1'; }
unset($input['notify_customer_lead_changed'],$input['notify_offer_sent'],$input['offer_contact_pdf_visible']);
$input['customers_revenue_only']='0';
Settings::save($pdo,1,$input,3,true,true);
mailSame(false,Preferences::enabled($pdo,1,'customer_lead_changed'),'Unchecked switches must persist off.');
mailSame(true,Preferences::enabled($pdo,1,'customer_offer_created'),'Other switches remain independent.');
mailSame(false,Preferences::allowsEmail($pdo,'sales-contact@example.test','offer_sent'),'Linked contact delivery must honor user settings.');
mailSame(false,Preferences::allowsEmail($pdo,'sales-user@example.test','offer_sent'),'User address delivery must honor the same settings.');
mailSame(true,Preferences::allowsEmail($pdo,'external@example.test','offer_sent'),'External recipients must not inherit another user preference.');
mailSame('external@example.test',Preferences::filterEmails($pdo,'sales-contact@example.test; external@example.test','offer_sent'),'Mixed recipients must be filtered individually.');
mailSame(false,Preferences::pdfVisible($pdo,8),'PDF default must use the linked user.');
mailSame(true,UserPreferenceService::boolean($pdo,1,UserPreferenceService::CUSTOMER_REVENUE_ONLY),'Notification save must not change unrelated settings.');
mailThrows(fn()=>Settings::save($pdo,1,[],2,false,false),'Keine Berechtigung');
mailThrows(fn()=>Settings::save($pdo,3,[],2,true,false),'Sysadmin');
mailThrows(fn()=>Settings::save($pdo,999,[],3,true,true),'nicht gefunden');
$pdo->exec("CREATE TRIGGER reject_preference BEFORE INSERT ON user_preferences WHEN NEW.preference_key='notifications.offer_sent' BEGIN SELECT RAISE(FAIL,'isolated preference failure'); END");
mailThrows(fn()=>Settings::save($pdo,1,[],3,true,true),'isolated preference failure');
mailSame(true,Preferences::enabled($pdo,1,'customer_offer_created'),'Failed save must roll back every switch.');
$pdo->exec('DROP TRIGGER reject_preference');
$transport=new class implements App\Services\MailTransport {
    public array $messages=[];
    public function send(App\Services\MailMessage $message): bool { $this->messages[]=$message; return true; }
};
mailSame(['sales-user@example.test'],Activity::notify($pdo,'customer_offer_created',20,3,transport:$transport),'Offer creation must deliver to the customer sales user.');
// Lead delivery is covered by lead_notification_digest_test.php and now queued.
mailSame(true,Preferences::enabled($pdo,1,'customer_lead_created'),'Lead creation must retain its own preference.');
mailSame(['sales-user@example.test'],Activity::notify($pdo,'customer_lead_created',30,3,transport:$transport),'Lead creation must return the queued recipient.');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn(),'Enabled lead event must be queued.');
mailSame([],Activity::notify($pdo,'customer_lead_changed',30,3,transport:$transport),'Disabled lead changes must not send.');
mailSame([],Activity::notify($pdo,'customer_offer_created',21,3,transport:$transport),'Unassigned customer must not notify another sales user.');
mailSame(1,count($transport->messages),'Only immediate offer events must reach this transport.');
$pdo->beginTransaction();
mailSame([],Activity::notify($pdo,'customer_offer_created',20,3,transport:$transport),'Uncommitted data must not be mailed.');
$pdo->rollBack();
$deliveryOnlyInput=$input;
unset($deliveryOnlyInput['notify_customer_offer_created']);
$deliveryOnlyInput['notify_offer_sent']='1';
Settings::save($pdo,1,$deliveryOnlyInput,3,true,true);
mailSame(false,Preferences::enabled($pdo,1,'customer_offer_created'),'Creation can be switched off again in settings.');
mailSame(true,Preferences::enabled($pdo,1,'offer_sent'),'Delivery remains independently switchable.');
mailSame([],Activity::notify($pdo,'customer_offer_created',20,3,transport:$transport),'Explicitly disabled creation does not send.');
Settings::save($pdo,1,$input,3,true,true);
$pdo->exec("UPDATE users SET status='blocked' WHERE id=1");
mailSame([],Activity::notify($pdo,'customer_offer_created',20,3,transport:$transport),'Blocked users must not receive new notifications.');
$html=(new App\Views\ViewRenderer())->render('users/notification-preferences',['id'=>1,'definitions'=>Preferences::definitions(),'values'=>UserPreferenceService::storedValues($pdo,1),'error'=>'<Test>','saved'=>true]);
foreach (['&lt;Test&gt;','/system/users/notification-preferences','name="_csrf"','notify_customer_offer_created','offer_contact_pdf_visible'] as $needle) { mailCheck(str_contains($html,$needle),'Settings view missing '.$needle); }
$routes=file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
mailCheck(str_contains($routes,"[\\App\\Http\\Controller\\UserNotificationSettingsController::class, 'save'], 'users.manage');"),'Settings route must require user administration.');
echo "user notification preferences test passed\n";
