<?php
declare(strict_types=1);
// Paket B-II-a bug 2: document contact lookup shows the current tenant's customer defaults; the legacy owner keeps its
// authoritative customers columns until B-II-b. Isolated synthetic local MariaDB only.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
require_once dirname(__DIR__).'/app/Helpers/helpers.php';

function lookupAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
lookupAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
lookupAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_document_lookup_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    foreach ([
        "CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))",
        "CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))",
        "CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED)",
        "CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(32),access_enabled TINYINT NOT NULL DEFAULT 1)",
        "CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id))",
        "CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT NOT NULL)",
        "CREATE TABLE tenant_permission_scopes(tenant_id INT UNSIGNED,scope_code VARCHAR(100),is_enabled TINYINT NOT NULL,PRIMARY KEY(tenant_id,scope_code))",
        "CREATE TABLE tenant_user_roles(user_id INT UNSIGNED,tenant_id INT UNSIGNED,role_id INT UNSIGNED)",
        "CREATE TABLE tenant_role_permissions(tenant_id INT UNSIGNED,role_id INT UNSIGNED,scope_code VARCHAR(100),access_level TINYINT)",
        "CREATE TABLE tenant_user_permission_overrides(user_id INT UNSIGNED,tenant_id INT UNSIGNED,scope_code VARCHAR(100),access_level TINYINT)",
        "CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL)",
        "CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190),main_customer_number VARCHAR(40),city VARCHAR(100),zip VARCHAR(20),default_processor_contact_id INT UNSIGNED NULL,default_sales_contact_id INT UNSIGNED NULL)",
        "CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,status VARCHAR(20) NULL,default_processor_contact_id INT UNSIGNED NULL,default_sales_contact_id INT UNSIGNED NULL,PRIMARY KEY(tenant_id,customer_id))",
        "CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(190),status VARCHAR(20))",
    ] as $sql) $pdo->exec($sql);
    // A member with customer read rights in both tenants (no sysadmin shortcut).
    $pdo->exec("INSERT INTO users VALUES(5,'active')");
    $pdo->exec("INSERT INTO app_tenants(id,code) VALUES(1,'wenzel'),(2,'globalmind')");
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(5,1,'active'),(5,2,'active')");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1)");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'customers',1),(2,'customers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(5,1,10),(5,2,20)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(1,10,'customers',2),(2,20,'customers',2)");
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO customers VALUES(1,'Muster GmbH','K1','Wien','1010',31,32)");
    // Live state since the Wenzel switch: the legacy owner's relation mirrors the customers columns (TenantLegacyCustomerMirror).
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,default_processor_contact_id,default_sales_contact_id) VALUES(1,1,31,32),(2,1,41,42)");
    $pdo->exec("INSERT INTO customer_contacts VALUES(7,1,'Erika','Muster','erika@example.test','active')");

    $lookup = new App\Tenancy\TenantCustomerDocumentLookup($pdo);
    $defaults = static fn(array $items): array => array_map(static fn(array $i): array => [$i['default_processor_contact_id'], $i['default_sales_contact_id']], $items);
    // GM-5 (28.11.2026): the legacy owner reads its customer relation like every tenant (same values as the mirrored columns).
    $wenzel = $lookup->search(['actor'=>5,'tenant'=>1], 'contact', 'Erika');
    lookupAssert($defaults($wenzel) === [[31,32]], 'Legacy owner reads its relation defaults: '.json_encode($defaults($wenzel)));
    $pdo->exec('UPDATE customers SET default_processor_contact_id=91,default_sales_contact_id=92 WHERE id=1');
    lookupAssert($defaults($lookup->search(['actor'=>5,'tenant'=>1], 'contact', 'Erika')) === [[31,32]], 'Legacy owner no longer reads the customers columns');
    $global = $lookup->search(['actor'=>5,'tenant'=>2], 'contact', 'Erika');
    lookupAssert($defaults($global) === [[41,42]], 'Further tenant must see its own defaults: '.json_encode($defaults($global)));
    $pdo->exec('DELETE FROM customer_tenant_relations WHERE tenant_id=2');
    lookupAssert($defaults($lookup->search(['actor'=>5,'tenant'=>2], 'contact', 'Erika')) === [[0,0]], 'Without own relation no legacy defaults leak to a further tenant');
    echo "PASS: document contact lookup defaults per tenant (every tenant incl. legacy owner from its relation, no cross-tenant leak).\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
