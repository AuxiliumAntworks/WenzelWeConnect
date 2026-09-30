<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\LeadStatisticsService;

function statisticsAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='0';
$pdo=new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT); INSERT INTO customers VALUES(1,"Musterfirma","K001")');
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,first_name TEXT,last_name TEXT,status TEXT)');
$pdo->exec("INSERT INTO users VALUES(1,'Same name','Anna','Muster','active'),(2,'Same name','Anna','Muster','disabled')");
$pdo->exec('CREATE TABLE leads(id INTEGER PRIMARY KEY, customer_id INTEGER, responsible_user_id INTEGER, lead_type_code TEXT, source TEXT, start_at TEXT, created_at TEXT, deleted_at TEXT, status_code TEXT)');
$insert=$pdo->prepare('INSERT INTO leads VALUES(?,?,?,?,?,?,?,?,?)');
foreach ([
    [1,1,1,'phone','manual','2026-09-01 00:00:00','2026-08-01',null,'completed'],
    [2,1,1,'mail','offer_mail','2026-09-30 23:59:59','2026-08-01',null,'completed'],
    [3,1,2,'mail','manual',null,'2026-09-30 23:59:59',null,'open'],
    [4,1,null,'appointment','manual','2026-09-15 12:00:00','2026-08-01',null,'cancelled'],
    [5,1,1,'phone','manual','2026-10-01 00:00:00','2026-09-01',null,'open'],
    [6,1,1,'phone','manual','2026-08-31 23:59:59','2026-09-01',null,'open'],
    [7,1,1,'phone','manual',null,'2026-09-15','2026-09-20','open'],
    [8,1,99,'custom_type','manual',null,'2026-09-20',null,'open'],
] as $row) $insert->execute($row);
for ($id=20;$id<130;$id++) $insert->execute([$id,1,1,'phone','manual',null,'2026-09-10',null,'open']);
$service=new LeadStatisticsService($pdo);
$query=['from'=>'2026-09-01','to'=>'2026-09-30'];
$report=$service->report($query);
statisticsAssert($report['total']===115,'Inclusive date bounds, fallback, status or pagination');
statisticsAssert($report['types']['phone']===111 && $report['types']['mail']===1 && $report['types']['offer_sent']===1,'Type/source classification');
$people=array_column($report['employees'],null,'id');
statisticsAssert(count($people)===4 && $people[1]['total']===112 && $people[2]['total']===1,'Employee identity / inactive employees');
statisticsAssert($people[1]['types']['phone']===111 && $people[2]['types']['mail']===1,'Per-employee type counts');
statisticsAssert($people[0]['name']==='Nicht zugewiesen' && $people[99]['name']==='Mitarbeiter #99','Missing employee labels');
statisticsAssert(array_sum($report['types'])===$report['total'] && array_sum(array_column($people,'total'))===$report['total'],'Totals disagree');
statisticsAssert($service->report(['from'=>'2026-09-30','to'=>'2026-09-30'])['total']===2,'Entire last day');
statisticsAssert($service->report(['from'=>'2025-01-01','to'=>'2025-01-31'])['total']===0,'Empty period');
foreach ([['from'=>'2026-02-30'],['to'=>''],['from'=>[]],['to'=>'2026-09-30\' OR 1=1'],['from'=>"2026-09-01\0"],['from'=>'2026-10-01','to'=>'2026-09-01']] as $invalid) {
    try { $service->report($invalid+$query); throw new RuntimeException('Invalid period accepted'); } catch (InvalidArgumentException) {}
}
$default=LeadStatisticsService::period([],new DateTimeImmutable('2026-09-30 12:00:00',new DateTimeZone('Europe/Vienna')));
statisticsAssert($default['from']==='2026-09-01' && $default['to']==='2026-09-30','Current month default');
statisticsAssert(LeadStatisticsService::period(['from'=>'2024-02-29','to'=>'2024-02-29'])['end']==='2024-03-01 00:00:00','Leap day');
$pdo->exec('INSERT INTO customers VALUES(2,"Musterfirma","K002"); UPDATE leads SET customer_id=2 WHERE id=20');
$companies=$service->companies($query+['employee'=>'1','type'=>'phone']);
statisticsAssert($companies['total']===111 && $companies['company_count']===2,'Company grouping / counts');
statisticsAssert(array_column($companies['rows'],'customer_id')===[1,2] && array_column($companies['rows'],'lead_count')===[110,1],'Same-name companies merged or wrong counts');
statisticsAssert($companies['employee_label']==='Muster, Anna','Employee label');
statisticsAssert($service->companies($query+['employee'=>'1','type'=>'mail'])['total']===0,'Offer mail counted as normal mail');
statisticsAssert($service->companies($query+['employee'=>'1','type'=>'mail'])['employee_label']==='Muster, Anna','Empty cell lost permitted employee label');
statisticsAssert($service->companies($query+['employee'=>'1','type'=>'offer_sent'])['total']===1,'Offer source mismatch');
statisticsAssert($service->companies($query+['employee'=>'0','type'=>'appointment'])['total']===1,'Unassigned employee lost');
statisticsAssert($service->companies($query+['employee'=>'2'])['total']===1,'Inactive user omitted');
statisticsAssert($service->companies($query+['employee'=>'99','type'=>'custom_type'])['total']===1,'Historical type/user omitted');
statisticsAssert($service->companies($query)['total']===$report['total'],'Grand total does not match drilldown');
statisticsAssert($service->companies(['from'=>'2026-09-30','to'=>'2026-09-30'])['total']===2,'Drilldown end day');
statisticsAssert($service->companies($query+['type'=>"phone' OR 1=1 --"])['total']===0,'Type is not bound');
foreach ([['employee'=>[]],['employee'=>'-1'],['employee'=>'1x'],['employee'=>'999999999999999999999999999999999999'],['type'=>[]],['type'=>''],['type'=>str_repeat('x',121)]] as $invalid) {
    try { $service->companies($invalid+$query); throw new RuntimeException('Invalid drilldown accepted'); } catch (InvalidArgumentException) {}
}
$_ENV['TENANT_OFFER_READS']='1';
try { $service->report($query); throw new RuntimeException('Tenant context bypass'); } catch (DomainException) {}
try { $service->companies($query); throw new RuntimeException('Drilldown tenant context bypass'); } catch (DomainException) {}
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
statisticsAssert($routes['GET']['/system/leads/statistics']['access']==='customers.view','Route permission');
statisticsAssert($routes['GET']['/system/leads/statistics/companies']['access']==='customers.view','Company route permission');
statisticsAssert(!isset($routes['POST']['/system/leads/statistics']),'Report must be read-only');
echo "Lead statistics: date validation/bounds, full aggregation, source types, employee identity, empty state and route permission passed.\n";
