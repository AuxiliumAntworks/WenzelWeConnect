<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Nutzerentscheidung): the start page counts and lists only offers of the working tenant, including the
// offer count per customer in "Meine Kunden". Without a working tenant the previous behaviour applies. Synthetic SQLite data.
require dirname(__DIR__).'/app/bootstrap.php';

$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT,city TEXT,email TEXT,phone TEXT,status TEXT,responsible_user_id INTEGER,created_by INTEGER,created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER,customer_id INTEGER,created_by INTEGER,status TEXT,gross_total REAL,offer_number TEXT,title TEXT,created_at TEXT,updated_at TEXT)");
$pdo->exec("INSERT INTO customers(id,name,status) VALUES(1,'Gemeinsam GmbH','active'),(2,'Nur Fremd AG','active')");
// User 21 created two Wenzel offers and one Global Mind offer for the shared customer, plus one Global Mind offer for customer 2.
$pdo->exec("INSERT INTO offers VALUES
    (1,1,1,21,'draft',100,'W-1','Wenzel A','2026-11-01','2026-11-01'),
    (2,1,1,21,'sent',200,'W-2','Wenzel B','2026-11-02','2026-11-02'),
    (3,2,1,21,'sent',400,'G-1','Global Mind A','2026-11-03','2026-11-03'),
    (4,2,2,21,'accepted',800,'G-2','Global Mind B','2026-11-04','2026-11-04')");
$context = static function (?int $tenant): void {
    $class = new ReflectionClass(App\Tenancy\TenantRequestContext::class);
    $class->setStaticPropertyValue('memo', $tenant === null ? null : ['tenant'=>$tenant,'name'=>'T'.$tenant,'legacy_owner'=>$tenant===1,'areas'=>[]]);
    $class->setStaticPropertyValue('resolved', true);
};
$user = ['id'=>21];
$service = new App\Services\DashboardService();

$context(1);
$wenzel = $service->load($pdo, $user);
$assert($wenzel['stats']['my_offers'] === 2 && $wenzel['stats']['sent_offers'] === 1 && $wenzel['stats']['accepted_offers'] === 0, 'Wenzel counts only its own offers: '.json_encode($wenzel['stats']));
$assert((float)$wenzel['stats']['my_gross_total'] === 300.0, 'Wenzel gross total only own offers');
$assert(array_column($wenzel['offers'], 'id') === [2, 1], 'Recent offers only of the working tenant: '.json_encode(array_column($wenzel['offers'], 'id')));
$assert($wenzel['stats']['my_customers'] === 1 && array_column($wenzel['customers'], 'id') === [1], 'Customers only via own offers: '.json_encode(array_column($wenzel['customers'], 'id')));
$assert((int)$wenzel['customers'][0]['offer_count'] === 2, 'Offer count per customer only own offers: '.$wenzel['customers'][0]['offer_count']);

$context(2);
$global = $service->load($pdo, $user);
$assert($global['stats']['my_offers'] === 2 && array_column($global['offers'], 'id') === [4, 3], 'Further tenant sees only its offers');

$context(null);
$all = $service->load($pdo, $user);
$assert($all['stats']['my_offers'] === 4, 'Without working tenant unchanged');

echo "dashboard_tenant_scope_test: OK\n";
