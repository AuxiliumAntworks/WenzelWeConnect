<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_customer_revenue_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    $pdo->exec("CREATE TABLE customers (id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),hidden_at DATETIME NULL,FOREIGN KEY(customer_id) REFERENCES customers(id)) ENGINE=InnoDB");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-action-permissions.sql','tenant-offer-ownership.sql','tenant-offer-scopes.sql','tenant-action-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    // Additional legacy list columns. No production data or schemas are used.
    $pdo->exec("ALTER TABLE offers ADD project_name VARCHAR(100), ADD offer_date DATE, ADD valid_until DATE, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP, ADD spot_dispatcher_user_id INT, ADD offer_company_id INT");
    $pdo->exec("ALTER TABLE customers ADD main_customer_number VARCHAR(30)");
    $pdo->exec("ALTER TABLE users ADD name VARCHAR(100), ADD email VARCHAR(100)");
    $pdo->exec("CREATE TABLE offer_companies (id INT PRIMARY KEY,name VARCHAR(100),number_prefix VARCHAR(10))");
    $pdo->exec("INSERT INTO offer_companies VALUES (1,'Visible company','VC'),(2,'Foreign company','FC'),(3,'Hidden company','HC')");
    $pdo->exec("ALTER TABLE offers ADD currency CHAR(3) NOT NULL DEFAULT 'EUR'");
    $pdo->exec("CREATE TABLE offer_items (id INT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,item_type VARCHAR(20),title VARCHAR(240),description TEXT,quantity DECIMAL(12,3),unit VARCHAR(40),unit_price DECIMAL(12,2),discount_percent DECIMAL(5,2),tax_rate DECIMAL(5,2),net_total DECIMAL(12,2),is_optional TINYINT,sort_order INT,unit_cost DECIMAL(12,2),calculation_json TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE offer_block_instances (id INT PRIMARY KEY,offer_id INT UNSIGNED,title VARCHAR(220),sort_order INT,document_sort_order INT,is_enabled TINYINT,data_json TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines (id INT PRIMARY KEY,offer_id INT UNSIGNED,block_instance_id INT NULL,route_label VARCHAR(220),from_text VARCHAR(220),to_text VARCHAR(220),pallet_count INT,quantity DECIMAL(12,3),net_price DECIMAL(12,2),net_total DECIMAL(12,2),sort_order INT,note TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE leads (id INT PRIMARY KEY,offer_id INT,customer_id INT,source VARCHAR(40),lead_type_code VARCHAR(40),description TEXT,created_at DATETIME,created_by INT,deleted_at DATETIME NULL)");
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) VALUES (1,$w,'active'),(1,$g,'active'),(2,$w,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes (tenant_id,scope_code,is_enabled) VALUES ($w,'offers',1),($g,'offers',1),($w,'tenders.documents',1),($w,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Leser'),(2,$w,'writer','Bearbeiter'),(3,$g,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($w,1,'offers',2),($w,2,'offers',3),($g,3,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,1),(1,$w,2),(1,$g,3)");
    $pdo->exec("UPDATE tenant_roles SET code='sales_external' WHERE id=1");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES ($w,'offers',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.view',1),($w,1,'offers','action.offers.edit',1),($w,1,'offers','action.offers.internal.send',1)");
    $pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES ($w,1,'own',1)");
    $pdo->exec("INSERT INTO customers (id,name,tenant_id) VALUES (1,'Wenzel Test',$w),(2,'Foreign Test',$g),(3,'Unassigned',NULL)");
    require __DIR__.'/support/tenant_customer_relation_fixture.php';
    $pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (1,1,'OWN-CREATOR','By creator','draft',NULL,$w),(2,1,'OWN-SALES','By sales','draft',NULL,$w),(3,1,'OTHER','Other 100%','draft',NULL,$w),(4,2,'FOREIGN','Foreign','draft',NULL,$g),(5,3,'UNASSIGNED','None','draft',NULL,NULL),(6,1,'HIDDEN','Hidden','draft',NOW(),$w)");
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES ($w,1,1)");
    $pdo->exec("INSERT INTO tenant_offer_assignments VALUES ($w,2,1)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (2,$w,'offers',3)");
    $pdo->exec("UPDATE offers SET offer_company_id=CASE WHEN id IN (1,2) THEN 1 WHEN id=6 THEN 3 ELSE 2 END, spot_dispatcher_user_id=CASE WHEN id IN (1,2) THEN 1 ELSE 3 END");
    $pdo->exec("UPDATE users SET name=CASE WHEN id=1 THEN 'Visible person' ELSE 'Private person' END, email='synthetic@example.invalid'");

    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)');$pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec('CREATE TABLE customer_addresses(id INT PRIMARY KEY,customer_id INT)');$pdo->exec('INSERT INTO customer_addresses VALUES(1,1),(2,2)');
    $pdo->exec('CREATE TABLE customer_external_ids(id INT PRIMARY KEY,customer_id INT,source VARCHAR(30))');$pdo->exec("INSERT INTO customer_external_ids VALUES(1,1,'shippingnet'),(2,2,'shippingnet')");
    $pdo->exec('CREATE TABLE revenue_facts(id BIGINT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,customer_address_id INT,customer_external_id INT,source VARCHAR(30),period_month DATE,currency_code CHAR(3),revenue DECIMAL(18,4),costs DECIMAL(18,4),contribution_margin DECIMAL(18,4),raw_json TEXT)');
    $pdo->exec("INSERT INTO revenue_facts VALUES(1,1,1,1,'shippingnet','2026-01-01','EUR',100,40,60,'private-marker'),(2,1,NULL,NULL,'shippingnet','2025-01-01','EUR',50,20,30,NULL),(3,1,NULL,NULL,'translogica','2026-02-01','USD',10,2,8,NULL),(4,2,2,2,'shippingnet','2030-01-01','EUR',999,0,999,NULL),(5,3,NULL,NULL,'shippingnet','2031-01-01','EUR',888,0,888,NULL),(6,1,2,NULL,'shippingnet','2032-01-01','EUR',777,0,777,NULL),(7,1,NULL,2,'shippingnet','2033-01-01','EUR',666,0,666,NULL),(8,1,NULL,1,'translogica','2034-01-01','EUR',555,0,555,NULL)");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-revenue-ownership.sql')) as $sql)$pdo->exec($sql);
    repairAssert($pdo->query('SELECT tenant_id FROM revenue_facts WHERE id=4')->fetchColumn()===null,'Foreign revenue assigned to Wenzel');
    $reader=new App\Tenancy\TenantCustomerRevenue($pdo);
    repairAssert(!$reader->page(1,$w,1)['ready'],'Implicit revenue grant');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'revenue',1)");$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'revenue',2)");
    // Nutzerentscheidung 19.11.2026: zusätzlich Notschalter TENANT_REVENUE_READS und freigeschalteter Bereich „Umsätze“.
    putenv('TENANT_REVENUE_READS');repairAssert(!$reader->page(1,$w,1)['ready'],'Revenue without switch');
    putenv('TENANT_REVENUE_READS=1');
    $pdo->exec("CREATE TABLE tenant_area_releases(tenant_id INT UNSIGNED,area VARCHAR(20),is_released TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,area))");
    repairAssert(!$reader->page(1,$w,1)['ready'],'Revenue without released area');
    $pdo->exec("INSERT INTO tenant_area_releases VALUES($w,'revenue',1)");
    $page=$reader->page(1,$w,1,'2026');
    repairAssert($page['years']===[2026,2025]&&$page['count']===2,'Foreign years or rows leaked');
    repairAssert(count($page['currencies'])===2&&$page['currencies'][0]['currency_code']==='EUR'&&(float)$page['currencies'][0]['revenue']===100.0&&(float)$page['currencies'][1]['revenue']===10.0,'Currencies mixed');
    repairAssert(count($page['sources'])===2&&!str_contains(json_encode($page),'private-marker'),'Source totals or raw payload isolation failed');
    $all=$reader->page(1,$w,1,'all');repairAssert($all['count']===3&&(float)$all['currencies'][0]['revenue']===150.0&&(float)$all['currencies'][0]['costs']===60.0,'All-period sum wrong');
    repairAssert($reader->page(1,$w,1,'2025')['count']===1,'Year selection failed');
    repairAssert($reader->page(1,$w,1,'02026')['selection']==='2026','Year normalization failed');
    repairAssert($reader->page(1,$w,1,['bad'])['selection']==='2026','Invalid parameter fallback failed');
    repairAssert($reader->page(1,$w,2,'all')['count']===0,'Foreign customer leaked');
    foreach([0,1] as $level){$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'revenue',$level)");$denied=$reader->page(1,$w,1,'all');repairAssert(!$denied['ready']&&$denied['years']===[]&&$denied['currencies']===[]&&$denied['count']===0,'Override/info leaked aggregate');$pdo->exec('DELETE FROM tenant_user_permission_overrides');}
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");repairAssert(!$reader->page(1,$w,1)['ready'],'Membership revocation ignored');
    echo "Company revenue: verified migration, tenant/customer/address/import boundaries, years, currency-separated sums, overrides, invalid selection and revocation passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
