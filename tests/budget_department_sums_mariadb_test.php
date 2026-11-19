<?php
declare(strict_types=1);
// Nutzerauftrag 18.11.2026: Summen-Abteilungen mit Sub-Abteilungen (Migration 514). Läuft gegen die isolierte lokale MariaDB.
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
$db='weconnect_budget_sums_test_'.bin2hex(random_bytes(6));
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


    foreach (['506_budget_planning.sql','509_budget_plan_notes.sql'] as $migrationFile) {
        foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$migrationFile)) as $sql) $pdo->exec($sql);
    }
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("INSERT INTO role_permissions SELECT 3,id FROM permissions WHERE code='budget.view'");
    $settingsService=new BudgetSettingsService($pdo);$plans=new BudgetPlanService($pdo);
    $login(2);$admin=BudgetAccess::current($pdo);
    $settingsService->saveYear($admin,['year'=>'2027','deadline'=>'2027-01-15']);
    $old=$settingsService->saveDepartment($admin,['number'=>'900','name'=>'Vor Migration','cost_center'=>'9','is_active'=>'1','kind'=>'sum']);

    // Ohne Migration 514: bisheriges Verhalten, Art/Zuordnung werden ignoriert
    checkBudget(!BudgetAccess::sumsReady($pdo),'sumsReady before 514');
    $ov=$plans->overview(1,2027,null);
    checkBudget(count($ov['departments'])===1 && $ov['departments'][$old]['kind']==='entry' && $ov['sums']===[],'Overview without migration');

    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/514_budget_department_sums.sql');
    foreach ([1,2] as $run) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql); }
    App\Core\DatabaseSchema::forget($pdo);
    checkBudget(BudgetAccess::sumsReady($pdo),'Columns after 514 (twice)');
    checkBudget($pdo->query("SELECT kind FROM budget_departments WHERE id=$old")->fetchColumn()==='entry' && $pdo->query("SELECT parent_id FROM budget_departments WHERE id=$old")->fetchColumn()===null,'Existing department stays entry');
    failsBudget(fn()=>$pdo->exec("UPDATE budget_departments SET kind='x' WHERE id=$old"),PDOException::class,'kind check constraint');
    $pdo->exec("DELETE FROM budget_departments WHERE id=$old");

    // Einstellungen
    $login(2);$admin=BudgetAccess::current($pdo);
    $sum=$settingsService->saveDepartment($admin,['number'=>'2000','name'=>'Lager gesamt','manager_name'=>'Pink','cost_center'=>'','kind'=>'sum','parent_id'=>'5','is_active'=>'1','sort_order'=>'5','user_ids'=>['5']]);
    checkBudget($pdo->query("SELECT CONCAT(kind,'|',COALESCE(parent_id,'-'),'|',cost_center) FROM budget_departments WHERE id=$sum")->fetchColumn()==='sum|-|','Sum without KST and without parent');
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'1','name'=>'X','cost_center'=>'','kind'=>'entry']),BudgetValidation::class,'Entry still needs KST');
    $a=$settingsService->saveDepartment($admin,['number'=>'1014','name'=>'Lager A','cost_center'=>'1014','kind'=>'entry','parent_id'=>(string)$sum,'is_active'=>'1','sort_order'=>'10','user_ids'=>['3']]);
    $b=$settingsService->saveDepartment($admin,['number'=>'1015','name'=>'Lager B','cost_center'=>'1015','kind'=>'entry','parent_id'=>(string)$sum,'is_active'=>'1','sort_order'=>'10']);
    $c=$settingsService->saveDepartment($admin,['number'=>'1000','name'=>'Wien West','cost_center'=>'1000','kind'=>'entry','is_active'=>'1','sort_order'=>'1']);
    $z=$settingsService->saveDepartment($admin,['number'=>'1999','name'=>'Ohne Sortierung','cost_center'=>'1999','kind'=>'entry','is_active'=>'1','sort_order'=>'100']);
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'1','name'=>'X','cost_center'=>'1','kind'=>'entry','parent_id'=>(string)$c]),BudgetValidation::class,'Parent must be a sum');
    $pdo->exec("INSERT INTO budget_departments(tenant_id,number,name,cost_center,kind,created_at,updated_at) VALUES(2,'F','Fremd','',  'sum',NOW(),NOW())");$foreign=(int)$pdo->lastInsertId();
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['number'=>'1','name'=>'X','cost_center'=>'1','kind'=>'entry','parent_id'=>(string)$foreign]),BudgetValidation::class,'Parent of another tenant');
    $rev=fn(int $id): string=>(string)$pdo->query("SELECT revision FROM budget_departments WHERE id=$id")->fetchColumn();
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['id'=>(string)$a,'revision'=>$rev($a),'number'=>'1014','name'=>'Lager A','cost_center'=>'1014','kind'=>'entry','parent_id'=>(string)$a]),BudgetValidation::class,'Self parent rejected');

    // Erfassen: Subs speichern, Summe nicht
    $lines=function(float $dom,float $eu,float $cost): array { $l=Calc::emptyLines(); $l['revenue_domestic:0']['months'][1]=$dom; $l['revenue_eu:1']['label']='Kunde'; $l['revenue_eu:1']['months'][2]=$eu; foreach (['cost_sub_domestic','cost_sub_third','cost_sub_eu'] as $code) for ($m=1;$m<=12;$m++) $l[$code.':0']['months'][$m]=0.0; $l['cost_sub_domestic:0']['months'][1]=$cost; return $l; };
    $plans->save($admin,$a,2027,$lines(1000,500,600),Calc::emptyNotes(),0,false);
    $plans->save($admin,$b,2027,$lines(2000,0,1500),Calc::emptyNotes(),0,false);
    $plans->save($admin,$c,2027,$lines(300,0,100),Calc::emptyNotes(),0,false);
    failsBudget(fn()=>$plans->save($admin,$sum,2027,$lines(1,0,0),Calc::emptyNotes(),0,false),DomainException::class,'No entry for a sum department');
    checkBudget((int)$pdo->query("SELECT COUNT(*) FROM budget_plans WHERE department_id=$sum")->fetchColumn()===0,'No plan for the sum');

    // Übersicht
    $ov=$plans->overview(1,2027,null);
    checkBudget(array_keys($ov['departments'])===[$c,$sum,$a,$b,$z],'Order: sum at its sort position, subs directly below');
    checkBudget($ov['departments'][$a]['depth']===1 && $ov['departments'][$b]['depth']===1 && $ov['departments'][$sum]['depth']===0 && $ov['departments'][$c]['depth']===0,'Depth');
    $s=$ov['departments'][$sum];
    checkBudget($s['sub_total']===2 && $s['sub_closed']===0 && $s['plan']===null,'Sum status counters');
    checkBudget($s['totals']['revenue']['year']==3500.0 && $s['totals']['cost_total']['year']==2100.0 && $s['totals']['db1']['year']==1400.0 && $s['totals']['regions']['revenue_eu'][2]==500.0,'Sum totals = A + B');
    checkBudget($ov['totals']['revenue']['year']==3800.0 && $ov['totals']['db1']['year']==1600.0,'Overall totals count subs once');
    checkBudget(array_keys($ov['sums'])===[$sum],'Sums for the overall view');
    $plans->save($admin,$a,2027,$lines(1000,500,600),Calc::emptyNotes(),1,true);
    $ov=$plans->overview(1,2027,null);checkBudget($ov['departments'][$sum]['sub_closed']===1,'Closed sub counted');
    $ls=$plans->loadSum(1,$sum,2027);
    checkBudget(array_keys($ls['children'])===[$a,$b] && $ls['closed']===1 && $ls['totals']['db1']['year']==1400.0 && $ls['children'][$b]['totals']['regions']['revenue_domestic']['year']==2000.0,'Sum page data');

    // Rechte: Bearbeiter der Summe (Otto, 5) sieht Summe + Subs lesend; Bearbeiterin von A (Erika, 3) sieht nur A
    $login(5);$otto=BudgetAccess::current($pdo);
    checkBudget($otto->canOpenModule() && !$otto->canViewAll(),'Sum editor opens module');
    $vis=$otto->visibleDepartments();sort($vis);$exp=[$sum,$a,$b];sort($exp);
    checkBudget($vis===$exp,'Visible: sum and its active subs');
    checkBudget($otto->canViewDepartment($a) && !$otto->canViewDepartment($c) && !$otto->canEditDepartment($a),'Subs read-only, others hidden');
    failsBudget(fn()=>$plans->save($otto,$b,2027,$lines(1,0,0),Calc::emptyNotes(),1,false),DomainException::class,'Sum editor cannot write sub');
    $ov=$plans->overview(1,2027,$otto->visibleDepartments());
    checkBudget(array_keys($ov['departments'])===[$sum,$a,$b] && $ov['departments'][$a]['depth']===1,'Restricted overview nested');
    $login(3);$erika=BudgetAccess::current($pdo);
    $ov=$plans->overview(1,2027,$erika->visibleDepartments());
    checkBudget(array_keys($ov['departments'])===[$a] && $ov['departments'][$a]['depth']===0 && !$erika->canViewDepartment($sum),'Sub editor sees only her department, no sum');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=5");
    failsBudget(fn()=>$settingsService->saveYear($otto,['year'=>'2028']),DomainException::class,'Locked user cannot write settings');
    $pdo->exec("UPDATE users SET status='active' WHERE id=5");
    $login(1);$sys=BudgetAccess::current($pdo);checkBudget($sys->canViewDepartment($sum) && $sys->canViewDepartment($b),'Sysadmin sees all without assignment');

    // Inaktive Sub zählt nicht; inaktive Summe → Subs oben
    $pdo->exec("UPDATE budget_departments SET is_active=0 WHERE id=$b");
    $ov=$plans->overview(1,2027,null);checkBudget($ov['departments'][$sum]['sub_total']===1 && $ov['departments'][$sum]['totals']['revenue']['year']==1500.0 && !isset($ov['departments'][$b]),'Inactive sub excluded');
    $login(5);$otto=BudgetAccess::current($pdo);checkBudget(!in_array($b,$otto->visibleDepartments(),true),'Inactive sub not visible');
    $pdo->exec("UPDATE budget_departments SET is_active=1 WHERE id=$b");
    $pdo->exec("UPDATE budget_departments SET is_active=0 WHERE id=$sum");
    $ov=$plans->overview(1,2027,null);checkBudget(array_keys($ov['departments'])===[$c,$a,$b,$z] && $ov['departments'][$a]['depth']===0 && $ov['sums']===[],'Inactive sum: subs top level');
    $login(5);$otto=BudgetAccess::current($pdo);checkBudget($otto->visibleDepartments()===[] && !$otto->canOpenModule(),'Inactive sum grants nothing');
    $pdo->exec("UPDATE budget_departments SET is_active=1 WHERE id=$sum");

    // Artwechsel geschützt
    $login(2);$admin=BudgetAccess::current($pdo);
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['id'=>(string)$c,'revision'=>$rev($c),'number'=>'1000','name'=>'Wien West','cost_center'=>'1000','kind'=>'sum','is_active'=>'1']),BudgetValidation::class,'Entry with plan cannot become a sum');
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['id'=>(string)$sum,'revision'=>$rev($sum),'number'=>'2000','name'=>'Lager gesamt','cost_center'=>'','kind'=>'entry','is_active'=>'1']),BudgetValidation::class,'Sum with subs cannot become entry (and needs KST)');
    failsBudget(fn()=>$settingsService->saveDepartment($admin,['id'=>(string)$sum,'revision'=>$rev($sum),'number'=>'2000','name'=>'Lager gesamt','cost_center'=>'2000','kind'=>'entry','is_active'=>'1']),BudgetValidation::class,'Sum with subs cannot become entry');
    $settingsService->saveDepartment($admin,['id'=>(string)$z,'revision'=>$rev($z),'number'=>'1999','name'=>'Ohne Sortierung','cost_center'=>'1999','kind'=>'sum','is_active'=>'1','sort_order'=>'100']);
    checkBudget($pdo->query("SELECT kind FROM budget_departments WHERE id=$z")->fetchColumn()==='sum','Entry without plan may become a sum');
    $settingsService->saveDepartment($admin,['id'=>(string)$b,'revision'=>$rev($b),'number'=>'1015','name'=>'Lager B','cost_center'=>'1015','kind'=>'entry','parent_id'=>(string)$z,'is_active'=>'1','sort_order'=>'10']);
    checkBudget((int)$pdo->query("SELECT parent_id FROM budget_departments WHERE id=$b")->fetchColumn()===$z,'Sub moved to other sum');
    $settingsService->saveDepartment($admin,['id'=>(string)$b,'revision'=>$rev($b),'number'=>'1015','name'=>'Lager B','cost_center'=>'1015','kind'=>'entry','parent_id'=>'0','is_active'=>'1','sort_order'=>'10']);
    $settingsService->saveDepartment($admin,['id'=>(string)$z,'revision'=>$rev($z),'number'=>'1999','name'=>'Ohne Sortierung','cost_center'=>'1999','kind'=>'entry','is_active'=>'1','sort_order'=>'100']);
    checkBudget($pdo->query("SELECT kind FROM budget_departments WHERE id=$z")->fetchColumn()==='entry' && $pdo->query("SELECT parent_id FROM budget_departments WHERE id=$b")->fetchColumn()===null,'Sum without subs may become entry again; assignment removed');
    checkBudget(str_contains((string)$pdo->query("SELECT new_data FROM audit_logs WHERE event_type='budget.department.updated' ORDER BY id DESC LIMIT 1")->fetchColumn(),'"kind":"entry"'),'Audit contains kind');

    // Erinnerungen: keine an Summen
    $pdo->exec("UPDATE budget_settings SET notify_email='budgeting@example.test' WHERE tenant_id=1");
    $worker=new BudgetReminderWorker($pdo,new BudgetNotificationService($pdo,fn()=>true));
    $items=$worker->run(new DateTimeImmutable('2027-01-01'),true)['items'];
    $ids=array_map(static fn($i)=>(int)$i['department'],$items);
    checkBudget(!in_array($sum,$ids,true) && in_array($b,$ids,true) && !in_array($a,$ids,true),'Reminders only for open entry departments');
    echo "Budget sums: migration 514, settings, entry block, overview order and totals, sum page, rights, inactive handling, kind changes and reminders passed.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
