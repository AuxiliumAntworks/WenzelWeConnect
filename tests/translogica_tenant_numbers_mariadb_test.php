<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// TL-Nummer je Mandant und Rechnungsadresse (Nutzerentscheidungen 19.11.2026, Migration 527): Migration (Altbestand → Wenzel),
// Mandanten, Änderungsrechte (eigener Mandant / Sysadmin alle), Speichern/Laden je Mandant, Eindeutigkeit je Mandant,
// Leeren nur des eigenen Mandanten, bisheriges Verhalten ohne Mandant und Testlauf-Zuordnung über Nummer + Mandant.
use App\Services\CustomerExternalMappingService as M;
use App\Services\TranslogicaSyncComparison as C;
use App\Services\TranslogicaTenantNumbers;

function ttnCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
ttnCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
ttnCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
ttnCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_tl_numbers_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(120)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','Global Mind'),(3,'wecombi','WeCombi')");
    $pdo->exec("CREATE TABLE translogica_company_tenants(cfg_company_id VARCHAR(36) PRIMARY KEY, tenant_id INT UNSIGNED) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO translogica_company_tenants VALUES('A',1),('B',2),('C',3)");
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY, status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(80)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_roles(user_id INT UNSIGNED, role_id INT UNSIGNED) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES(7,'active'),(8,'active'),(9,'inactive')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'sales','Vertrieb')");
    $pdo->exec("INSERT INTO user_roles VALUES(7,1),(8,2),(9,1)");
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, main_customer_number VARCHAR(50) NOT NULL, name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_addresses(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NOT NULL, address_type VARCHAR(20) NOT NULL DEFAULT 'branch', label VARCHAR(190) NULL, name VARCHAR(255) NULL, zip VARCHAR(20) NULL, city VARCHAR(120) NULL, is_default TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_external_ids(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source VARCHAR(30) NOT NULL, external_address_id VARCHAR(190) NULL, customer_id INT UNSIGNED NOT NULL, customer_address_id INT UNSIGNED NULL, source_customer_number VARCHAR(100) NULL, source_customer_name VARCHAR(255) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, valid_from DATE NULL, valid_until DATE NULL, created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, is_customer_flag TINYINT(1) NULL, shippingnet_seen_at DATETIME NULL, shippingnet_missing_since DATETIME NULL, shippingnet_missing_ack_at DATETIME NULL, KEY idx_customer_external_source_customer(source, source_customer_number)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,created_at,updated_at) VALUES(1,'K1','CF Austria GmbH',NOW(),NOW()),(2,'K2','Andere GmbH',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,created_at,updated_at) VALUES(10,1,NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_external_ids(source,customer_id,customer_address_id,source_customer_number,created_at,updated_at) VALUES('translogica',2,NULL,'500',NOW(),NOW()),('shippingnet',2,NULL,'77',NOW(),NOW())");

    // Vor der Migration: ausgeschaltet, bisheriges Verhalten.
    $service = new TranslogicaTenantNumbers($pdo);
    ttnCheck(!$service->enabled(), 'Ohne Migration 527 ausgeschaltet');

    // Migration 527 zweimal (Spalten von 525 sind hier nicht nötig).
    $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/527_translogica_import_foundation.sql');
    foreach ([1, 2] as $_) {
        foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $migration)))) as $statement) $pdo->exec($statement);
    }
    \App\Core\DatabaseSchema::forget($pdo);
    $legacy = $pdo->query("SELECT source, tenant_id FROM customer_external_ids ORDER BY id")->fetchAll();
    ttnCheck((int)$legacy[0]['tenant_id'] === 1 && $legacy[1]['tenant_id'] === null, 'Altbestand TL → Wenzel, andere Quellen ohne Mandant '.json_encode($legacy));
    ttnCheck(\App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'is_billing') && \App\Core\DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'is_billing'), 'is_billing vorhanden');

    $service = new TranslogicaTenantNumbers($pdo);
    ttnCheck($service->enabled() && $service->tenants() === [1 => 'Wenzel', 2 => 'Global Mind', 3 => 'WeCombi'], 'Mandanten mit TL-Firma');
    ttnCheck($service->editableTenants(null, 8) === [1], 'Bestandspfad: nur Bestandsmandant');
    ttnCheck($service->editableTenants(['tenant' => 2], 8) === [2], 'Mandantenkontext: nur eigener Mandant');
    ttnCheck($service->editableTenants(null, 7) === [1, 2, 3], 'Aktiver Sysadmin: alle');
    ttnCheck($service->editableTenants(null, 9) === [1], 'Inaktiver Sysadmin: kein Vollzugriff');

    // Speichern je Mandant, gleiche Nummer in zwei Mandanten am selben Unternehmen erlaubt.
    $service->save(1, null, [1 => '201891', 2 => '201891', 3 => ''], [1, 2, 3], 'CF Austria GmbH', 7);
    $loaded = $service->load(1, null);
    ttnCheck(array_keys($loaded) === [1, 2] && $loaded[1]['source_customer_number'] === '201891' && $loaded[2]['source_customer_number'] === '201891', 'Laden je Mandant '.json_encode($loaded));
    ttnCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_external_ids WHERE source='translogica' AND customer_id=1 AND customer_address_id IS NULL AND is_active=1")->fetchColumn() === 2, 'Zwei Zeilen (Wenzel, Global Mind)');

    // Eindeutigkeit je Mandant: gleiche Nummer bei anderem Unternehmen im selben Mandanten nicht erlaubt, in anderem Mandanten schon.
    $blocked = false;
    try { $service->save(2, null, [2 => '201891'], [2], 'Andere GmbH', 7); } catch (RuntimeException $e) { $blocked = str_starts_with($e->getMessage(), 'Die TL-Kundennummer'); }
    ttnCheck($blocked, 'Gleiche Nummer im selben Mandanten bei anderem Unternehmen abgewiesen');
    $service->save(2, null, [3 => '201891'], [3], 'Andere GmbH', 7);
    ttnCheck(($service->load(2, null)[3]['source_customer_number'] ?? '') === '201891', 'Andere Mandanten unabhängig');

    // Nur änderbare Mandanten werden geschrieben.
    $service->save(1, null, [1 => '999', 2 => '888'], [2], 'CF Austria GmbH', 8);
    $loaded = $service->load(1, null);
    ttnCheck($loaded[1]['source_customer_number'] === '201891' && $loaded[2]['source_customer_number'] === '888', 'Fremder Mandant unverändert '.json_encode($loaded));

    // Leeren deaktiviert nur den eigenen Mandanten; Niederlassung getrennt von der Hauptadresse.
    $service->save(1, null, [2 => ''], [2], 'CF Austria GmbH', 8);
    ttnCheck(array_keys($service->load(1, null)) === [1], 'Leeren nur eigener Mandant');
    $sameTenantBranch = false;
    try { $service->save(1, 10, [1 => '201891'], [1], 'CF Austria GmbH', 8); } catch (RuntimeException $e) { $sameTenantBranch = str_starts_with($e->getMessage(), 'Die TL-Kundennummer'); }
    ttnCheck($sameTenantBranch, 'Gleiche Nummer an zwei Adressen desselben Mandanten abgewiesen');

    // Bisheriges Verhalten ohne Mandant bleibt (z. B. Umsatz-Zuordnung): findet aktive Zeilen aller Mandanten.
    ttnCheck(M::addressMapping($pdo, 'translogica', 1, null) !== null, 'Ohne Mandant: bisheriges Lesen');
    ttnCheck(count(M::mappingsByCustomerNumber($pdo, 'translogica', '201891')) === 2, 'Umsatzsuche über Nummer findet Wenzel- und WeCombi-Zeile');

    // Testlauf: Zuordnung über Nummer UND Mandant.
    $matchMethod = new ReflectionMethod(C::class, 'match');
    $wc = ['tenant_scoped' => true, 'by_tl_no' => ['201891' => [1]], 'by_tl_no_tenant' => [1 => ['201891' => [1]]], 'customers' => [1 => ['name' => 'CF']]];
    $group = ['tenant_id' => 2, 'tl_no' => '201891', 'main' => ['uid' => ''], 'branches' => []];
    $match = $matchMethod->invoke(null, $group, $wc);
    ttnCheck($match['customer_id'] === null && $match['match_type'] === 'none', 'Nummer nur bei Wenzel: Global Mind ohne Treffer '.json_encode($match));
    $group['tenant_id'] = 1;
    $match = $matchMethod->invoke(null, $group, $wc);
    ttnCheck($match['customer_id'] === 1 && $match['match_type'] === 'tl_no', 'Wenzel: Treffer über Nummer + Mandant');
    echo "TL-Nummer je Mandant (MariaDB): Migration 527, Rechte, Speichern/Laden, Eindeutigkeit je Mandant, Leeren, bisheriges Verhalten und Testlauf-Zuordnung geprüft.\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
