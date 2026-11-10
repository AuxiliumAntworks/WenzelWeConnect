<?php
declare(strict_types=1);

// Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026). Verbindet sich ausschließlich mit der isolierten lokalen Instanz.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});

use App\Auth\AccountLinkService;
use App\Database\MigrationRunner;

function linkAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function linkFails(callable $fn, string $needle): void {
    try { $fn(); } catch (DomainException $e) { linkAssert(str_contains($e->getMessage(), $needle), 'Falsche Meldung: '.$e->getMessage()); return; }
    throw new RuntimeException('DomainException erwartet: '.$needle);
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
linkAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
linkAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
linkAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');
linkAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');

$database = 'weconnect_account_links_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(100) NOT NULL, email VARCHAR(190) NOT NULL, status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES (1,'jk.wenzel','jk@wenzel.test','active'),(2,'jk.wecombi','jk@wecombi.test','active'),(3,'other.wecombi','other@wecombi.test','active'),(4,'locked.wecombi','locked@wecombi.test','locked'),(5,'jk.gm','jk@gm.test','active')");
    foreach (['tenant-foundation.sql','tenant-workspace.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $pdo->exec("UPDATE app_tenants SET access_enabled=1");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wenzel.test' WHERE code='wenzel'");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.gm.test' WHERE code='globalmind'");
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wecombi.test' WHERE code='wecombi'");
    $pdo->exec('INSERT INTO tenant_workspace_releases SELECT id,1 FROM app_tenants');
    $ids = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);

    $service = new AccountLinkService($pdo);
    linkAssert(!$service->available(), 'Vor Migration 492 muss die Funktion inaktiv sein');
    linkAssert($service->linked(1, null) === [], 'Ohne Migration keine Verknüpfungen');

    // Migration 492 zweimal ausführen (Wiederholbarkeit).
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/492_user_account_links.sql');
    for ($run = 0; $run < 2; $run++) { foreach (MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    \App\Core\DatabaseSchema::forget($pdo);
    linkAssert($service->available(), 'Nach Migration 492 aktiv');
    linkAssert($pdo->query('SELECT COUNT(*) FROM users WHERE account_link_logout_at IS NOT NULL')->fetchColumn() == 0, 'Bestandsdaten verändert');

    $wenzel = $service->hostTenant('weconnect.wenzel.test');
    $wecombi = $service->hostTenant('weconnect.wecombi.test');
    $gm = $service->hostTenant('weconnect.gm.test');
    linkAssert($wenzel && $wenzel['code'] === 'wenzel' && $wecombi['code'] === 'wecombi' && $gm['code'] === 'globalmind', 'Domainzuordnung');
    linkAssert($service->hostTenant('unbekannt.test') === null, 'Unbekannte Domain darf keinen Mandanten liefern');

    // Start: Ziel-URL auf der WeCombi-Domain, nur Hash gespeichert.
    $targets = array_column($service->targets(1, $wenzel), 'code');
    linkAssert($targets === ['globalmind', 'wecombi'] || $targets === ['wecombi', 'globalmind'], 'Ziele: '.implode(',', $targets));
    linkFails(fn() => $service->start(1, $wenzel, (int)$ids['wenzel']), 'nicht verknüpft werden');
    $url = $service->start(1, $wenzel, (int)$ids['wecombi']);
    linkAssert(preg_match('~^https://weconnect\.wecombi\.test/system/account-links/confirm\?token=([0-9a-f]{64})$~', $url, $m) === 1, 'Start-URL: '.$url);
    $token = $m[1];
    linkAssert((int)$pdo->query("SELECT COUNT(*) FROM user_account_link_requests WHERE token_hash='".hash('sha256', $token)."'")->fetchColumn() === 1, 'Token-Hash fehlt');
    linkAssert((int)$pdo->query("SELECT COUNT(*) FROM user_account_link_requests WHERE token_hash='".$token."'")->fetchColumn() === 0, 'Klartext-Token gespeichert');

    // Bestätigung nur auf der Zieldomain und mit einem anderen Konto.
    linkAssert($service->pending($token, $wenzel) === null, 'Anfrage auf falscher Domain sichtbar');
    linkAssert(($service->pending($token, $wecombi)['source_username'] ?? '') === 'jk.wenzel', 'Anfrage auf Zieldomain fehlt');
    linkFails(fn() => $service->confirm(2, $wenzel, $token), 'anderen Mandanten');
    linkFails(fn() => $service->confirm(1, $wecombi, $token), 'nicht mit demselben Konto');
    linkFails(fn() => $service->confirm(4, $wecombi, $token), 'nicht aktiv');
    linkFails(fn() => $service->confirm(2, $wecombi, str_repeat('0', 64)), 'abgelaufen');
    $service->confirm(2, $wecombi, $token);
    linkFails(fn() => $service->confirm(3, $wecombi, $token), 'bereits verwendet');

    $fromWenzel = $service->linked(1, (int)$ids['wenzel']);
    linkAssert(count($fromWenzel) === 1 && $fromWenzel[0]['user_id'] === 2 && $fromWenzel[0]['code'] === 'wecombi', 'Verknüpfung aus Wenzel-Sicht');
    linkAssert($fromWenzel[0]['url'] === 'https://weconnect.wecombi.test/system/account-links/open?login_hint=jk%40wecombi.test', 'Wechsel-URL: '.$fromWenzel[0]['url']);
    $fromWecombi = $service->linked(2, (int)$ids['wecombi']);
    linkAssert(count($fromWecombi) === 1 && $fromWecombi[0]['user_id'] === 1, 'Verknüpfung aus WeCombi-Sicht');
    linkAssert($service->linked(3, null) === [], 'Fremdes Konto sieht Verknüpfung');
    linkAssert(!in_array('wecombi', array_column($service->targets(1, $wenzel), 'code'), true), 'Bereits verknüpfter Mandant erneut angeboten');
    linkFails(fn() => $service->start(1, $wenzel, (int)$ids['wecombi']), 'nicht verknüpft werden');

    // Zweites WeCombi-Konto kann nicht in dieselbe Gruppe; Konto in einer Gruppe nicht in eine zweite.
    $url3 = $service->start(3, $wecombi, (int)$ids['wenzel']);
    $token3 = substr($url3, strpos($url3, 'token=') + 6);
    linkFails(fn() => $service->confirm(1, $wenzel, $token3), 'bereits mit anderen Konten');

    // Gesperrtes Konto erscheint nicht als Wechselziel.
    $pdo->exec("UPDATE users SET status='locked' WHERE id=2");
    AccountLinkService::forgetLinked();
    linkAssert($service->linked(1, null) === [], 'Gesperrtes Konto als Wechselziel');
    $pdo->exec("UPDATE users SET status='active' WHERE id=2");
    AccountLinkService::forgetLinked();

    // Drittes Konto (Global Mind) in dieselbe Gruppe.
    $url5 = $service->start(2, $wecombi, (int)$ids['globalmind']);
    $service->confirm(5, $gm, substr($url5, strpos($url5, 'token=') + 6));
    linkAssert(count($service->linked(1, (int)$ids['wenzel'])) === 2, 'Drei Konten: zwei Ziele erwartet');

    // Gemeinsames Abmelden.
    $now = microtime(true);
    linkAssert($service->logoutLinked(1, $now) === 2, 'Abmelden muss beide verknüpften Konten treffen');
    $rows = $pdo->query('SELECT id, account_link_logout_at FROM users ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    linkAssert($rows[1] === null && $rows[2] !== null && $rows[5] !== null && $rows[3] === null, 'Abmeldezeitpunkt falsch gesetzt');
    $user2 = $pdo->query('SELECT * FROM users WHERE id=2')->fetch();
    linkAssert(AccountLinkService::sessionRevoked($user2, [AccountLinkService::SESSION_AUTH_AT => $now - 5]), 'Ältere Sitzung muss enden');
    linkAssert(AccountLinkService::sessionRevoked($user2, []), 'Sitzung ohne Anmeldezeitpunkt muss enden');
    linkAssert(!AccountLinkService::sessionRevoked($user2, [AccountLinkService::SESSION_AUTH_AT => $now + 5]), 'Neue Anmeldung darf nicht enden');
    linkAssert(!AccountLinkService::sessionRevoked($pdo->query('SELECT * FROM users WHERE id=1')->fetch(), []), 'Eigenes Konto ohne Abmeldezeitpunkt');
    linkAssert(!AccountLinkService::sessionRevoked(['id' => 9], []), 'Vor Migration: keine Wirkung');

    // Lösen: aus Dreiergruppe nur das gewählte Konto, danach Zweiergruppe vollständig auflösen.
    linkFails(fn() => $service->unlink(1, 3), 'gehört nicht');
    $service->unlink(1, 5);
    linkAssert(count($service->linked(1, null)) === 1 && $service->linked(5, null) === [], 'Lösen aus Dreiergruppe');
    $service->unlink(2, 1);
    linkAssert($service->linked(1, null) === [] && $service->linked(2, null) === [], 'Zweiergruppe nicht aufgelöst');
    linkAssert((int)$pdo->query('SELECT COUNT(*) FROM user_account_link_groups')->fetchColumn() === 0, 'Leere Gruppe übrig');
    linkAssert($service->logoutLinked(1, microtime(true)) === 0, 'Nach dem Lösen kein gemeinsames Abmelden');
    linkFails(fn() => $service->unlink(1, 2), 'nicht verknüpft');

    // Abgelaufener Code und Begrenzung der Startversuche.
    $urlOld = $service->start(1, $wenzel, (int)$ids['wecombi']);
    $tokenOld = substr($urlOld, strpos($urlOld, 'token=') + 6);
    $pdo->exec("UPDATE user_account_link_requests SET expires_at=NOW(6)-INTERVAL 1 SECOND WHERE token_hash='".hash('sha256', $tokenOld)."'");
    linkAssert($service->pending($tokenOld, $wecombi) === null, 'Abgelaufene Anfrage sichtbar');
    linkFails(fn() => $service->confirm(2, $wecombi, $tokenOld), 'abgelaufen');
    for ($i = (int)$pdo->query('SELECT COUNT(*) FROM user_account_link_requests WHERE source_user_id=1')->fetchColumn(); $i < 10; $i++) { $service->start(1, $wenzel, (int)$ids['wecombi']); }
    linkFails(fn() => $service->start(1, $wenzel, (int)$ids['wecombi']), 'Zu viele');

    // Anmeldehinweis: nur unbedenklicher Text.
    linkAssert(AccountLinkService::loginHint(['login_hint' => 'jk@wecombi.test']) === 'jk@wecombi.test', 'Hinweis');
    foreach (['<script>', 'a b', "x\ny", str_repeat('a', 191), ['x']] as $bad) { linkAssert(AccountLinkService::loginHint(['login_hint' => $bad]) === '', 'Unsicherer Hinweis angenommen'); }
    $session = [];
    AccountLinkService::rememberLoginHint(['login_hint' => 'jk@wecombi.test'], $session);
    linkAssert(AccountLinkService::sessionLoginHint($session) === 'jk@wecombi.test', 'Hinweis in Sitzung');
    AccountLinkService::rememberLoginHint([], $session);
    linkAssert(AccountLinkService::sessionLoginHint($session) === '', 'Hinweis nicht entfernt');
    linkAssert(AccountLinkService::jumpUrl('https://evil.test/x', 'a') === null, 'Ungültige Domain angenommen');

    echo "account_links_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
