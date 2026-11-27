<?php
declare(strict_types=1);
// Nutzerauftrag 26.11.2026: Vorbelegung neuer Angebote je Benutzer und Mandant (Migration 554, Profil, Formular).
// Läuft nur gegen eine isolierte, synthetische MariaDB (Socket, instance-marker) und klont deren Schema in eine
// zufällige Testdatenbank. Umgebung: UOD_RUNTIME (Standard /private/tmp/weconnect-mariadb-<uid>), UOD_SOURCE
// (Standard: Datenbank aus /private/tmp/weconnect-web-<uid>/ready.json).
require __DIR__.'/../app/bootstrap.php';
use App\Services\{OfferFormDataService,UserOfferDefaultsService};

$currentUser = 0;
function current_user_id(): int { return $GLOBALS['currentUser']; }
function current_user_is_superadmin(): bool { return false; }
function uodCheck(bool $ok, string $why): void { if (!$ok) throw new RuntimeException($why); }

$uid = posix_geteuid();
$runtime = getenv('UOD_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
uodCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid && trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Only isolated synthetic runtime allowed');
$source = getenv('UOD_SOURCE') ?: (string)(json_decode((string)@file_get_contents('/private/tmp/weconnect-web-'.$uid.'/ready.json'), true)['database'] ?? '');
uodCheck(preg_match('/^(weconnect|wc)_[a-z0-9_]+$/D', $source) === 1, 'Synthetic source database required');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
uodCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$db = 'weconnect_uod_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
$checks = 0;
try {
    foreach ($pdo->query('SHOW FULL TABLES FROM `'.$source.'` WHERE Table_type=\'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM) as [$table]) {
        uodCheck(preg_match('/^[a-zA-Z0-9_]+$/D', $table) === 1, 'Unexpected table name');
        $pdo->exec('CREATE TABLE `'.$db.'`.`'.$table.'` LIKE `'.$source.'`.`'.$table.'`');
        $columns = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema=? AND table_name=? AND extra NOT LIKE '%GENERATED%' AND extra NOT IN ('VIRTUAL','PERSISTENT','STORED') ORDER BY ordinal_position");
        $columns->execute([$source, $table]);
        $list = implode(',', array_map(static fn(string $c): string => '`'.$c.'`', $columns->fetchAll(PDO::FETCH_COLUMN)));
        $pdo->exec('INSERT INTO `'.$db.'`.`'.$table.'` ('.$list.') SELECT '.$list.' FROM `'.$source.'`.`'.$table.'`');
    }
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $_ENV['APP_ENV'] = 'local'; $_ENV['TENANT_OFFER_READS'] = '0'; $_SESSION = [];

    // Migration: anwendbar und wiederholbar.
    $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/554_user_offer_defaults.sql');
    $pdo->exec($migration); $pdo->exec($migration);
    App\Core\DatabaseSchema::forget($pdo);
    uodCheck(UserOfferDefaultsService::ready($pdo), 'Table missing after migration'); $checks++;

    $legacy = App\Tenancy\TenantLegacyOwner::id($pdo);
    $tenant = (int)$pdo->query("SELECT id FROM app_tenants WHERE id<>".$legacy." ORDER BY id LIMIT 1")->fetchColumn();
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->prepare("INSERT IGNORE INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES(?,'offers','UOD','{prefix}{yy}-{number:5}',1)")->execute([$tenant]);
    $contact = static function (string $name, int $processor, int $sales, string $function) use ($pdo): int {
        $pdo->prepare('INSERT INTO wenzel_contacts(name,first_name,last_name,function_title,email,is_sales,is_processor,is_active,created_at,updated_at) VALUES(?,?,?,?,?,?,?,1,NOW(),NOW())')
            ->execute([$name, explode(' ', $name)[0], explode(' ', $name)[1], $function, strtolower(str_replace(' ', '.', $name)).'@example.invalid', $sales, $processor]);
        return (int)$pdo->lastInsertId();
    };
    $pdo->exec("INSERT INTO wenzel_contact_roles(code,name,sort_order,is_active,created_at,updated_at) VALUES('dispatcher','Disponent',10,1,NOW(),NOW())");
    $dispatcherRole = (int)$pdo->lastInsertId();
    $klausContact = $contact('Klaus Testperson', 1, 0, 'Disponent');
    $pdo->prepare('UPDATE wenzel_contacts SET role_id=? WHERE id=?')->execute([$dispatcherRole, $klausContact]);
    $otherProcessor = $contact('Anna Kundenstandard', 1, 0, 'Innendienst');
    $pdo->prepare("INSERT INTO users(username,email,name,wenzel_contact_id,password_hash,status,created_at,updated_at) VALUES('uod.klaus','klaus.testperson@example.invalid','Klaus Testperson',?,'x','active',NOW(),NOW())")->execute([$klausContact]);
    $klaus = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO user_tenant_memberships(user_id,tenant_id,status,created_at) VALUES(?,?,'active',NOW()),(?,?,'active',NOW())")->execute([$klaus, $tenant, $klaus, $legacy]);
    $pdo->prepare('INSERT INTO tenant_internal_contacts(tenant_id,contact_id) VALUES(?,?),(?,?)')->execute([$tenant, $klausContact, $tenant, $otherProcessor]);
    $GLOBALS['currentUser'] = $klaus;

    // Zulässige Rollen: Innendienst + Disponent (kein Kundenbetreuer-Kennzeichen, ohne Zuordnungsrecht sowieso nicht).
    uodCheck(UserOfferDefaultsService::allowedRoles($pdo, $klausContact, $tenant, true) === ['processor', 'dispatcher'], 'Allowed roles tenant'); $checks++;
    uodCheck(UserOfferDefaultsService::allowedRoles($pdo, 0, $tenant, true) === [], 'No linked contact = no roles'); $checks++;

    // Ohne Vorbelegung: bisheriges Verhalten im Mandantenpfad.
    $form = static function (?int $tenantId, int $customer = 0) use ($pdo): array {
        $offer = ['offer_number' => '', 'customer_id' => $customer, 'customer_address_id' => 0, 'customer_contact_id' => 0, 'template_id' => 0, 'offer_company_id' => 0, 'title' => '', 'project_name' => '', 'status' => 'draft', 'offer_date' => date('Y-m-d'), 'valid_until' => date('Y-m-d'), 'currency' => 'EUR'];
        return (new OfferFormDataService())->load($pdo, 0, $offer, false, $tenantId);
    };
    $baseline = $form($tenant);
    uodCheck(($baseline['assignedWenzelContacts']['processor'] ?? null) === [] && ($baseline['assignedWenzelContacts']['dispatcher'] ?? null) === [], 'Baseline without defaults must stay empty'); $checks++;
    uodCheck($baseline['contactDefaultsExplicit'] === false && $baseline['contactFunctionPdf'] === ['intro' => true, 'signature' => true, 'contact' => true], 'Baseline PDF state'); $checks++;
    // Wenzel-Pfad ohne Vorbelegung: bestehende Ersteller-Automatik (Benutzerrolle Innendienst) bleibt.
    $pdo->exec("INSERT INTO roles(name,code,is_system,created_at,updated_at) VALUES('Innendienst','processor',0,NOW(),NOW())");
    $pdo->prepare('INSERT INTO user_roles(user_id,role_id) VALUES(?,?)')->execute([$klaus, (int)$pdo->lastInsertId()]);
    $legacyBaseline = $form(null);
    uodCheck($legacyBaseline['assignedWenzelContacts']['processor'] === [$klausContact], 'Legacy author automation without defaults'); $checks++;

    // Profil speichern: nur der aktivierte Mandant erhält einen Datensatz.
    $tenants = [$legacy => ['allowed' => UserOfferDefaultsService::allowedRoles($pdo, $klausContact, $legacy, true)], $tenant => ['allowed' => ['processor', 'dispatcher']]];
    $change = UserOfferDefaultsService::saveProfile($pdo, $klaus, $tenants, [
        $tenant => ['enabled' => '1', 'assign' => ['processor' => '1', 'dispatcher' => '1', 'sales' => '1'], 'pdf' => ['processor' => '1'], 'function' => []],
        $legacy => ['assign' => ['processor' => '1']],
    ]);
    uodCheck(UserOfferDefaultsService::load($pdo, $klaus, $legacy) === null, 'Disabled tenant must not be stored'); $checks++;
    $stored = UserOfferDefaultsService::load($pdo, $klaus, $tenant);
    uodCheck($stored['assign'] === ['processor' => true, 'dispatcher' => true, 'sales' => false], 'Sales not allowed must not be stored'); $checks++;
    uodCheck($stored['pdf_roles']['processor'] === 1 && $stored['pdf_roles']['dispatcher'] === 0 && $stored['pdf_roles']['sales'] === 0 && $stored['pdf_roles']['area_lead'] === 0, 'PDF roles stored'); $checks++;
    uodCheck($stored['function_display'] === ['intro' => false, 'signature' => false, 'contact' => false], 'Functions stored'); $checks++;
    uodCheck(isset($change['after'][$tenant]) && !isset($change['after'][$legacy]), 'Audit change data'); $checks++;

    // Neuanlage im Mandanten: Klaus als Innendienst und Disponent, PDF nur Innendienst, Funktionen aus, ausdrücklich.
    $data = $form($tenant);
    uodCheck($data['assignedWenzelContacts']['processor'] === [$klausContact] && $data['assignedWenzelContacts']['dispatcher'] === [$klausContact], 'Contacts prefilled'); $checks++;
    uodCheck($data['contactPdfRoles']['processor'] === 1 && $data['contactPdfRoles']['dispatcher'] === 0 && $data['contactPdfRoles']['sales'] === 0, 'PDF roles prefilled'); $checks++;
    uodCheck($data['contactDefaultsExplicit'] === true && $data['contactPdfBaseRoles'] === $data['contactPdfRoles'], 'Template change must not reset user PDF roles'); $checks++;
    uodCheck($data['contactFunctionPdf'] === ['intro' => false, 'signature' => false, 'contact' => false], 'Functions prefilled'); $checks++;

    // Kunden-Standard vor Benutzer: Innendienst vom Kunden, Disponent weiterhin vom Benutzer.
    $pdo->exec("INSERT INTO customers(name,main_customer_number,email,status,created_at,updated_at) VALUES('UOD Kunde','UOD-1','kunde@example.invalid','active',NOW(),NOW())");
    $customer = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO customer_tenant_relations(tenant_id,customer_id,status,default_processor_contact_id,created_at,updated_at) VALUES(?,?,\'active\',?,NOW(),NOW())')->execute([$tenant, $customer, $otherProcessor]);
    $data = $form($tenant, $customer);
    uodCheck($data['assignedWenzelContacts']['processor'] === [$otherProcessor] && $data['assignedWenzelContacts']['dispatcher'] === [$klausContact], 'Customer default must win for processor'); $checks++;

    // Bestehendes Angebot (offerId>0) wird nie vorbelegt: forNewOffer wird nur bei Neuanlage geladen.
    uodCheck(UserOfferDefaultsService::forNewOffer($pdo, $klaus, $tenant)['contact_id'] === $klausContact, 'forNewOffer'); $checks++;

    // Bestandsmandant (Wenzel-Pfad, tenantId null): gespeicherte Vorbelegung ohne Innendienst ersetzt die Ersteller-Automatik.
    UserOfferDefaultsService::saveProfile($pdo, $klaus, $tenants, [$legacy => ['enabled' => '1', 'assign' => ['dispatcher' => '1'], 'pdf' => ['processor' => '1', 'dispatcher' => '1'], 'function' => ['intro' => '1']]]);
    $legacyData = $form(null);
    uodCheck($legacyData['assignedWenzelContacts']['processor'] === [], 'Stored legacy defaults replace author automation'); $checks++;
    uodCheck($legacyData['assignedWenzelContacts']['dispatcher'] === [$klausContact], 'Legacy dispatcher prefilled'); $checks++;
    uodCheck($legacyData['contactFunctionPdf'] === ['intro' => true, 'signature' => false, 'contact' => false], 'Legacy functions'); $checks++;
    uodCheck(UserOfferDefaultsService::load($pdo, $klaus, $tenant) === null, 'Tenant disabled on second save'); $checks++;

    // Deaktivieren stellt das bisherige Verhalten wieder her.
    UserOfferDefaultsService::saveProfile($pdo, $klaus, $tenants, []);
    uodCheck((int)$pdo->query('SELECT COUNT(*) FROM user_offer_defaults')->fetchColumn() === 0, 'All defaults removed'); $checks++;
    $after = $form($tenant);
    uodCheck($after['assignedWenzelContacts']['processor'] === [] && $after['contactDefaultsExplicit'] === false, 'Previous behaviour restored'); $checks++;
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
echo "user_offer_defaults_mariadb_test: OK ($checks Prüfungen)\n";
