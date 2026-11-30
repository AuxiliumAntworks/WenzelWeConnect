<?php
declare(strict_types=1);
// Migration 480 and CustomerMasterAudit (Paket B-I step 5). Isolated synthetic local MariaDB only.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
use App\Services\CustomerMasterAudit as MasterAudit;
use App\Core\DatabaseSchema;

function masterAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
masterAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
masterAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_master_audit_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,name VARCHAR(190),uid_number VARCHAR(40),street VARCHAR(190),status VARCHAR(20),updated_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,customer_id INT UNSIGNED,first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(190),status VARCHAR(20) DEFAULT 'active',created_by INT NULL,created_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,customer_id INT UNSIGNED,street VARCHAR(190),city VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO customers(name,uid_number,street,status) VALUES('Muster GmbH','ATU1','Weg 1','active')");
    $pdo->exec("INSERT INTO customer_contacts(customer_id,first_name,last_name,email) VALUES(1,'Erika','Muster','e@x.test')");

    // Before migration 480: no effect, no error (deploy before migration).
    masterAssert(!MasterAudit::ready($pdo) && MasterAudit::snapshot($pdo, 'contact', 1) === null, 'Without migration nothing may happen');
    MasterAudit::created($pdo, 'contact', 1, 1, 7);

    foreach ([1,2] as $_) $pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/480_customer_master_audit.sql'));
    DatabaseSchema::forget($pdo);
    masterAssert(MasterAudit::ready($pdo) && DatabaseSchema::hasColumn($pdo, 'customer_contacts', 'created_tenant_id'), 'Migration 480 must create table and column');

    // Contact created: provenance tenant = legacy owner without request context (CLI); audit holds stored values.
    $pdo->exec("INSERT INTO customer_contacts(customer_id,first_name,last_name,email) VALUES(1,'Max','Neu','m@x.test')");
    $contact = (int)$pdo->lastInsertId();
    MasterAudit::created($pdo, 'contact', $contact, 1, 7);
    masterAssert((int)$pdo->query("SELECT created_tenant_id FROM customer_contacts WHERE id=$contact")->fetchColumn() === 1, 'New contact must store its tenant');
    $row = $pdo->query("SELECT * FROM customer_master_audit ORDER BY id DESC LIMIT 1")->fetch();
    masterAssert($row['entity']==='contact' && $row['action']==='create' && (int)$row['tenant_id']===1 && (int)$row['actor_id']===7 && json_decode($row['after_json'],true)['last_name']==='Neu', 'Create audit mismatch');

    // Update: only changed fields; unchanged update writes nothing; ignored technical columns.
    $pdo->beginTransaction();
    $before = MasterAudit::snapshot($pdo, 'customer', 1);
    $pdo->exec("UPDATE customers SET name='Muster GmbH & Co KG',updated_at=NOW() WHERE id=1");
    MasterAudit::updated($pdo, 'customer', 1, 1, 7, $before);
    $pdo->commit();
    $row = $pdo->query("SELECT * FROM customer_master_audit ORDER BY id DESC LIMIT 1")->fetch();
    masterAssert(json_decode($row['before_json'],true) === ['name'=>'Muster GmbH'] && json_decode($row['after_json'],true) === ['name'=>'Muster GmbH & Co KG'], 'Diff must contain only the changed shared field: '.$row['before_json']);
    $count = (int)$pdo->query('SELECT COUNT(*) FROM customer_master_audit')->fetchColumn();
    MasterAudit::updated($pdo, 'customer', 1, 1, 7, MasterAudit::snapshot($pdo, 'customer', 1));
    masterAssert((int)$pdo->query('SELECT COUNT(*) FROM customer_master_audit')->fetchColumn() === $count, 'Unchanged update must not be logged');

    // Archive (soft delete) of a contact and hard delete of an address.
    $before = MasterAudit::snapshot($pdo, 'contact', $contact);
    $pdo->exec("UPDATE customer_contacts SET status='archived' WHERE id=$contact");
    MasterAudit::updated($pdo, 'contact', $contact, 1, 7, $before, 'delete');
    $pdo->exec("INSERT INTO customer_addresses(customer_id,street,city) VALUES(1,'Lager 2','Wien')");
    $address = (int)$pdo->lastInsertId();
    $before = MasterAudit::snapshot($pdo, 'address', $address);
    $pdo->exec("DELETE FROM customer_addresses WHERE id=$address");
    MasterAudit::deleted($pdo, 'address', $address, 1, 7, $before);
    $rows = $pdo->query("SELECT entity,action,before_json,after_json FROM customer_master_audit WHERE action='delete' ORDER BY id")->fetchAll();
    masterAssert(count($rows) === 2 && json_decode($rows[0]['after_json'],true) === ['status'=>'archived'] && json_decode($rows[1]['before_json'],true)['city'] === 'Wien' && $rows[1]['after_json'] === null, 'Delete audits mismatch');
    // GM-5 (28.11.2026): explicit process tenant (e.g. Translogica import run of tenant 2) wins over the legacy fallback,
    // also for the contact provenance; nesting restores the outer tenant, exceptions restore the previous state.
    $pdo->exec("INSERT INTO customer_contacts(customer_id,first_name,last_name,email) VALUES(1,'Gina','Mind','g@x.test')");
    $gmContact = (int)$pdo->lastInsertId();
    MasterAudit::within(2, static function() use ($pdo, $gmContact): void {
        masterAssert(MasterAudit::tenant($pdo) === 2, 'Explicit tenant must be used');
        MasterAudit::within(3, static fn() => masterAssert(MasterAudit::tenant($pdo) === 3, 'Nested explicit tenant must be used'));
        masterAssert(MasterAudit::tenant($pdo) === 2, 'Nested call must restore the outer tenant');
        MasterAudit::created($pdo, 'contact', $gmContact, 1, 7);
    });
    masterAssert((int)$pdo->query("SELECT created_tenant_id FROM customer_contacts WHERE id=$gmContact")->fetchColumn() === 2, 'Import contact must store the run tenant');
    masterAssert((int)$pdo->query("SELECT tenant_id FROM customer_master_audit WHERE entity='contact' AND entity_id=$gmContact")->fetchColumn() === 2, 'Import audit must store the run tenant');
    try { MasterAudit::within(2, static function(): void { throw new DomainException('x'); }); } catch (DomainException) {}
    masterAssert(MasterAudit::tenant($pdo) === 1, 'After an exception the legacy fallback must apply again');
    try { MasterAudit::within(0, static fn() => null); throw new LogicException('Tenant 0 accepted'); } catch (InvalidArgumentException) {}
    try { $pdo->exec("INSERT INTO customer_master_audit(customer_id,entity,entity_id,action) VALUES(1,'lead',1,'create')"); throw new LogicException('Unknown entity accepted'); } catch (PDOException) {}
    echo "PASS: migration 480 repeatable; no effect before migration; contact provenance tenant; create/update(diff only)/no-op/archive/hard-delete audits; entity constraint; explicit process tenant (nested, exception-safe).\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
