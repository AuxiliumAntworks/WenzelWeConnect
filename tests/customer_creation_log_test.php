<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
function page_start(string $title, string $subtitle=''): void { echo '<h1>'.e($title).'</h1>'; }
function page_end(): void {}
function require_login(): void {}
function current_user_is_superadmin(): bool { return false; }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, entity_id TEXT, user_id INTEGER, event_type TEXT, entity_type TEXT, created_at TEXT, new_data TEXT)');
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, main_customer_number TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec("INSERT INTO customers VALUES (1, 'Neuer Name', 'K1')");
$pdo->exec("INSERT INTO users VALUES (7, 'Jörg <Admin>')");
$insert=$pdo->prepare('INSERT INTO audit_logs VALUES (?, ?, ?, ?, ?, ?, ?)');
for ($i=1; $i<=51; $i++) { $insert->execute([$i,'1',7,'customer.created','customer','2026-09-08 10:00:00',null]); }
$insert->execute([52,'999',88,'customer.created','customer','2026-09-08 11:00:00',json_encode(['name'=>'Müller <Alt>', 'main_customer_number'=>'K999'])]);
$insert->execute([53,'1',7,'customer.updated','customer','2026-09-08 12:00:00',null]);
$insert->execute([54,'1',7,'customer.created','offer','2026-09-08 12:00:00',null]);
$service = new App\Services\CustomerCreationLogService();
$data=$service->pageData($pdo,0);
mailSame(52,$data['total'],'Only customer creation events belong in the log.');
mailSame(50,count($data['rows']),'Page size must be bounded.');
mailSame(52,(int)$data['rows'][0]['id'],'Newest event first.');
mailSame(51,(int)$data['rows'][1]['id'],'Same timestamps must have stable ID ordering.');
mailSame('Müller <Alt>',$data['rows'][0]['customer_name'],'Deleted customer must retain snapshot name.');
mailSame('Benutzer #88',$data['rows'][0]['creator_name'],'Deleted actor must retain identity reference.');
mailSame('Neuer Name',$data['rows'][1]['customer_name'],'Legacy events fall back to available customer data.');
$last=$service->pageData($pdo,999);
mailSame(2,$last['page'],'Excessive page is clamped.');
mailSame([2,1],array_map('intval',array_column($last['rows'],'id')),'Pagination must not skip older entries.');
$html=(new App\Views\ViewRenderer())->render('customers/creation-log',$data);
foreach (['Müller &lt;Alt&gt;', 'Jörg &lt;Admin&gt;', 'Kunde nicht mehr vorhanden', '/system/customers/show?id=1', 'creation-log?page=2'] as $text) { mailCheck(str_contains($html,$text),'Missing escaped log content: '.$text); }
$pdo->exec('DELETE FROM audit_logs');
$empty=$service->pageData($pdo,1);
mailSame(0,$empty['total'],'Empty log count.');
mailCheck(str_contains((new App\Views\ViewRenderer())->render('customers/creation-log',$empty),'Keine Kundenneuanlagen protokolliert.'),'Empty state missing.');
$response=(new App\Http\Controller\CustomerCreationLogController())->index();
mailSame(403,http_response_code(),'Direct controller access must reject non-superadmins before opening the database.');
mailCheck(str_contains($response,'ausschließlich für Superadmins'),'Access denial missing.');
$routes=file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
mailCheck(str_contains($routes,"\$router->get('/system/customers/creation-log', [\\App\\Http\\Controller\\CustomerCreationLogController::class, 'index'], Router::SUPERADMIN);"),'Route must require superadmin.');
echo "customer creation log test passed\n";
