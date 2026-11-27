<?php
declare(strict_types=1);
// Nutzerauftrag 17.11.2026: Budgetplanung (Migration 506, Budget*-Services). Läuft gegen die isolierte lokale MariaDB.
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/bootstrap.php';
use App\Services\{BudgetAccess,BudgetConflict,BudgetExportService,BudgetNotificationService,BudgetPlanCalculator as Calc,BudgetPlanService,BudgetReminderWorker,BudgetSettingsService,BudgetValidation,MailMessage};
function checkBudget(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function failsBudget(callable $fn,string $type,string $label): void { try { $fn(); } catch (Throwable $e) { if ($e instanceof $type) return; throw new RuntimeException($label.': unexpected '.get_class($e).' '.$e->getMessage()); } throw new RuntimeException($label.': expected '.$type); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkBudget(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Wrong local runtime');
checkBudget(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkBudget(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not isolated synthetic database');
$db='weconnect_budget_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$login=static function(int $user): void { $_SESSION=['user_id'=>$user]; BudgetAccess::reset(); };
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
    $pdo->exec("INSERT INTO users(id,name,email,status) VALUES(1,'Sysadmin','sys@example.test','active'),(2,'Admin','admin@example.test','active'),(3,'Erika Bearbeiter','erika@example.test','active'),(4,'Viktor Leser','viktor@example.test','active'),(5,'Otto Ohne','otto@example.test','active'),(6,'Gesperrt','locked@example.test','locked'),(7,'Fremd Mandant','fremd@example.test','active')");
    $pdo->exec("INSERT INTO roles(id,name,code) VALUES(1,'Sysadmin','sysadmin'),(2,'Administrator','admin'),(3,'Controlling lesen','budget_reader'),(4,'Innendienst','office')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(4,3),(5,4),(3,4)');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,1,'active'),(3,1,'active'),(4,1,'active'),(5,1,'active'),(6,1,'active'),(7,2,'active')");

    checkBudget(!BudgetAccess::ready($pdo),'Budget tables must not exist before migration');
    $login(2);checkBudget(BudgetAccess::current($pdo)===null && !BudgetAccess::menuVisible(),'Without migration the module must stay hidden');

    foreach (['506_budget_planning.sql','509_budget_plan_notes.sql'] as $migrationFile) {
        $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/'.$migrationFile);
        foreach ([1,2] as $run) foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    }
    App\Core\DatabaseSchema::forget($pdo);
    checkBudget(BudgetAccess::ready($pdo),'Tables missing after migration');
    checkBudget($pdo->query("SELECT GROUP_CONCAT(code ORDER BY code) FROM permissions WHERE code LIKE 'budget.%'")->fetchColumn()==='budget.manage,budget.view','Permissions');
    checkBudget((int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'budget.%'")->fetchColumn()===2,'Only role admin gets the two permissions (idempotent)');
    checkBudget((int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id WHERE r.code='admin'")->fetchColumn()===2,'Admin role assignments');
    $settings=$pdo->query('SELECT * FROM budget_settings')->fetchAll();
    checkBudget(count($settings)===1 && (int)$settings[0]['tenant_id']===1 && (int)$settings[0]['is_enabled']===1 && $settings[0]['notify_email']==='budgeting@wenzel-logistics.com' && $settings[0]['reminder_days']==='14,7,1' && (int)$settings[0]['remind_after_deadline']===1,'Start values only for Wenzel');
    $pdo->exec("INSERT INTO role_permissions SELECT 3,id FROM permissions WHERE code='budget.view'");

    // Rechte vor Abteilungen
    $login(5);checkBudget(BudgetAccess::current($pdo)?->canOpenModule()===false && !BudgetAccess::menuVisible(),'User without permission/assignment must not see the module');
    $login(4);$a=BudgetAccess::current($pdo);checkBudget($a->canViewAll() && !$a->canManage() && BudgetAccess::menuVisible(),'Viewer');
    $login(1);$a=BudgetAccess::current($pdo);checkBudget($a->canManage() && $a->canViewAll(),'Sysadmin has full access without grant');
    $login(2);$admin=BudgetAccess::current($pdo);checkBudget($admin->canManage(),'Admin manages');

    // Einstellungen
    $settingsService=new BudgetSettingsService($pdo);
    checkBudget(BudgetSettingsService::parseDays(' 7,14; 1 1')===[14,7,1] && BudgetSettingsService::parseDays('')===[],'Day parsing');
    failsBudget(fn()=>BudgetSettingsService::parseDays('0'),DomainException::class,'day 0');
    failsBudget(fn()=>$settingsService->saveSettings($admin,['notify_email'=>'kein-mail','reminder_days'=>'x'],1),BudgetValidation::class,'invalid settings');
    failsBudget(fn()=>$settingsService->saveSettings($admin,['notify_email'=>'a@example.test','reminder_days'=>'3'],99),BudgetConflict::class,'stale settings');
    $settingsService->saveSettings($admin,['notify_email'=>'budgeting@example.test','reminder_days'=>'14, 7, 1','remind_after_deadline'=>'1'],1);
    checkBudget($settingsService->settings(1)['reminder_day_list']===[14,7,1] && $settingsService->settings(1)['notify_email']==='budgeting@example.test','Settings saved');
    failsBudget(fn()=>$settingsService->saveYear($admin,['year'=>'1999']),BudgetValidation::class,'year range');
    failsBudget(fn()=>$settingsService->saveYear($admin,['year'=>'2027','deadline'=>'2026-02-31']),BudgetValidation::class,'invalid date');
    $settingsService->saveYear($admin,['year'=>'2027','deadline'=>'2027-01-15']);
    $settingsService->saveYear($admin,['year'=>'2026','deadline'=>'']);
    $login(3);$editorNoRight=BudgetAccess::current($pdo);
    failsBudget(fn()=>$settingsService->saveYear($editorNoRight,['year'=>'2028']),DomainException::class,'settings need budget.manage');
    $login(2);$admin=BudgetAccess::current($pdo);
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'','name'=>'','cost_center'=>'']),BudgetValidation::class,'department required fields');
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'801','name'=>'X','cost_center'=>'2004','user_ids'=>['7']]),BudgetValidation::class,'foreign tenant user must be rejected');
    $d801=$settingsService->saveDepartment($admin,['number'=>'801','name'=>'Strassenverkehre Ungarn/Rumänien/Bulgarien','manager_name'=>'Ambrus Katalin','cost_center'=>'2004','is_active'=>'1','sort_order'=>'10','user_ids'=>['3','3']]);
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'803','name'=>'X','cost_center'=>'1','user_ids'=>['6']]),BudgetValidation::class,'locked user must not be assignable');
    $pdo->exec('INSERT INTO budget_department_users(department_id,user_id,created_at) VALUES('.$d801.',6,NOW())');
    $d802=$settingsService->saveDepartment($admin,['number'=>'802','name'=>'Seefracht','cost_center'=>'2005','is_active'=>'1','sort_order'=>'20','user_ids'=>[]]);
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'801','name'=>'Doppelt','cost_center'=>'1']),BudgetValidation::class,'duplicate number');
    $rev=(int)$pdo->query('SELECT revision FROM budget_departments WHERE id='.$d802)->fetchColumn();
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['id'=>$d802,'revision'=>$rev+5,'number'=>'802','name'=>'Seefracht','cost_center'=>'2005']),BudgetConflict::class,'stale department');
    checkBudget(array_column($settingsService->departments(1)[$d801]['users'],'id')==[3,6] || array_map('intval',array_column($settingsService->departments(1)[$d801]['users'],'id'))===[3,6],'Assigned users');
    $pdo->exec("INSERT INTO budget_departments(tenant_id,number,name,cost_center,created_at,updated_at) VALUES(2,'900','Fremder Bereich','9',NOW(),NOW())");
    $foreign=(int)$pdo->query("SELECT id FROM budget_departments WHERE tenant_id=2")->fetchColumn();

    // Zugriff nach Zuordnung
    $login(3);$editor=BudgetAccess::current($pdo);
    checkBudget($editor->canOpenModule() && !$editor->canViewAll() && $editor->canEditDepartment($d801) && !$editor->canEditDepartment($d802) && !$editor->canViewDepartment($d802),'Assigned editor scope');
    checkBudget(BudgetAccess::menuVisible(),'Assigned editor sees the menu');
    $login(4);$viewer=BudgetAccess::current($pdo);checkBudget($viewer->canViewDepartment($d802) && !$viewer->canEditDepartment($d802),'Viewer reads all, edits none');
    $plans=new BudgetPlanService($pdo);
    checkBudget($plans->department(1,$foreign)===null,'Foreign tenant department must not be readable');

    // Eingaben, Berechnung
    checkBudget(Calc::parseAmount('1.234,56')===1234.56 && Calc::parseAmount('-1234,5')===-1234.5 && Calc::parseAmount('12.000')===12000.0 && Calc::parseAmount('1234.56')===1234.56 && Calc::parseAmount('€ 1 200')===1200.0 && Calc::parseAmount('')===null && Calc::parseAmount('-0')===0.0,'Amount parsing');
    foreach (['1,2,3','abc','1.23.4','1,234','12.5.0'] as $bad) failsBudget(fn()=>Calc::parseAmount($bad),DomainException::class,'parse '.$bad);
    $post=['revenue_domestic:1'=>['label'=>' Kunde  A ','m'=>array_fill(1,12,'1.000')],'revenue_domestic:0'=>['m'=>[1=>'500']],'revenue_eu:2'=>['label'=>'Kunde B','m'=>[12=>'250,50']],'cost_sub_domestic:0'=>['m'=>array_fill(1,12,'600')],'cost_sub_eu:0'=>['m'=>[1=>'10','2'=>'x']]];
    [$lines,$errors]=Calc::fromPost($post);
    checkBudget(array_keys($errors)===['cost_sub_eu:0:2'] && !isset($lines['cost_cmr:0']) && $lines['revenue_domestic:1']['label']==='Kunde A','Posted lines and field errors');
    unset($post['cost_sub_eu:0']['m']['2']);[$lines,$errors]=Calc::fromPost($post);checkBudget($errors===[],'Valid post');
    $t=Calc::totals($lines);
    checkBudget($t['regions']['revenue_domestic'][1]===1500.0 && $t['regions']['revenue_domestic']['year']===12500.0 && $t['regions']['revenue_eu']['year']===250.5,'Region totals');
    checkBudget($t['revenue']['year']===12750.5 && $t['cost_total']['year']===7210.0 && $t['db1']['year']===5540.5 && $t['db1'][1]===890.0,'Revenue/cost/DB1 (Aufwendungen positiv, abgezogen)');
    checkBudget($t['margin'][1]===round((1500-610)/1500*100,1) && $t['margin']['year']===round(5540.5/12750.5*100,1) && $t['margin'][2]===round(400/1000*100,1),'Weighted margin');
    checkBudget(count(Calc::missingForClose($lines))===12+11,'Missing expense months for closing');

    // Bereichsnotizen (Editor.js, Nutzerentscheidung 18.11.2026)
    $note=static fn(string $text): string=>json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>$text]]],'version'=>'2.31.0'],JSON_THROW_ON_ERROR);
    $empty=json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'&nbsp;']]],'version'=>'2.31.0'],JSON_THROW_ON_ERROR);
    [$notes,$noteErrors]=Calc::notesFromPost(['revenue_domestic'=>$note('Großkunde <b>A</b> wächst'),'revenue_eu'=>$empty,'costs'=>"Plain\ntext",'unknown'=>'x','revenue_third'=>['array']]);
    checkBudget($noteErrors===[] && array_keys($notes)===['revenue_domestic','revenue_third','revenue_eu','costs'] && $notes['revenue_eu']==='' && $notes['revenue_third']==='' && $notes['costs']==="Plain\ntext",'Area notes parsed, empty editor content dropped, unknown areas ignored');
    checkBudget(str_contains(editorjs_html($notes['revenue_domestic']),'<b>A</b>') && !str_contains(editorjs_html($note('<script>alert(1)</script>x')),'<script'),'Area note rendering sanitised');
    [,$tooLong]=Calc::notesFromPost(['costs'=>$note(str_repeat('a',Calc::NOTE_MAX+10))]);
    checkBudget(array_keys($tooLong)===['note:costs'],'Too long note reported at field');

    // Speichern
    failsBudget(fn()=>$plans->save($editor,$d801,2030,$lines,$notes,0,false),DomainException::class,'year not created');
    failsBudget(fn()=>$plans->save($editor,$d802,2027,$lines,$notes,0,false),DomainException::class,'not assigned department');
    $r=$plans->save($editor,$d801,2027,$lines,$notes,0,false);
    checkBudget($r['changed'] && !$r['closed'] && (int)$pdo->query('SELECT revision FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn()===1,'First save');
    checkBudget((int)$pdo->query('SELECT COUNT(*) FROM budget_plan_lines WHERE plan_id='.$r['plan_id'])->fetchColumn()===5,'Only non-empty lines stored');
    $loaded=$plans->load(1,$d801,2027);
    checkBudget(Calc::fingerprint($loaded['lines'])===Calc::fingerprint($lines) && $loaded['notes']===$notes,'Reload equals saved input incl. area notes');
    checkBudget((int)$pdo->query('SELECT COUNT(*) FROM budget_plan_notes WHERE plan_id='.$r['plan_id'])->fetchColumn()===2 && (string)$pdo->query('SELECT note FROM budget_plan_lines WHERE plan_id='.$r['plan_id'].' LIMIT 1')->fetchColumn()==='','Only non-empty notes stored; row note unused');
    failsBudget(fn()=>$plans->save($editor,$d801,2027,$lines,$notes,0,false),BudgetConflict::class,'stale revision');
    $r2=$plans->save($editor,$d801,2027,$lines,$notes,1,false);checkBudget(!$r2['changed'],'Unchanged save');
    checkBudget((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='budget.plan.saved'")->fetchColumn()===1,'Audit only on change');
    $changedNotes=$notes;$changedNotes['revenue_eu']=$note('Neuer Hinweis EU');
    $rn=$plans->save($editor,$d801,2027,$lines,$changedNotes,1,false);
    checkBudget($rn['changed'] && (int)$pdo->query('SELECT revision FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn()===2 && $plans->load(1,$d801,2027)['notes']['revenue_eu']===$changedNotes['revenue_eu'],'Notes-only change saved with new revision');
    $notes=$changedNotes;
    checkBudget((int)$pdo->query("SELECT COUNT(*) FROM budget_plan_lines WHERE plan_id=".$r['plan_id'])->fetchColumn()===5,'Lines untouched on notes-only change');
    $r3=$plans->save($editor,$d801,2027,$lines,$notes,2,true);
    checkBudget(!$r3['closed'] && count($r3['missing'])===23 && (string)$pdo->query('SELECT status FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn()==='open','Incomplete close keeps the plan open');
    foreach (['cost_sub_third','cost_sub_eu'] as $code) for ($m=1;$m<=12;$m++) $lines[$code.':0']['months'][$m]??=0.0;
    $rev=(int)$pdo->query('SELECT revision FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn();
    $locked=new BudgetAccess($pdo,1,6);
    failsBudget(fn()=>$plans->save($locked,$d801,2027,$lines,$notes,$rev,true),DomainException::class,'locked account must not write');
    $r4=$plans->save($editor,$d801,2027,$lines,$notes,$rev,true);
    checkBudget($r4['closed'] && (string)$pdo->query('SELECT status FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn()==='closed','Close');
    $rev=(int)$pdo->query('SELECT revision FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn();
    failsBudget(fn()=>$plans->save($editor,$d801,2027,$lines,$notes,$rev,false),DomainException::class,'closed plan is read-only');
    $login(1);$sys=BudgetAccess::current($pdo);
    failsBudget(fn()=>$plans->save($sys,$d801,2027,$lines,$notes,$rev,false),DomainException::class,'closed plan is read-only for sysadmin too');
    failsBudget(fn()=>$plans->reopen($editor,$d801,2027,$rev,''),DomainException::class,'editor cannot reopen');
    failsBudget(fn()=>$plans->reopen($sys,$d801,2027,$rev+1,''),BudgetConflict::class,'stale reopen');
    $plans->reopen($sys,$d801,2027,$rev,'Korrektur Drittland');
    checkBudget((string)$pdo->query('SELECT status FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn()==='open','Reopen');
    checkBudget(array_column($plans->events($r['plan_id']),'action')===['reopened','closed'] && $plans->events($r['plan_id'])[0]['reason']==='Korrektur Drittland','Event log');

    // Konto-/Rollenentzug: Bearbeiter verliert Zuordnung
    $pdo->exec('DELETE FROM budget_department_users WHERE user_id=3');
    $rev=(int)$pdo->query('SELECT revision FROM budget_plans WHERE id='.$r['plan_id'])->fetchColumn();
    failsBudget(fn()=>$plans->save($editor,$d801,2027,$lines,$notes,$rev,false),DomainException::class,'revoked assignment rechecked in transaction');
    $pdo->exec('INSERT INTO budget_department_users(department_id,user_id,created_at) VALUES('.$d801.',3,NOW())');

    // Gesamtsicht (ohne Vorjahresvergleich, Nutzerentscheidung 18.11.2026; ein Plan 2026 darf 2027 nicht beeinflussen)
    $prevLines=Calc::emptyLines();$prevLines['revenue_domestic:0']['months'][1]=1000.0;$prevLines['cost_sub_domestic:0']['months'][1]=900.0;
    $login(2);$admin=BudgetAccess::current($pdo);
    $plans->save($admin,$d801,2026,$prevLines,Calc::emptyNotes(),0,false);
    $l802=Calc::emptyLines();$l802['revenue_third:0']['months'][3]=200.0;$l802['cost_sub_third:0']['months'][3]=50.0;
    $plans->save($admin,$d802,2027,$l802,Calc::emptyNotes(),0,false);
    $o=$plans->overview(1,2027);
    checkBudget(array_keys($o['departments'])===[$d801,$d802],'Overview order and tenant scope');
    checkBudget($o['totals']['revenue']['year']===12950.5 && $o['totals']['db1']['year']===round(5540.5+150,2) && !array_key_exists('previous',$o),'Overall view without previous year');
    checkBudget(!array_key_exists('previous',$o['departments'][$d801]) && !array_key_exists('previous',$plans->load(1,$d801,2027)),'No previous-year data loaded');
    $own=$plans->overview(1,2027,[$d801]);checkBudget(array_keys($own['departments'])===[$d801],'Restricted overview');
    checkBudget($plans->overview(1,2027,[])['departments']===[],'Empty assignment overview');

    // Export
    $rows=BudgetExportService::rows('2004',$o['departments'][$d801]['totals']);
    checkBudget(count($rows)===6 && $rows[0][0]===2004 && $rows[0][1]===4000 && $rows[0][2]===1001 && $rows[0][3]==='Umsatzerlöse Inland' && $rows[0][4]===1500.0,'Export revenue row positive (25.11.2026)');
    checkBudget($rows[1][1]===4050 && $rows[2][1]===4200 && $rows[3][1]===5000 && $rows[3][4]===-600.0 && $rows[5][1]===5001 && !in_array(5014,array_column($rows,1),true),'Export accounts and cost sign');
    checkBudget(BudgetExportService::rows('A-1',null)[0][0]==='A-1' && BudgetExportService::rows('A-1',null)[0][4]===0.0,'Export without plan');
    // Ergebnistabelle: Aufwendungen negativ und rot (Nutzerentscheidung 25.11.2026)
    $html=App\Views\BudgetRenderer::resultTable('Test',$o['departments'][$d801]['totals']);
    checkBudget(preg_match('~data-budget-total="cost:cost_sub_domestic" data-budget-negative>.*?<td class="wc-budget-num wc-budget-negative"[^>]*data-month="1">-600</td>~s',$html)===1 && preg_match('~data-budget-total="cost_total"[^>]*data-budget-negative~',$html)===1 && preg_match('~data-budget-total="revenue">.*?data-month="1">1.500</td>~s',$html)===1,'Result table: costs negative and red, revenue positive');
    checkBudget(str_contains(App\Views\BudgetRenderer::costCell(['cost_total'=>['year'=>7200.0]]),'wc-budget-negative" data-label="Aufwendungen">-7.200<') && str_contains(App\Views\BudgetRenderer::costCell(null),'>–<'),'List cell costs negative and red');
    $file=BudgetExportService::xlsx('Importdatei',$rows);
    $zip=new ZipArchive();checkBudget($zip->open($file)===true,'xlsx opens');
    $sheet=(string)$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();@unlink($file);
    checkBudget(str_contains($sheet,'<row r="1"><c r="A1" t="inlineStr" s="1"><is><t xml:space="preserve">Kostenstelle</t>') && str_contains($sheet,'<c r="A2"><v>2004</v></c>') && str_contains($sheet,'<c r="E2" s="2"><v>1500.00</v></c>') && substr_count($sheet,'<row ')===7,'xlsx layout like template sheet Importdatei');

    // Verständigungen
    $sent=[];$deliver=function(int $tenant,MailMessage $m) use (&$sent): bool { $sent[]=[$tenant,$m]; return true; };
    $mail=new BudgetNotificationService($pdo,$deliver);
    checkBudget($mail->closed(1,$d801,2027,3)==='sent' && $sent[0][1]->to==='budgeting@example.test' && str_contains($sent[0][1]->body,'https://weconnect.example.test/system/controlling/budget/department?id='.$d801.'&year=2027') && str_contains($sent[0][1]->subject,'801 – Strassenverkehre'),'Close notification');
    checkBudget($mail->reopened(1,$d801,2027,1,'Grund')==='sent' && $sent[1][1]->to==='erika@example.test' && str_contains($sent[1][1]->body,'Begründung: Grund'),'Reopen notification only to active assigned users');
    checkBudget($mail->reopened(1,$d802,2027,1,'')==='skipped','No assigned users → no reopen mail');
    $failing=new BudgetNotificationService($pdo,fn()=>throw new RuntimeException('down'));
    checkBudget($failing->closed(1,$d801,2027,3)==='failed','Mail failure is reported, not thrown');

    // Erinnerungen
    $sent=[];$worker=new BudgetReminderWorker($pdo,$mail);
    $preview=$worker->run(new DateTimeImmutable('2027-01-01'),true);
    checkBudget(count($preview['items'])===2 && $preview['items'][0]['cycle']==='before-14' && $sent===[] && (int)$pdo->query('SELECT COUNT(*) FROM budget_reminder_deliveries')->fetchColumn()===0,'Preview sends nothing');
    checkBudget($preview['items'][0]['to']==='erika@example.test' && $preview['items'][0]['cc']==='budgeting@example.test' && $preview['items'][1]['to']==='budgeting@example.test' && $preview['items'][1]['cc']==='','Recipients incl. fallback without editors');
    $run=$worker->run(new DateTimeImmutable('2027-01-01'),false);
    checkBudget($run['sent']===2 && count($sent)===2 && str_contains($sent[0][1]->body,'in 14 Tagen (15.01.2027)'),'Reminder sent');
    $again=$worker->run(new DateTimeImmutable('2027-01-01'),false);checkBudget($again['sent']===0 && $again['skipped']===2 && count($sent)===2,'Reminder only once per cycle');
    checkBudget($worker->run(new DateTimeImmutable('2027-01-02'),true)['items']===[],'No reminder on days not configured');
    $rev=(int)$pdo->query("SELECT revision FROM budget_plans WHERE department_id=$d801 AND year=2027")->fetchColumn();
    $login(3);$editor=BudgetAccess::current($pdo);$plans->save($editor,$d801,2027,$lines,$notes,$rev,true);
    $after=$worker->run(new DateTimeImmutable('2027-01-16'),true);
    checkBudget(count($after['items'])===1 && $after['items'][0]['department']===$d802 && $after['items'][0]['cycle']==='after-2027-01-16','Closed departments are not reminded; daily after deadline');
    $pdo->exec("UPDATE budget_settings SET remind_after_deadline=0 WHERE tenant_id=1");
    checkBudget($worker->run(new DateTimeImmutable('2027-01-16'),true)['items']===[],'No reminders after deadline when disabled');
    $pdo->exec("UPDATE budget_settings SET is_enabled=0 WHERE tenant_id=1");
    $login(2);checkBudget(BudgetAccess::current($pdo)===null && !BudgetAccess::menuVisible(),'Tenant switch off hides module');
    failsBudget(fn()=>$plans->save($admin,$d802,2027,$l802,Calc::emptyNotes(),1,false),DomainException::class,'Tenant switch rechecked in transaction');
    echo "Budget planning: migration, rights, entry, closing, reopening, overview, export, notifications and reminders passed.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
