<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: Zusatztext Zahlungsbedingungen je Mandant (Migration 547) und
// Umbenennung „Kontaktperson für dieses Angebot“ (Migration 548). Nur gegen isolierte synthetische Instanz.
require dirname(__DIR__).'/vendor/autoload.php';
use App\Tenancy\{TenantCustomerDefaults,TenantOfferPdfPaymentTerms,PermissionConflict};
use App\Services\{OfferPdfIntroPayment,OfferPdfIntroContacts};

function checkNote(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function failsNote(callable $fn, string $type): void {
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $type) return; throw $e; }
    throw new RuntimeException('Expected '.$type);
}
$uid=posix_geteuid();
$runtime=getenv('WC_TEST_MARIADB_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
checkNote(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Wrong local runtime');
checkNote(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkNote(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not isolated synthetic database');
$db='weconnect_intro_payment_note_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
$run=static function(string $file)use($pdo):void{foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql)$pdo->exec($sql);};
$note='Rechnungsversand: ausschließlich elektronisch per Mail';
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(30),name VARCHAR(90),access_enabled INT)');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30))');
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');
    $pdo->exec('CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(90) PRIMARY KEY,setting_value VARCHAR(90),is_active INT)');
    $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT UNSIGNED,customer_id INT)');
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','GlobalMind',1),(3,'wecombi','WeCombi',1)");
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','SYSADMIN')");
    $pdo->exec('INSERT INTO user_roles VALUES(3,1)');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,3,'active')");
    $pdo->exec("INSERT INTO offer_settings VALUES('customer_default_payment_terms_days','14',1),('customer_default_invoice_cycle_days','7',1)");
    $pdo->exec('INSERT INTO offers VALUES(10,1,5),(30,3,5)');
    $run('346_tenant_customer_defaults.sql');
    $run('348_customer_default_base.sql');
    $pdo->exec("UPDATE tenant_customer_defaults SET payment_terms_days=21 WHERE tenant_id=1");
    $pdo->exec("INSERT INTO tenant_customer_defaults(tenant_id,payment_terms_days,invoice_cycle_days) VALUES(2,14,7)");
    $before=$pdo->query('SELECT tenant_id,payment_terms_days,invoice_cycle_days,use_base,revision FROM tenant_customer_defaults ORDER BY tenant_id')->fetchAll();
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $service=new TenantCustomerDefaults($pdo);
    checkNote(!$service->noteReady() && $service->introPaymentNoteForOffer(30)==='','Note visible before migration');
    failsNote(fn()=>$service->save(2,3,0,[TenantCustomerDefaults::NOTE_KEY=>'x'],null,true),DomainException::class);

    // Migration 547 twice: column, WeCombi prefilled with inherited base, other tenants unchanged.
    $run('547_tenant_intro_payment_note.sql');$run('547_tenant_intro_payment_note.sql');
    App\Core\DatabaseSchema::forget($pdo);
    $service=new TenantCustomerDefaults($pdo);
    $after=$pdo->query('SELECT tenant_id,payment_terms_days,invoice_cycle_days,use_base,revision FROM tenant_customer_defaults WHERE tenant_id IN (1,2) ORDER BY tenant_id')->fetchAll();
    checkNote($after===$before,'Existing tenant rows changed');
    $wecombi=$service->load(3);
    checkNote($wecombi['inherited'] && $wecombi[TenantCustomerDefaults::KEYS[0]]===14 && $wecombi[TenantCustomerDefaults::NOTE_KEY]===$note && $wecombi['revision']===1,'WeCombi prefill/inheritance wrong');
    checkNote($service->load(1)[TenantCustomerDefaults::NOTE_KEY]==='' && $service->load(2)[TenantCustomerDefaults::NOTE_KEY]==='' && $service->load(0)[TenantCustomerDefaults::NOTE_KEY]==='','Other tenants or base prefilled');
    // Base change still reaches WeCombi (inheritance kept).
    $pdo->exec('UPDATE customer_default_base SET payment_terms_days=30 WHERE id=1');
    checkNote($service->load(3)[TenantCustomerDefaults::KEYS[0]]===30,'WeCombi no longer inherits base');
    // Explicit own text is never overwritten by a repeated migration; NULL row receives it.
    $pdo->exec("UPDATE tenant_customer_defaults SET intro_payment_note='Eigener Text' WHERE tenant_id=3");
    $run('547_tenant_intro_payment_note.sql');
    checkNote($service->load(3)[TenantCustomerDefaults::NOTE_KEY]==='Eigener Text','Migration overwrote saved text');
    $pdo->exec("UPDATE tenant_customer_defaults SET intro_payment_note=NULL WHERE tenant_id=3");
    $rev=$service->load(3)['revision'];
    $run('547_tenant_intro_payment_note.sql');
    checkNote($service->load(3)[TenantCustomerDefaults::NOTE_KEY]===$note && $service->load(3)['revision']===$rev+1,'Empty existing row not filled or revision not bumped');
    $pdo->exec("UPDATE tenant_customer_defaults SET intro_payment_note='".$note."' WHERE tenant_id=3");

    // Save: text independent of „Grundwert verwenden“, validation, empty = NULL, old form without field keeps text.
    $rev=$service->load(3)['revision'];
    $service->save(2,3,$rev,[TenantCustomerDefaults::NOTE_KEY=>'  Neuer Hinweis  '],$service->load(0)['revision'],true);
    $w=$service->load(3);
    checkNote($w['inherited'] && $w[TenantCustomerDefaults::NOTE_KEY]==='Neuer Hinweis','Inherited save lost text');
    $service->save(2,3,$w['revision'],[TenantCustomerDefaults::KEYS[0]=>'10',TenantCustomerDefaults::KEYS[1]=>'5'],$service->load(0)['revision'],false);
    $w=$service->load(3);
    checkNote(!$w['inherited'] && $w[TenantCustomerDefaults::KEYS[0]]===10 && $w[TenantCustomerDefaults::NOTE_KEY]==='Neuer Hinweis','Form without note field erased text');
    foreach(["Zeile 1\nZeile 2",str_repeat('ä',256),[],"Tab\tText"] as $bad)failsNote(fn()=>$service->save(2,3,$w['revision'],[TenantCustomerDefaults::NOTE_KEY=>$bad],$service->load(0)['revision'],true),InvalidArgumentException::class);
    checkNote(TenantCustomerDefaults::validateNote(str_repeat('ä',255))===str_repeat('ä',255),'Max length rejected');
    $service->save(2,3,$w['revision'],[TenantCustomerDefaults::NOTE_KEY=>'   '],$service->load(0)['revision'],true);
    checkNote($pdo->query('SELECT intro_payment_note FROM tenant_customer_defaults WHERE tenant_id=3')->fetchColumn()===null,'Empty text not stored as NULL');
    failsNote(fn()=>$service->save(2,3,1,[TenantCustomerDefaults::NOTE_KEY=>'x'],null,true),PermissionConflict::class);
    failsNote(fn()=>$service->save(1,3,$service->load(3)['revision'],[TenantCustomerDefaults::NOTE_KEY=>'x'],null,true),DomainException::class);
    // New tenant row (revision 0) with text, via sysadmin without membership.
    $service->save(3,2,$service->load(2)['revision'],[TenantCustomerDefaults::NOTE_KEY=>'GM Hinweis'],null,true);
    checkNote($service->load(2)[TenantCustomerDefaults::NOTE_KEY]==='GM Hinweis','Sysadmin save failed');
    $audit=json_decode((string)$pdo->query('SELECT after_values FROM tenant_customer_defaults_audit WHERE tenant_id=2 ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
    checkNote(($audit[TenantCustomerDefaults::NOTE_KEY]??null)==='GM Hinweis','Audit lacks text');

    // Live path: offer tenant decides.
    $pdo->exec("UPDATE tenant_customer_defaults SET intro_payment_note='".$note."' WHERE tenant_id=3");
    checkNote($service->introPaymentNoteForOffer(30)===$note && $service->introPaymentNoteForOffer(10)==='' && $service->introPaymentNoteForOffer(999)==='','Live offer note wrong');

    // Captured stand: new line under Fakturenlauf; older stands without key stay unchanged.
    $text=(new ReflectionMethod(OfferPdfIntroPayment::class,'text'));
    checkNote($text->invoke(null,'14 Tage netto','alle 7 Tage',$note)==="Zahlungsziel: 14 Tage netto\nFakturenlauf: alle 7 Tage\n".$note,'Text order wrong');
    checkNote($text->invoke(null,'14 Tage netto','alle 7 Tage','')==="Zahlungsziel: 14 Tage netto\nFakturenlauf: alle 7 Tage",'Empty note added line');
    $stand=['tenant_id'=>3,'offer_id'=>30,'content'=>['offer'=>['customer_id'=>5]],'payment_terms'=>['tenant_id'=>3,'offer_id'=>30,'customer_id'=>5,'values'=>['content'=>'x','payment_terms_text'=>'14 Tage','invoice_cycle_text'=>'alle 7 Tage','invoice_cycle_resolved_text'=>'alle 7 Tage']]];
    $terms=new TenantOfferPdfPaymentTerms();
    checkNote($terms->introductionNote($stand)==='','Old stand got a note');
    $stand['payment_terms']['values'][TenantCustomerDefaults::NOTE_KEY]=$note;
    checkNote($terms->introductionNote($stand)===$note,'Captured note lost');
    $stand['payment_terms']['values'][TenantCustomerDefaults::NOTE_KEY]=['x'];
    failsNote(fn()=>$terms->introductionNote($stand),DomainException::class);

    // Migration 548 twice: only exact old wording changes.
    $pdo->exec('CREATE TABLE offer_templates(id INT PRIMARY KEY,pdf_contact_defaults_json LONGTEXT NULL,updated_at DATETIME NULL)');
    $pdo->exec("INSERT INTO offer_templates VALUES(2,'{\"processor_label\":\"Zuständige Kontaktperson für dieses Angebot\",\"sales\":1}',NULL),(6,'{\"processor_label\":\"Zuständige Kontaktperson für dieses Angebot\"}',NULL),(3,'{\"cover_processor_label\":\"Verantwortliche(r)\"}',NULL),(7,'{\"processor_label\":\"Eigene Bezeichnung\"}',NULL),(8,NULL,NULL),(9,'kein json',NULL)");
    $run('548_annual_processor_label_rename.sql');$run('548_annual_processor_label_rename.sql');
    $rows=$pdo->query('SELECT id,pdf_contact_defaults_json j FROM offer_templates ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    checkNote(json_decode($rows[2],true)===['processor_label'=>'Kontaktperson für dieses Angebot','sales'=>1],'Template 2 not renamed');
    checkNote(json_decode($rows[6],true)['processor_label']==='Kontaktperson für dieses Angebot','Template 6 not renamed');
    checkNote($rows[3]==='{"cover_processor_label":"Verantwortliche(r)"}' && json_decode($rows[7],true)['processor_label']==='Eigene Bezeichnung' && $rows[8]===null && $rows[9]==='kein json','Unrelated templates changed');

    // Fixed introduction heading.
    $groups=OfferPdfIntroContacts::groups(null,['name'=>'Anna Test','email'=>'anna@example.test']);
    checkNote($groups[0]['heading']==='Kontaktperson für dieses Angebot:','Intro heading not renamed');
    echo "PASS: intro payment note migration/repetition, tenant isolation, inheritance kept, validation, conflicts, audit, live/captured output; processor label rename migration and intro heading.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
