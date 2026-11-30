<?php
declare(strict_types=1);
// GM-5 (28.11.2026, Nutzerentscheidung): "Datensätze umhängen" without active sysadmin only touches records of the working
// tenant (own tenant_id, dependent tables via their main record, customer manager in the tenant relation with reverse mirror
// for the legacy owner); targets without tenant reference are not offered. Sysadmin keeps the global behaviour.
// Isolated synthetic local MariaDB only.
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\UserReassignmentService as Reassign;

function urAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
urAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
urAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');
$database = 'weconnect_reassign_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    foreach ([
        "CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))",
        "CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))",
        "CREATE TABLE user_roles(user_id INT,role_id INT)",
        "CREATE TABLE tenant_operation_primary(id TINYINT PRIMARY KEY,tenant_id INT NOT NULL)",
        "CREATE TABLE tenant_customer_payment_rollout(id INT PRIMARY KEY,enabled TINYINT)",
        "CREATE TABLE customers(id INT PRIMARY KEY,responsible_user_id INT NULL)",
        "CREATE TABLE customer_tenant_relations(tenant_id INT,customer_id INT,responsible_user_id INT NULL,PRIMARY KEY(tenant_id,customer_id))",
        "CREATE TABLE leads(id INT PRIMARY KEY,tenant_id INT,responsible_user_id INT NULL)",
        "CREATE TABLE lead_entries(id INT PRIMARY KEY,lead_id INT,user_id INT NULL)",
        "CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,hidden_by INT NULL,approval_requested_by INT NULL)",
        "CREATE TABLE offer_notes(id INT PRIMARY KEY,offer_id INT,user_id INT NULL)",
        "CREATE TABLE global_things(id INT PRIMARY KEY,created_by INT NULL)",
    ] as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(7,'active'),(8,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
    $pdo->exec("INSERT INTO user_roles VALUES(7,1),(8,2)");
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO tenant_customer_payment_rollout VALUES(1,1)");
    // Source user 1 holds records in tenant 1 (Wenzel) and tenant 2 (Global Mind); target user 2.
    $pdo->exec("INSERT INTO customers VALUES(10,1),(11,1)");
    $pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,10,1),(1,11,1),(2,10,1)");
    $pdo->exec("INSERT INTO leads VALUES(20,1,1),(21,2,1)");
    $pdo->exec("INSERT INTO lead_entries VALUES(30,20,1),(31,21,1)");
    $pdo->exec("INSERT INTO offers VALUES(40,1,1,1),(41,2,1,1)");
    $pdo->exec("INSERT INTO offer_notes VALUES(50,40,1),(51,41,1)");
    $pdo->exec("INSERT INTO global_things VALUES(60,1)");
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $context = static function (?int $tenant): void {
        $class = new ReflectionClass(App\Tenancy\TenantRequestContext::class);
        $class->setStaticPropertyValue('memo', $tenant === null ? null : ['tenant'=>$tenant,'name'=>'T','legacy_owner'=>$tenant===1,'areas'=>[]]);
        $class->setStaticPropertyValue('resolved', true);
    };
    $keys = static fn(array $targets): array => array_map([Reassign::class, 'key'], $targets);

    // Scope resolution: sysadmin global, superadmin = working tenant, superadmin without working tenant = nothing.
    $context(2);
    urAssert(Reassign::onlyTenant($pdo, 7) === null && Reassign::onlyTenant($pdo, 8) === 2, 'Scope resolution');
    $context(null);
    urAssert(Reassign::onlyTenant($pdo, 8) === 0, 'Superadmin without working tenant has no scope');

    // Targets for a restricted actor: customer manager via relation, global table dropped.
    $restricted = $keys(Reassign::targets($pdo, 2));
    urAssert(in_array('customer_tenant_relations.responsible_user_id', $restricted, true) && !in_array('customers.responsible_user_id', $restricted, true), 'Customer manager via tenant relation: '.json_encode($restricted));
    urAssert(in_array('lead_entries.user_id', $restricted, true) && in_array('offer_notes.user_id', $restricted, true) && in_array('offers.hidden_by', $restricted, true), 'Tenant and dependent targets offered: '.json_encode($restricted));
    urAssert(!in_array('global_things.created_by', $restricted, true), 'Targets without tenant reference are not offered to non-sysadmins');
    urAssert(in_array('global_things.created_by', $keys(Reassign::targets($pdo)), true) && in_array('customers.responsible_user_id', $keys(Reassign::targets($pdo)), true), 'Sysadmin targets unchanged');

    // Counts and update restricted to Global Mind (tenant 2).
    $find = static function (array $targets, string $key): array { foreach ($targets as $t) if (Reassign::key($t) === $key) return $t; throw new RuntimeException('missing '.$key); };
    $targets2 = Reassign::targets($pdo, 2);
    urAssert(Reassign::count($pdo, $find($targets2, 'leads.responsible_user_id'), 1, 2) === 1 && Reassign::count($pdo, $find($targets2, 'lead_entries.user_id'), 1, 2) === 1, 'Counts only Global Mind records');
    $pdo->beginTransaction();
    foreach ($targets2 as $target) Reassign::update($pdo, $target, 1, 2, 2);
    $pdo->commit();
    $value = static fn(string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    urAssert($value('SELECT id,responsible_user_id FROM leads ORDER BY id') === [20=>1, 21=>2], 'Leads: only Global Mind changed');
    urAssert($value('SELECT id,user_id FROM lead_entries ORDER BY id') === [30=>1, 31=>2], 'Lead entries via main record');
    urAssert($value('SELECT id,user_id FROM offer_notes ORDER BY id') === [50=>1, 51=>2], 'Offer notes via main record');
    urAssert($value('SELECT id,hidden_by FROM offers ORDER BY id') === [40=>1, 41=>2], 'Offers: only Global Mind changed');
    urAssert($value("SELECT CONCAT(tenant_id,'-',customer_id),responsible_user_id FROM customer_tenant_relations ORDER BY tenant_id,customer_id") === ['1-10'=>1, '1-11'=>1, '2-10'=>2], 'Relation: only Global Mind changed');
    urAssert($value('SELECT id,responsible_user_id FROM customers ORDER BY id') === [10=>1, 11=>1], 'Shared customers untouched for a further tenant');
    urAssert($value('SELECT id,created_by FROM global_things') === [60=>1], 'Global table untouched');

    // Restricted to the legacy owner: relation changed and mirrored back into customers.
    $pdo->beginTransaction();
    foreach (Reassign::targets($pdo, 1) as $target) Reassign::update($pdo, $target, 1, 2, 1);
    $pdo->commit();
    urAssert($value("SELECT CONCAT(tenant_id,'-',customer_id),responsible_user_id FROM customer_tenant_relations ORDER BY tenant_id,customer_id") === ['1-10'=>2, '1-11'=>2, '2-10'=>2], 'Relation of the legacy owner changed');
    urAssert($value('SELECT id,responsible_user_id FROM customers ORDER BY id') === [10=>2, 11=>2], 'Legacy owner relation mirrored back into customers');
    urAssert($value('SELECT id,created_by FROM global_things') === [60=>1], 'Global table still untouched');

    // Sysadmin: unchanged global behaviour.
    $pdo->exec('UPDATE global_things SET created_by=1');
    foreach (Reassign::targets($pdo) as $target) Reassign::update($pdo, $target, 1, 2);
    urAssert($value('SELECT id,created_by FROM global_things') === [60=>2], 'Sysadmin reassigns global tables');
    echo "user_reassignment_tenant_scope_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
