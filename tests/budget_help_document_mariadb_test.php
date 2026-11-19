<?php
declare(strict_types=1);
// Nutzerauftrag 18.11.2026: Hilfedokument Budgetplanung (Migration 511, App\Help\BudgetHelpService).
// Läuft gegen die isolierte lokale MariaDB (tools/local-test/mariadb.sh start).
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/bootstrap.php';
use App\Help\{BudgetHelpService,HelpPageService,HelpService};
use App\Services\{BudgetAccess,BudgetConflict,BudgetSettingsService};
function checkHelp(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function failsHelp(callable $fn,string $type,string $label): void { try { $fn(); } catch (Throwable $e) { if ($e instanceof $type) return; throw new RuntimeException($label.': unexpected '.get_class($e).' '.$e->getMessage()); } throw new RuntimeException($label.': expected '.$type); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkHelp(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Wrong local runtime');
checkHelp(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkHelp(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not isolated synthetic database');
$db='weconnect_budget_help_test_'.bin2hex(random_bytes(6));
$root=sys_get_temp_dir().'/budget-help-test-'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$login=static function(int $user): void { $_SESSION=['user_id'=>$user]; BudgetHelpService::reset(); };
$png=static function(int $w=3,int $h=2): string { $im=imagecreatetruecolor($w,$h); ob_start(); imagepng($im); return (string)ob_get_clean(); };
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NULL,event_type VARCHAR(100) NOT NULL,entity_type VARCHAR(100) NULL,entity_id VARCHAR(100) NULL,ip_address VARCHAR(45) NULL,user_agent TEXT NULL,old_data LONGTEXT NULL,new_data LONGTEXT NULL,message TEXT NULL,created_at DATETIME NOT NULL) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(32) NOT NULL UNIQUE,name VARCHAR(190) NOT NULL,access_enabled TINYINT(1) NOT NULL DEFAULT 0,entry_domain VARCHAR(253) NULL) ENGINE=InnoDB");
    $pdo->exec('CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED NOT NULL PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL,email VARCHAR(190) NOT NULL,status ENUM('invited','active','locked','disabled') NOT NULL DEFAULT 'active') ENGINE=InnoDB");
    $pdo->exec('CREATE TABLE roles(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,code VARCHAR(80) NOT NULL UNIQUE) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE user_roles(user_id INT UNSIGNED NOT NULL,role_id INT UNSIGNED NOT NULL,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE permissions(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(120) NOT NULL UNIQUE,name VARCHAR(150) NOT NULL,description TEXT NULL,category VARCHAR(80) NOT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE role_permissions(role_id INT UNSIGNED NOT NULL,permission_id INT UNSIGNED NOT NULL,PRIMARY KEY(role_id,permission_id)) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED NOT NULL,tenant_id INT UNSIGNED NOT NULL,status ENUM('active','disabled') NOT NULL DEFAULT 'disabled',PRIMARY KEY(user_id,tenant_id)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled,entry_domain) VALUES(1,'wenzel','Wenzel',1,'weconnect.example.test'),(2,'globalmind','GlobalMind',1,'gm.example.test')");
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $pdo->exec("INSERT INTO users(id,name,email,status) VALUES(1,'Sysadmin','sys@example.test','active'),(2,'Andrea Controller','admin@example.test','active'),(3,'Erika Bearbeiter','erika@example.test','active'),(4,'Viktor Leser','viktor@example.test','active'),(5,'Otto Ohne','otto@example.test','active'),(6,'Zweiter Verwalter','zweit@example.test','active')");
    $pdo->exec("INSERT INTO roles(id,name,code) VALUES(1,'Sysadmin','sysadmin'),(2,'Administrator','admin'),(3,'Controlling lesen','budget_reader'),(4,'Innendienst','office')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(4,3),(5,4),(3,4),(6,2)');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,1,'active'),(3,1,'active'),(4,1,'active'),(5,1,'active'),(6,1,'active')");

    foreach (['506_budget_planning.sql','509_budget_plan_notes.sql'] as $file) foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO role_permissions SELECT 3,id FROM permissions WHERE code='budget.view'");
    App\Core\DatabaseSchema::forget($pdo);

    // Vor Migration 511: Budget läuft, Hilfedokument bleibt unsichtbar (kompatibel mit laufendem Code).
    $login(4);
    checkHelp(BudgetAccess::menuVisible() && !BudgetHelpService::ready($pdo) && !BudgetHelpService::visible() && BudgetHelpService::article()===null,'Before migration 511 the help document must stay hidden');
    checkHelp(!HelpService::canOpenCenter() && !HelpService::canShowContext('/system/controlling/budget'),'Before migration no help center for budget-only users');

    $migration=(string)file_get_contents(dirname(__DIR__).'/_database/migrations/511_budget_help_document.sql');
    foreach ([1,2] as $run) foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    App\Core\DatabaseSchema::forget($pdo);
    checkHelp((int)$pdo->query('SELECT COUNT(*) FROM budget_help_documents')->fetchColumn()===0 && (int)$pdo->query('SELECT COUNT(*) FROM budget_help_images')->fetchColumn()===0,'Migration is additive, no rows (start content empty)');

    // Sichtbarkeit (Entscheidung: alle mit Budgetzugriff, unabhängig vom globalen Hilfemodus)
    $login(4);
    checkHelp(BudgetHelpService::visible() && HelpService::canOpenCenter() && !HelpService::canView(),'Budget reader opens help center although global help is sysadmin-only');
    checkHelp(HelpService::canShowContext('/system/controlling/budget') && HelpService::canShowContext('/system/controlling/budget/department?id=1&year=2027') && HelpService::canShowContext('/system/settings/budget') && !HelpService::canShowContext('/system/offers') && !HelpService::canShowContext('/system/controlling/budgetx'),'Context help only on budget pages for budget-only users');
    $a=BudgetHelpService::article();
    checkHelp($a!==null && $a['empty']===true && str_contains($a['html'],BudgetHelpService::EMPTY_TEXT) && $a['edit_url']==='','Empty document shows hint, reader has no edit link');
    $index=HelpPageService::index('');
    checkHelp(count($index['articles'])===1 && $index['articles'][0]['slug']===BudgetHelpService::SLUG && array_keys($index['categories'])===['Controlling'],'Budget-only help center lists only the budget article');
    checkHelp(count(HelpPageService::index('budget')['articles'])===1 && HelpPageService::index('zzzunbekannt')['articles']===[],'Search over the budget article');
    checkHelp(HelpPageService::article('controlling/budget')['article']['title']==='Budgetplanung' && HelpPageService::article('offers/overview')===null,'Article page: budget yes, file articles no');
    $login(5);
    checkHelp(!BudgetHelpService::visible() && BudgetHelpService::article()===null && !HelpService::canOpenCenter() && HelpPageService::article('controlling/budget')===null,'User without budget access sees nothing');
    $login(1);
    checkHelp(HelpService::canView() && BudgetHelpService::article()['edit_url']==='/system/controlling/budget/help/edit','Sysadmin: full help and edit link without grant');
    checkHelp(isset(HelpPageService::index('')['categories']['Controlling']),'Sysadmin help center contains the Controlling category');

    // Bearbeiten nur mit budget.manage, Recheck in der Transaktion
    $service=new BudgetHelpService($pdo,$root);
    $draft=bin2hex(random_bytes(16));
    $login(4);$reader=BudgetHelpService::access();
    failsHelp(fn()=>$service->save($reader,'<p>x</p>',0,$draft),DomainException::class,'reader must not save');
    failsHelp(fn()=>$service->upload($reader,$draft,$png()),DomainException::class,'reader must not upload');
    $login(2);$admin=BudgetHelpService::access();
    checkHelp($admin->canManage() && BudgetHelpService::canEdit(),'Admin (budget.manage) edits');
    failsHelp(fn()=>$service->save($admin,'<p>x</p>',0,'kein-draft'),InvalidArgumentException::class,'invalid draft key');
    failsHelp(fn()=>$service->upload($admin,$draft,'GIF89a nicht wirklich'),InvalidArgumentException::class,'invalid image');
    $image=$service->upload($admin,$draft,$png());
    checkHelp($image>0 && count(glob($root.'/1/*.png'))===1 && (fileperms(glob($root.'/1/*.png')[0])&0777)===0600,'Image stored per tenant with 0600');
    $login(6);$other=BudgetHelpService::access();$otherDraft=bin2hex(random_bytes(16));$foreignImage=$service->upload($other,$otherDraft,$png());
    $login(2);$admin=BudgetHelpService::access();
    failsHelp(fn()=>$service->save($admin,'<p><img data-budget-help-image-id="'.$foreignImage.'"></p>',0,$draft),InvalidArgumentException::class,'image from another user draft must be rejected');
    $html='<h1>Titel</h1><p onclick="x()">Planjahr {budget.year}, Abgabe {budget.deadline}, Fragen an {budget.notify_email}. Hallo {user.name}!</p><script>alert(1)</script><p><a href="javascript:alert(1)">böse</a> <a href="https://example.test/a">gut</a></p><p><img src="https://evil.test/x.png" data-budget-help-image-id="'.$image.'" alt="Screenshot &quot;Übersicht&quot;"></p>';
    $r=$service->save($admin,$html,0,$draft);
    $stored=$service->load(1);
    checkHelp($r===['changed'=>true,'revision'=>1] && $stored['revision']===1 && $stored['updated_by_name']==='Andrea Controller','Saved revision 1');
    checkHelp(!str_contains($stored['body_html'],'<script') && !str_contains($stored['body_html'],'onclick') && !str_contains($stored['body_html'],'javascript:') && !str_contains($stored['body_html'],'evil.test') && str_contains($stored['body_html'],'href="https://example.test/a"') && str_contains($stored['body_html'],'Titel') && !str_contains($stored['body_html'],'<h1'),'HTML allowlist');
    checkHelp($pdo->query('SELECT attached_at IS NOT NULL FROM budget_help_images WHERE id='.$image)->fetchColumn()==1 && $pdo->query('SELECT attached_at IS NULL FROM budget_help_images WHERE id='.$foreignImage)->fetchColumn()==1,'Used image attached, foreign draft untouched');
    checkHelp((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='budget.help_saved' AND entity_id='1' AND user_id=2")->fetchColumn()===1,'Audit entry');
    checkHelp($service->save($admin,$html,0,$draft)===['changed'=>false,'revision'=>1],'Same content with old revision is a no-op (double submit)');
    $login(6);$other=BudgetHelpService::access();
    failsHelp(fn()=>$service->save($other,'<p>Andere Fassung</p>',0,$otherDraft),BudgetConflict::class,'stale revision conflicts');
    checkHelp($service->save($other,'<p>Bild bleibt:</p><p><img data-budget-help-image-id="'.$image.'"></p>',1,$otherDraft)['revision']===2,'Second manager may reuse attached images');
    $login(2);$admin=BudgetHelpService::access();
    $service->save($admin,$html,2,$draft);

    // Anzeige: Variablen, Bildfigur, Bildfreigabe
    (new BudgetSettingsService($pdo))->saveYear($admin,['year'=>(string)((int)date('Y')+1),'deadline'=>((int)date('Y')+1).'-01-15']);
    $login(4);$reader=BudgetHelpService::access();
    $a=BudgetHelpService::article();
    checkHelp(str_contains($a['html'],'Planjahr '.((int)date('Y')+1).', Abgabe 15.01.'.((int)date('Y')+1)) && str_contains($a['html'],'Fragen an budgeting@wenzel-logistics.com') && str_contains($a['html'],'Hallo Viktor Leser!'),'Variables replaced with current values');
    checkHelp(str_contains($a['html'],'data-help-image-open') && str_contains($a['html'],'/system/controlling/budget/help/image?id='.$image) && !$a['empty'],'Images rendered as enlargeable help figures');
    checkHelp($service->image($reader,$image)['mime']==='image/png','Reader sees image used in the document');
    failsHelp(fn()=>$service->image($reader,$foreignImage),DomainException::class,'reader must not see unattached draft image');
    $login(2);checkHelp($service->image(BudgetHelpService::access(),$foreignImage)['mime']==='image/png','Manager sees draft images (editor preview)');
    file_put_contents($root.'/1/'.$pdo->query('SELECT storage_name FROM budget_help_images WHERE id='.$image)->fetchColumn(),'manipuliert');
    $login(4);failsHelp(fn()=>$service->image(BudgetHelpService::access(),$image),DomainException::class,'tampered file must not be served');

    // Mandantentrennung: Bild eines anderen Mandanten ist nicht lesbar
    $pdo->exec("INSERT INTO budget_help_images(tenant_id,uploaded_by,draft_key,storage_name,mime_type,size_bytes,sha256,attached_at,created_at) VALUES(2,2,'".str_repeat('a',32)."','".str_repeat('b',36).".png','image/png',1,'".str_repeat('c',64)."',NOW(),NOW())");
    $foreignTenantImage=(int)$pdo->query('SELECT id FROM budget_help_images WHERE tenant_id=2')->fetchColumn();
    $login(2);failsHelp(fn()=>$service->image(BudgetHelpService::access(),$foreignTenantImage),DomainException::class,'foreign tenant image');

    // Leeren: leerer Editorinhalt speichert leer und zeigt wieder den Hinweis
    $login(2);$admin=BudgetHelpService::access();
    $rev=$service->load(1)['revision'];
    $service->save($admin,'<p><br></p>',$rev,$draft);
    $login(4);checkHelp(BudgetHelpService::article()['empty']===true,'Emptied document shows hint again');

    // Rollenentzug / gesperrtes Konto: Recheck in der Transaktion
    $login(2);$admin=BudgetHelpService::access();
    $pdo->exec("UPDATE users SET status='locked' WHERE id=2");
    failsHelp(fn()=>$service->save($admin,'<p>x</p>',$service->load(1)['revision'],$draft),DomainException::class,'locked account');
    $pdo->exec("UPDATE users SET status='active' WHERE id=2");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=2');
    failsHelp(fn()=>$service->save($admin,'<p>x</p>',$service->load(1)['revision'],$draft),DomainException::class,'role revoked');

    echo "budget_help_document_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
    if (is_dir($root)) { foreach (glob($root.'/*/*') ?: [] as $f) @unlink($f); foreach (glob($root.'/*') ?: [] as $d) @rmdir($d); @rmdir($root); }
}
