<?php
declare(strict_types=1);

// Nutzerauftrag 19.11.2026: Umsatzdaten mandantenfähig. Migrationen 523/524, TenantRevenueAccess, Umsatzmodul,
// Kundenseite und Bereich „Umsätze“ in den Mandantenfreigaben. Connects ONLY to the isolated synthetic local instance.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});

use App\Services\{RevenuePageService,RevenueReportingService,RevenueFileComparisonService};
use App\Tenancy\{TenantAreaReleases,TenantCustomerRevenue,TenantRevenueAccess};

$checks = 0;
function revAssert(bool $condition, string $message): void { global $checks; $checks++; if (!$condition) { throw new RuntimeException($message); } }
function revThrows(callable $call, string $class, string $message): void {
    try { $call(); } catch (Throwable $e) { revAssert($e instanceof $class, $message.' (got '.get_class($e).': '.$e->getMessage().')'); return; }
    throw new RuntimeException($message.' (no exception)');
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
revAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
revAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
revAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_revenue_tenant_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$root = dirname(__DIR__);
try {
    $pdo->exec('USE `'.$database.'`');
    foreach ([
        "CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),status VARCHAR(20)) ENGINE=InnoDB",
        "CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50)) ENGINE=InnoDB",
        "CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED) ENGINE=InnoDB",
        "CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(32),name VARCHAR(190),access_enabled TINYINT(1) NOT NULL DEFAULT 0,revision INT UNSIGNED NOT NULL DEFAULT 0,entry_domain VARCHAR(253) NULL) ENGINE=InnoDB",
        "CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status ENUM('active','disabled') NOT NULL DEFAULT 'disabled',PRIMARY KEY(user_id,tenant_id)) ENGINE=InnoDB",
        "CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB",
        // Production definitions (read 19.11.2026).
        "CREATE TABLE tenant_permission_scopes(tenant_id INT UNSIGNED NOT NULL,scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,scope_code),CONSTRAINT fk_tenant_scope_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),CONSTRAINT chk_tenant_scope_enabled CHECK(is_enabled IN (0,1))) ENGINE=InnoDB",
        "CREATE TABLE tenant_roles(id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,tenant_id INT UNSIGNED,code VARCHAR(100),name VARCHAR(190),UNIQUE KEY(tenant_id,code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_role_permissions(tenant_id INT UNSIGNED,role_id INT UNSIGNED,scope_code VARCHAR(100),access_level TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,role_id,scope_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_user_roles(user_id INT UNSIGNED NOT NULL,tenant_id INT UNSIGNED NOT NULL,role_id INT UNSIGNED NOT NULL,PRIMARY KEY(user_id,tenant_id,role_id)) ENGINE=InnoDB",
        "CREATE TABLE tenant_user_permission_overrides(user_id INT UNSIGNED NOT NULL,tenant_id INT UNSIGNED NOT NULL,scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,access_level TINYINT UNSIGNED NOT NULL,PRIMARY KEY(user_id,tenant_id,scope_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB",
        "CREATE TABLE tenant_area_releases(tenant_id INT UNSIGNED NOT NULL,area VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,is_released TINYINT UNSIGNED NOT NULL DEFAULT 0,revision INT UNSIGNED NOT NULL DEFAULT 0,updated_by INT UNSIGNED NULL,updated_at DATETIME(6) NULL,PRIMARY KEY(tenant_id,area),CONSTRAINT fk_tenant_area_release_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),CONSTRAINT chk_tenant_area_release_area CHECK(area IN ('customers','offers','tenders')),CONSTRAINT chk_tenant_area_release_flag CHECK(is_released IN (0,1))) ENGINE=InnoDB",
        "CREATE TABLE tenant_area_release_audit(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,area VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,actor_id INT UNSIGNED NULL,action VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,reason VARCHAR(255) NOT NULL,before_json LONGTEXT NULL,after_json LONGTEXT NOT NULL,occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),CONSTRAINT fk_tenant_area_audit_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),CONSTRAINT chk_tenant_area_audit_actor CHECK(actor_id IS NOT NULL OR action='migration'),CONSTRAINT chk_tenant_area_audit_area CHECK(area IN ('workspace','customers','offers','tenders','setup','startvalues')),CONSTRAINT chk_tenant_area_audit_action CHECK(action IN ('release','block','migration','setup','adopt','start'))) ENGINE=InnoDB",
        "CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),street VARCHAR(100) NULL,zip VARCHAR(20) NULL,city VARCHAR(100) NULL,parent_customer_id INT UNSIGNED NULL,status VARCHAR(20) NULL,payment_terms_days INT NULL,internal_note TEXT NULL) ENGINE=InnoDB",
        "CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,label VARCHAR(100) NULL,name VARCHAR(100) NULL,street VARCHAR(100) NULL,zip VARCHAR(20) NULL,city VARCHAR(100) NULL,is_default TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB",
        "CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,status VARCHAR(20) NULL,payment_terms_days INT NULL,internal_note TEXT NULL,PRIMARY KEY(tenant_id,customer_id)) ENGINE=InnoDB",
        "CREATE TABLE tenders(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL) ENGINE=InnoDB",
        "CREATE TABLE tenant_action_policies(tenant_id INT UNSIGNED,scope_code VARCHAR(100),is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,scope_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_role_action_permissions(tenant_id INT UNSIGNED,role_id INT UNSIGNED,scope_code VARCHAR(100),action_code VARCHAR(150),is_allowed TINYINT UNSIGNED NOT NULL,PRIMARY KEY(tenant_id,role_id,scope_code,action_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_number_ranges(tenant_id INT UNSIGNED,kind ENUM('offers','customers','cooperations'),PRIMARY KEY(tenant_id,kind)) ENGINE=InnoDB",
        "CREATE TABLE tenant_role_offer_scopes(tenant_id INT UNSIGNED NOT NULL,role_id INT UNSIGNED NOT NULL,scope_mode ENUM('own','all_read','all_write') NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,PRIMARY KEY(tenant_id,role_id)) ENGINE=InnoDB",
    ] as $sql) $pdo->exec($sql);
    // Revenue tables exactly as migration 164 creates them.
    preg_match_all('/CREATE TABLE IF NOT EXISTS .*?;\n/s', (string)file_get_contents($root.'/_database/migrations/164_revenue_import_and_reporting.sql'), $m);
    foreach ($m[0] as $sql) $pdo->exec($sql);

    // Synthetic state shaped like production 19.11.2026 (Wenzel legacy owner; GM/WeCombi with customers released).
    $pdo->exec("INSERT INTO users VALUES(1,'Sysadmin Eins','active'),(2,'Leserin Zwei','active'),(3,'Gesperrt Drei','disabled'),(4,'Ohne Recht Vier','active'),(5,'Gesperrter Sysadmin','disabled')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'admin','Admin')");
    $pdo->exec("INSERT INTO user_roles VALUES(1,1),(5,1)");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1,1,'w.example'),(2,'globalmind','GlobalMind',1,1,'g.example'),(3,'wecombi','WeCombi',1,1,'c.example')");
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,2,'active'),(3,2,'active'),(4,2,'active'),(2,1,'active')");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,1)");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'customers',0),(2,'customers',1),(3,'customers',1)");
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO tenant_area_releases(tenant_id,area,is_released) VALUES(1,'tenders',1),(2,'customers',1),(3,'customers',1)");
    $pdo->exec("INSERT INTO tenant_roles VALUES(20,2,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(2,2,20),(3,2,20)");
    $pdo->exec("INSERT INTO customers(id,name) VALUES(1,'Kunde A'),(2,'Kunde B')");
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,label) VALUES(1,1,'Lager A')");

    // Existing production-like data before 523: two import files, bookings, one key.
    $pdo->exec("INSERT INTO customer_external_ids(source,external_address_id,customer_id,customer_address_id,source_customer_number,created_at,updated_at) VALUES('translogica','A1',1,NULL,'100',NOW(),NOW())");
    $pdo->exec("INSERT INTO revenue_import_files(original_filename,sha256,created_at,updated_at) VALUES('alt.csv',REPEAT('a',64),NOW(),NOW())");
    $pdo->exec("INSERT INTO revenue_facts(source,external_revenue_id,external_address_id,period_month,customer_id,import_file_id,row_hash,revenue,created_at,updated_at) VALUES('translogica','alt1','A1','2025-01-01',1,1,REPEAT('h',64),100,NOW(),NOW())");

    // Migration 523 then 524, each twice (repeatable). 524 also before 523 must work: run 524 first once.
    $m523 = (string)file_get_contents($root.'/_database/migrations/523_revenue_data_reset.sql');
    $m524 = (string)file_get_contents($root.'/_database/migrations/524_revenue_tenant_scope.sql');
    $pdo->exec($m524);
    foreach ([1,2] as $_) { $pdo->exec($m523); }
    foreach ([1,2] as $_) { $pdo->exec($m524); }
    revAssert((int)$pdo->query('SELECT COUNT(*) FROM revenue_facts')->fetchColumn() === 0, '523 must empty revenue_facts');
    revAssert((int)$pdo->query('SELECT COUNT(*) FROM revenue_import_files')->fetchColumn() === 0, '523 must empty revenue_import_files');
    revAssert((int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids')->fetchColumn() === 1, '523 must keep customer_external_ids');
    $cols = array_column($pdo->query("SHOW COLUMNS FROM revenue_facts")->fetchAll(), 'Type', 'Field');
    revAssert(($cols['tenant_id'] ?? '') === 'int(10) unsigned', '524 must add tenant_id INT UNSIGNED');
    $idx = array_unique(array_column($pdo->query("SHOW INDEX FROM revenue_facts")->fetchAll(), 'Key_name'));
    revAssert(in_array('idx_revenue_fact_tenant_period', $idx, true) && in_array('idx_revenue_fact_tenant_customer', $idx, true), '524 must add tenant indexes');
    revAssert((int)$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='fk_revenue_fact_tenant'")->fetchColumn() === 1, '524 must add FK once');
    revAssert($pdo->query("SELECT tenant_id,is_enabled FROM tenant_permission_scopes WHERE scope_code='revenue' ORDER BY tenant_id")->fetchAll() === [['tenant_id'=>1,'is_enabled'=>0],['tenant_id'=>2,'is_enabled'=>0],['tenant_id'=>3,'is_enabled'=>0]], '524 must add disabled revenue scopes for every tenant');
    revAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_role_permissions WHERE scope_code='revenue'")->fetchColumn() === 0, '524 must not grant role rights');
    $pdo->exec("INSERT INTO tenant_area_releases(tenant_id,area) VALUES(3,'revenue')");
    $pdo->exec("DELETE FROM tenant_area_releases WHERE tenant_id=3 AND area='revenue'");
    revThrows(static fn() => $pdo->exec("INSERT INTO tenant_area_releases(tenant_id,area) VALUES(3,'leads')"), PDOException::class, 'Unknown area must still be rejected');
    revThrows(static fn() => $pdo->exec("INSERT INTO revenue_facts(tenant_id,source,external_revenue_id,external_address_id,period_month,import_file_id,row_hash,created_at,updated_at) VALUES(99,'x','y','z','2025-01-01',1,'h',NOW(),NOW())"), PDOException::class, 'Unknown tenant must be rejected by FK');

    // Synthetic bookings: tenant 1 (2), tenant 2 (1), without tenant (1).
    $pdo->exec("INSERT INTO revenue_import_files(original_filename,sha256,created_at,updated_at) VALUES('neu.csv',REPEAT('b',64),NOW(),NOW())");
    $file = (int)$pdo->query('SELECT MAX(id) FROM revenue_import_files')->fetchColumn();
    $ins = $pdo->prepare("INSERT INTO revenue_facts(tenant_id,source,external_revenue_id,external_address_id,source_customer_number,period_month,customer_id,import_file_id,row_hash,revenue,contribution_margin,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())");
    $ins->execute([1,'translogica','w1','A1','100','2025-03-01',1,$file,str_repeat('1',64),1000,100]);
    $ins->execute([1,'translogica','w2','A9','900','2025-04-01',null,$file,str_repeat('2',64),50,5]);
    $ins->execute([2,'translogica','g1','A1','100','2025-03-01',1,$file,str_repeat('3',64),7000,700]);
    $ins->execute([null,'shippingnet','n1','S1','S1','2025-03-01',null,$file,str_repeat('4',64),3,1]);
    $ids = array_column($pdo->query('SELECT external_revenue_id,id FROM revenue_facts')->fetchAll(), 'id', 'external_revenue_id');
    $year = ['period'=>'year','year'=>'2025'];
    $count = static fn(array $scope): int => (int)RevenueReportingService::totals($pdo, ['from'=>'2025-01-01','to'=>'2025-12-31','tenant_scope'=>$scope])['booking_count'];
    $ctx = static fn(int $tenant, bool $legacy, bool $revenue): array => ['tenant'=>$tenant,'name'=>'T'.$tenant,'legacy_owner'=>$legacy,'areas'=>['customers'=>$tenant!==1,'offers'=>false,'tenders'=>$tenant===1,'revenue'=>$revenue]];

    // Switch off: previous behaviour, all bookings.
    putenv('TENANT_REVENUE_READS'); unset($_ENV['TENANT_REVENUE_READS']);
    $all = TenantRevenueAccess::scope($pdo, 4, $ctx(2,false,false));
    revAssert($all['mode']==='all' && TenantRevenueAccess::allows($pdo,$all) && $count($all)===4, 'Switch off must keep previous behaviour (all bookings)');
    revAssert(!TenantRevenueAccess::releasedFor($pdo, 2), 'Customer tenant path stays off without switch');

    putenv('TENANT_REVENUE_READS=1');
    // Legacy owner without release: only its bookings, route permission only.
    $legacy = TenantRevenueAccess::scope($pdo, 4, $ctx(1,true,false));
    revAssert($legacy['mode']==='legacy' && TenantRevenueAccess::allows($pdo,$legacy) && $count($legacy)===2, 'Legacy owner path must show only legacy owner bookings');
    $noContext = TenantRevenueAccess::scope($pdo, 4, null);
    revAssert($noContext['mode']==='legacy' && $count($noContext)===2, 'No workspace context must use the legacy owner rule');
    // Other tenant without release: no access.
    $none = TenantRevenueAccess::scope($pdo, 2, $ctx(2,false,false));
    revAssert($none['mode']==='none' && !TenantRevenueAccess::allows($pdo,$none) && $count($none)===0, 'Unreleased tenant must have no access');

    // Released for tenant 2, scope still disabled: nobody, not even sysadmin.
    $released = static fn(int $actor): array => TenantRevenueAccess::scope($pdo, $actor, $ctx(2,false,true));
    revAssert(!TenantRevenueAccess::allows($pdo,$released(1)) && !TenantRevenueAccess::allows($pdo,$released(2)), 'Disabled scope must deny everyone');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=2 AND scope_code='revenue'");
    revAssert(TenantRevenueAccess::allows($pdo,$released(1)) && $count($released(1))===1, 'Active sysadmin without membership must see tenant 2 bookings');
    revAssert(!TenantRevenueAccess::allows($pdo,$released(5)), 'Disabled sysadmin must be denied');
    revAssert(!TenantRevenueAccess::allows($pdo,$released(2)) && $count($released(2))===0, 'Member without role right must be denied');
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(2,20,'revenue',2)");
    revAssert(TenantRevenueAccess::allows($pdo,$released(2)) && $count($released(2))===1, 'Reader role must see exactly tenant 2 bookings');
    revAssert(!TenantRevenueAccess::allows($pdo,$released(3)), 'Disabled user with role must be denied');
    revAssert(!TenantRevenueAccess::allows($pdo,$released(4)), 'Member without role must stay denied');
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,2,'revenue',0)");
    revAssert(!TenantRevenueAccess::allows($pdo,$released(2)), 'Personal denial must override role');
    $pdo->exec("DELETE FROM tenant_user_permission_overrides");
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(4,2,'revenue',2)");
    revAssert(TenantRevenueAccess::allows($pdo,$released(4)), 'Personal grant must allow');
    $pdo->exec("DELETE FROM tenant_user_permission_overrides");

    // Module pages with the tenant 2 reader.
    $g = $released(2);
    $overview = RevenuePageService::overview($pdo, $year, $g);
    revAssert((int)$overview['totals']['booking_count']===1 && abs((float)$overview['totals']['revenue']-7000)<0.01, 'Overview must sum tenant 2 only');
    revAssert($overview['availableYears']===[2025], 'Years from tenant 2 only');
    $bookings = RevenuePageService::bookings($pdo, $year, $g);
    revAssert($bookings['total']===1 && $bookings['rows'][0]['external_revenue_id']==='g1', 'Bookings list tenant 2 only');
    revAssert(RevenuePageService::bookingShow($pdo, ['id'=>$ids['w1']], $g) === null, 'Foreign booking detail must be hidden');
    revAssert(RevenuePageService::bookingShow($pdo, ['id'=>$ids['g1']], $g) !== null, 'Own booking detail visible');
    revAssert(RevenuePageService::mappings($pdo, [], $g)['rows'] === [], 'Tenant 2 has no unmatched bookings');
    $legacyMappings = RevenuePageService::mappings($pdo, [], $legacy)['rows'];
    revAssert(count($legacyMappings)===1 && $legacyMappings[0]['source_customer_number']==='900', 'Legacy unmatched list only own bookings');
    revAssert(RevenuePageService::mappingEdit($pdo, ['source'=>'translogica','source_customer_number'=>'900'], $g) === null, 'Mapping edit of foreign key group hidden');
    $edit = RevenuePageService::mappingEdit($pdo, ['source'=>'translogica','source_customer_number'=>'100'], $g);
    revAssert((int)$edit['group']['booking_count']===1 && abs((float)$edit['group']['revenue']-7000)<0.01, 'Mapping edit group counts tenant 2 only');
    $summary = RevenueFileComparisonService::revenueCheckDbSummary($pdo, '2025-01-01', '2026-01-01', $g);
    revAssert(($summary['2025-03']['count'] ?? 0)===1 && !isset($summary['2025-04']), 'File check DB summary tenant 2 only');
    $allSummary = RevenueFileComparisonService::revenueCheckDbSummary($pdo, '2025-01-01', '2026-01-01');
    revAssert(($allSummary['2025-03']['count'] ?? 0)===3, 'File check without scope unchanged');
    $customerOverview = RevenuePageService::overview($pdo, $year + ['customer_id'=>1], $legacy);
    revAssert((int)$customerOverview['totals']['booking_count']===1 && abs((float)$customerOverview['totals']['revenue']-1000)<0.01, 'Legacy customer filter only own tenant');

    // Customer page tenant path: switch on + area released required.
    $customer = new TenantCustomerRevenue($pdo);
    revAssert($customer->page(2, 2, 1)['ready']===false, 'Customer page needs released area');
    $pdo->exec("INSERT INTO tenant_area_releases(tenant_id,area,is_released) VALUES(2,'revenue',1)");
    $page = $customer->page(2, 2, 1, '2025');
    revAssert($page['ready']===true && $page['count']===1 && abs((float)$page['currencies'][0]['revenue']-7000)<0.01, 'Customer page shows tenant 2 revenue: '.json_encode($page));
    putenv('TENANT_REVENUE_READS=0');
    revAssert($customer->page(2, 2, 1)['ready']===false, 'Switch off closes customer tenant path');
    putenv('TENANT_REVENUE_READS=1');
    $pdo->exec("DELETE FROM tenant_area_releases WHERE tenant_id=2 AND area='revenue'");
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE scope_code='revenue'");

    // Area releases: new row „Umsätze“, prerequisites, release/block with audit and scope.
    putenv('TENANT_CUSTOMER_READS=1'); putenv('TENANT_TENDER_WORKFLOWS=1');
    $service = new TenantAreaReleases($pdo);
    $state = $service->load(1, 2)['state'];
    revAssert(($state['areas']['revenue']['label'] ?? '')==='Umsätze', 'Revenue area must be listed as „Umsätze“');
    $labels = array_column($state['areas']['revenue']['checks'], 0);
    revAssert($labels===['Kundendaten freigeschaltet','Mandantenweg für alle Funktionen umgesetzt','Globaler Schalter TENANT_REVENUE_READS eingeschaltet','Rollen mit Umsatzrechten'], 'Approved prerequisites: '.json_encode($labels));
    $pdo->exec("DELETE FROM tenant_role_permissions WHERE scope_code='revenue'");
    $state = $service->load(1, 2)['state'];
    revAssert($state['areas']['revenue']['missing']===['Rollen mit Umsatzrechten'], 'Without role rights release must be impossible: '.json_encode($state['areas']['revenue']['missing']));
    putenv('TENANT_REVENUE_READS=0');
    revAssert(in_array('Globaler Schalter TENANT_REVENUE_READS eingeschaltet', $service->load(1, 2)['state']['areas']['revenue']['missing'], true), 'Switch off must block release');
    putenv('TENANT_REVENUE_READS=1');
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(2,20,'revenue',2)");
    $state = $service->load(1, 2)['state'];
    revThrows(static fn() => $service->change(2, 2, 'revenue', true, 'Umsätze starten', $state['version']), DomainException::class, 'Non-sysadmin must not release');
    $service->change(1, 2, 'revenue', true, 'Umsätze GlobalMind starten', $state['version']);
    revAssert((int)$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=2 AND scope_code='revenue'")->fetchColumn()===1, 'Release must enable the revenue scope');
    revAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_area_release_audit WHERE tenant_id=2 AND area='revenue' AND action='release' AND actor_id=1")->fetchColumn()===1, 'Release must be audited');
    $state = $service->load(1, 2)['state'];
    revAssert($state['areas']['customers']['block_blockers']===['zuerst Umsätze sperren'], 'Customers can only be blocked after revenue: '.json_encode($state['areas']['customers']['block_blockers']));
    $service->change(1, 2, 'revenue', false, 'Umsätze GlobalMind sperren', $state['version']);
    revAssert((int)$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=2 AND scope_code='revenue'")->fetchColumn()===0, 'Block must disable the revenue scope');
    $w = $service->load(1, 1)['state'];
    revAssert(in_array('Kundendaten freigeschaltet', $w['areas']['revenue']['missing'], true), 'Legacy owner needs customers released first');
    // Scope row missing (tenant added later without base setup): release creates it disabled first, then enables.
    $pdo->exec("DELETE FROM tenant_permission_scopes WHERE tenant_id=3 AND scope_code='revenue'");
    $pdo->exec("INSERT INTO tenant_roles VALUES(30,3,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(3,30,'revenue',2)");
    $c = $service->load(1, 3)['state'];
    $service->change(1, 3, 'revenue', true, 'Umsätze WeCombi starten', $c['version']);
    revAssert((int)$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=3 AND scope_code='revenue'")->fetchColumn()===1, 'Release must create and enable a missing scope');

    echo "OK revenue_tenant_scope_mariadb_test ($checks Prüfungen)\n";
} finally {
    putenv('TENANT_REVENUE_READS'); putenv('TENANT_CUSTOMER_READS'); putenv('TENANT_TENDER_WORKFLOWS');
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
