<?php
declare(strict_types=1);

// Microsoft-Anmeldekonto (Nutzerauftrag 09.11.2026): Ein Microsoft-Zugang für das Konto eines weiteren Mandanten
// mit freigegebenem Postfach. Verbindet sich ausschließlich mit der isolierten lokalen Instanz.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});

use App\Auth\AccountLinkService;
use App\Database\MigrationRunner;
use App\Services\MicrosoftLoginService;
use App\Services\UserMicrosoftLoginAccount;
use App\Services\UserMicrosoftLoginAccountException;
use App\Tenancy\TenantDomain;

function msAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function msFails(callable $fn, string $class, string $needle): void {
    try { $fn(); } catch (Throwable $e) {
        msAssert($e instanceof $class, 'Unerwartet '.$e::class.': '.$e->getMessage());
        msAssert(str_contains($e->getMessage(), $needle), 'Falsche Meldung: '.$e->getMessage());
        return;
    }
    throw new RuntimeException($class.' erwartet: '.$needle);
}

$_SESSION = [];
$_ENV['TENANT_WORKSPACE_UI'] = '1';
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
msAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
msAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
msAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');
msAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');
$pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");

$database = 'weconnect_ms_login_account_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(100) NOT NULL, email VARCHAR(190) NOT NULL,
        name VARCHAR(190) NULL, status VARCHAR(20) NOT NULL, m365_email VARCHAR(190) NULL, UNIQUE KEY uq_users_email(email), KEY idx_users_m365_email(m365_email)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY, code VARCHAR(100), name VARCHAR(100))");
    $pdo->exec("CREATE TABLE user_roles(user_id INT UNSIGNED, role_id INT UNSIGNED, PRIMARY KEY(user_id, role_id))");
    $pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY, setting_value TEXT, is_active TINYINT NOT NULL DEFAULT 1)");
    $pdo->exec("INSERT INTO roles VALUES (1,'sysadmin','Sysadmin'),(2,'staff','Mitarbeiter')");
    // 1 Sysadmin ohne Mitgliedschaft; 5/31 dieselbe Person (Wenzel-Konto, WeCombi-Konto mit freigegebenem Postfach);
    // 40 anderer WeCombi-Benutzer; 41 Wenzel-Benutzer ohne Sysadmin-Recht.
    $pdo->exec("INSERT INTO users(id,username,email,name,status,m365_email) VALUES
        (1,'admin','admin@wenzel.test','Admin','active','admin@wenzel.test'),
        (5,'agoedl','a.goedl@wenzel.test','Anja Wenzel','active','a.goedl@wenzel.test'),
        (31,'a.goedl@wecombi.test','a.goedl@wecombi.test','Anja WeCombi','active',NULL),
        (40,'other','other@wecombi.test','Andere WeCombi','active',NULL),
        (41,'staff','staff@wenzel.test','Mitarbeiter Wenzel','active','staff@wenzel.test')");
    $pdo->exec('INSERT INTO user_roles VALUES (1,1),(41,2)');
    foreach (['tenant-foundation.sql','tenant-workspace.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $pdo->exec("UPDATE app_tenants SET access_enabled=1");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wenzel.test' WHERE code='wenzel'");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.gm.test' WHERE code='globalmind'");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wecombi.test' WHERE code='wecombi'");
    $pdo->exec('INSERT INTO tenant_workspace_releases SELECT id,1 FROM app_tenants');
    $ids = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $member = $pdo->prepare("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES (?,?,'active')");
    foreach ([[5,'wenzel'],[31,'wecombi'],[40,'wecombi'],[41,'wenzel']] as [$user, $code]) { $member->execute([$user, (int)$ids[$code]]); }
    TenantDomain::forget();
    // Wie produktiv (09.11.2026 gelesen): Einstiegsdomains nur über app_tenants.entry_domain, nicht in tenant_domains.
    msAssert(TenantDomain::tenants('weconnect.wecombi.test', false, $pdo) === ['wecombi'], 'WeCombi-Domain nicht zugeordnet');
    msAssert(TenantDomain::tenants('weconnect.wenzel.test', false, $pdo) === ['wenzel'], 'Wenzel-Domain nicht zugeordnet');

    $wecombi = ['HTTP_HOST' => 'weconnect.wecombi.test'];
    $wenzel = ['HTTP_HOST' => 'weconnect.wenzel.test'];
    $find = static fn(string $email, array $server): ?int => ($u = MicrosoftLoginService::findUserByEmail($pdo, $email, $server)) ? (int)$u['id'] : null;
    $saveField = static function(int $actor, int $target, string $expected, ?string $value) use ($pdo): ?array {
        $pdo->beginTransaction();
        try { $change = UserMicrosoftLoginAccount::save($pdo, $actor, $target, $expected, $value); $pdo->commit(); return $change; }
        catch (Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    };

    // Ausgangslage (Produktivbefund): Der Wenzel-Zugang findet nur das Wenzel-Konto, auch auf der WeCombi-Domain.
    msAssert($find('a.goedl@wenzel.test', $wecombi) === 5, 'Ohne Zuordnung muss weiterhin das Wenzel-Konto gefunden werden');
    msAssert($find('A.Goedl@Wenzel.test ', $wenzel) === 5, 'Groß-/Kleinschreibung und Leerzeichen');
    msAssert($find('other@wecombi.test', $wecombi) === 40 && $find('unbekannt@wecombi.test', $wecombi) === null, 'Einzeltreffer unverändert');
    msAssert(!\App\Tenancy\TenantLoginAccess::allows($pdo, 5, $wecombi), 'Wenzel-Konto darf auf der WeCombi-Domain nicht zugelassen sein');

    // Feld: Eingabeprüfung.
    msAssert(UserMicrosoftLoginAccount::normalize($pdo, '  ') === null, 'Leer muss null ergeben');
    msAssert(UserMicrosoftLoginAccount::normalize($pdo, ' A.Goedl@Wenzel.test ') === 'a.goedl@wenzel.test', 'Normalisierung');
    msFails(fn() => UserMicrosoftLoginAccount::normalize($pdo, 'kein-mail'), UserMicrosoftLoginAccountException::class, 'gültige E-Mail-Adresse');
    msFails(fn() => UserMicrosoftLoginAccount::normalize($pdo, ['x']), UserMicrosoftLoginAccountException::class, 'Ungültiges');
    $pdo->exec("INSERT INTO offer_settings VALUES ('auth_m365_allowed_domains','wenzel.test',1)");
    msFails(fn() => UserMicrosoftLoginAccount::normalize($pdo, 'x@fremd.test'), UserMicrosoftLoginAccountException::class, 'nicht freigegeben');
    msAssert(UserMicrosoftLoginAccount::normalize($pdo, 'x@wenzel.test') === 'x@wenzel.test', 'Freigegebene Domain abgelehnt');

    // Bearbeiten nur durch aktive Sysadmins, mit Versionsschutz und ohne Transaktion verboten.
    msFails(fn() => UserMicrosoftLoginAccount::save($pdo, 1, 31, '', 'a.goedl@wenzel.test'), LogicException::class, 'Transaktion');
    msFails(fn() => $saveField(41, 31, '', 'a.goedl@wenzel.test'), DomainException::class, 'nur Sysadmins');
    msFails(fn() => $saveField(31, 31, '', 'a.goedl@wenzel.test'), DomainException::class, 'nur Sysadmins');
    msFails(fn() => $saveField(1, 31, 'veraltet@wenzel.test', 'a.goedl@wenzel.test'), UserMicrosoftLoginAccountException::class, 'inzwischen geändert');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    msFails(fn() => $saveField(1, 31, '', 'a.goedl@wenzel.test'), DomainException::class, 'nur Sysadmins');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    msAssert($pdo->query('SELECT m365_email FROM users WHERE id=31')->fetchColumn() === null, 'Abgelehnte Speicherung hat geschrieben');

    $change = $saveField(1, 31, '', 'a.goedl@wenzel.test');
    msAssert($change === ['before' => '', 'after' => 'a.goedl@wenzel.test'], 'Änderung: '.json_encode($change));
    msAssert($saveField(1, 31, 'a.goedl@wenzel.test', 'a.goedl@wenzel.test') === null, 'Unveränderter Wert muss ohne Änderung bleiben');

    // Anmeldung: dieselbe Microsoft-Adresse führt je Domain zum Konto des Mandanten.
    msAssert($find('a.goedl@wenzel.test', $wecombi) === 31, 'WeCombi-Domain muss das WeCombi-Konto liefern');
    msAssert($find('a.goedl@wenzel.test', $wenzel) === 5, 'Wenzel-Domain muss das Wenzel-Konto liefern');
    msAssert($find('a.goedl@wenzel.test', ['HTTP_HOST' => 'unbekannt.test']) === 5, 'Fremde Domain: eigenes Konto (Anmeldung wird danach abgelehnt)');
    msAssert($find('a.goedl@wenzel.test', []) === 5, 'Ohne Domain: eigenes Konto');
    msAssert($find('a.goedl@wecombi.test', $wecombi) === 31, 'Postfachadresse selbst bleibt dem WeCombi-Konto zugeordnet');
    // Gesperrtes WeCombi-Konto wird nicht gewählt.
    $pdo->exec("UPDATE users SET status='locked' WHERE id=31");
    msAssert($find('a.goedl@wenzel.test', $wecombi) === 5, 'Gesperrtes Konto darf nicht gewählt werden');
    $pdo->exec("UPDATE users SET status='active' WHERE id=31");
    // Entzogene Mitgliedschaft: WeCombi-Konto nicht mehr zugelassen, eigenes Konto wird gewählt (Anmeldung danach abgelehnt).
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=31");
    msAssert($find('a.goedl@wenzel.test', $wecombi) === 5, 'Konto ohne Mitgliedschaft darf nicht gewählt werden');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=31");

    // Eindeutigkeit je Mandant: zweites WeCombi-Konto mit derselben Adresse wird abgelehnt.
    msFails(fn() => $saveField(1, 40, '', 'a.goedl@wenzel.test'), UserMicrosoftLoginAccountException::class, 'im selben Mandanten bereits dem Benutzer Anja WeCombi');
    msFails(fn() => $saveField(1, 41, 'staff@wenzel.test', 'a.goedl@wenzel.test'), UserMicrosoftLoginAccountException::class, 'Anja Wenzel');
    msAssert($pdo->query('SELECT m365_email FROM users WHERE id=40')->fetchColumn() === null, 'Abgelehnte Eindeutigkeit hat geschrieben');
    // Sysadmin ohne Mitgliedschaft prüft gegen alle aktiven Konten.
    msFails(fn() => $saveField(1, 1, 'admin@wenzel.test', 'other@wecombi.test'), UserMicrosoftLoginAccountException::class, 'Andere WeCombi');

    // Mehrdeutig (Altbestand/direkt gesetzt): keine willkürliche Auswahl.
    $pdo->exec("UPDATE users SET m365_email='a.goedl@wenzel.test' WHERE id=40");
    msFails(fn() => $find('a.goedl@wenzel.test', $wecombi), RuntimeException::class, 'mehrere Benutzer');
    msAssert($find('a.goedl@wenzel.test', $wenzel) === 5, 'Wenzel-Domain bleibt eindeutig');
    $pdo->exec("UPDATE users SET m365_email=NULL WHERE id=40");

    // Leeren setzt NULL.
    msAssert($saveField(1, 31, 'a.goedl@wenzel.test', null) === ['before' => 'a.goedl@wenzel.test', 'after' => ''], 'Leeren');
    msAssert($pdo->query('SELECT m365_email FROM users WHERE id=31')->fetchColumn() === null, 'Leeren muss NULL speichern');
    msAssert($find('a.goedl@wenzel.test', $wecombi) === 5, 'Nach dem Leeren wieder bisheriges Verhalten');
    $saveField(1, 31, '', 'a.goedl@wenzel.test');

    // Kontowechsel: Bei Microsoft-Anmeldung wird das Microsoft-Anmeldekonto vorausgewählt.
    foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/492_user_account_links.sql')) as $sql) { $pdo->exec($sql); }
    \App\Core\DatabaseSchema::forget($pdo);
    $links = new AccountLinkService($pdo);
    $url = $links->start(5, $links->hostTenant('weconnect.wenzel.test'), (int)$ids['wecombi']);
    $links->confirm(31, $links->hostTenant('weconnect.wecombi.test'), substr($url, strpos($url, 'token=') + 6));
    AccountLinkService::forgetLinked();
    $target = $links->linked(5, (int)$ids['wenzel']);
    msAssert(count($target) === 1 && $target[0]['url'] === 'https://weconnect.wecombi.test/system/account-links/open?login_hint=a.goedl%40wecombi.test', 'Ohne Microsoft-Anmeldung: Kontoadresse; '.json_encode($target));
    $pdo->exec("INSERT INTO offer_settings VALUES ('auth_m365_enabled','1',1)");
    AccountLinkService::forgetLinked();
    $target = $links->linked(5, (int)$ids['wenzel']);
    msAssert($target[0]['url'] === 'https://weconnect.wecombi.test/system/account-links/open?login_hint=a.goedl%40wenzel.test', 'Mit Microsoft-Anmeldung: Anmeldekonto; '.json_encode($target));
    AccountLinkService::forgetLinked();
    $back = $links->linked(31, (int)$ids['wecombi']);
    msAssert($back[0]['url'] === 'https://weconnect.wenzel.test/system/account-links/open?login_hint=a.goedl%40wenzel.test', 'Rückweg: '.json_encode($back));

    echo "microsoft_login_account_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
