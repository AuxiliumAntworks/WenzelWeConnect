<?php
declare(strict_types=1);

// Nutzerauftrag 26.11.2026: Angebotsvorlagen je Mandant freischalten (Migration 551, OfferBlockTemplateTenantRelease,
// Vorlagenformular, Auswahlstellen). Nur isolierte synthetische MariaDB: Instanz "-servicegroups"
// (bash tools/local-test/service-groups-mariadb.sh start). Keine .env, keine Produktivverbindung.
function trAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function trReject(callable $call, string $message, string $expect = ''): void
{
    try { $call(); } catch (Throwable $e) { trAssert($expect === '' || str_contains($e->getMessage(), $expect), $message.' (Meldung: '.$e->getMessage().')'); return; }
    throw new RuntimeException($message);
}

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Database\MigrationRunner;
use App\Services\OfferBlockTemplateTenantRelease as Release;

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
trAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid
    && trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Datenbank erforderlich.');
$migration = (string)file_get_contents($root.'/_database/migrations/551_offer_block_template_tenant_release.sql');
$runMigration = static function (PDO $pdo) use ($migration): void {
    foreach (MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    DatabaseSchema::forget($pdo);
};
$checks = 0;

// ---------- Teil A: Migration und Dienst (native Prepares wie produktiv) ----------
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
trAssert((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'Keine Socket-Testinstanz.');
$db = 'weconnect_tplrelease_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
    $_ENV['TENANT_OFFER_READS'] = '0';
    foreach ([
        'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
        'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
        'CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))',
        'CREATE TABLE app_tenants(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(32) NOT NULL,name VARCHAR(190) NOT NULL,access_enabled TINYINT(1) NOT NULL DEFAULT 0)',
        'CREATE TABLE offer_blocks(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),is_active INT,sort_order INT DEFAULT 100,deleted_at DATETIME NULL)',
    ] as $sql) $pdo->exec($sql.' ENGINE=InnoDB');
    foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/_database/migrations/033_offer_block_template_sets.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'inactive'); INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(3,1)");
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel Logistics GmbH',1),(2,'globalmind','GlobalMind',1),(3,'wecombi','WeCombi',1)");
    $pdo->exec("DELETE FROM offer_block_template_sets; INSERT INTO offer_block_template_sets(id,name,code,sort_order,is_active) VALUES(1,'Stückgut','stueckgut',10,1),(2,'Intermodal','intermodal',20,1),(3,'Alt','alt',30,0)");
    $rows = $pdo->query('SELECT * FROM offer_block_template_sets ORDER BY id')->fetchAll();

    // A1 Vor der Migration: bisheriges Verhalten.
    trAssert(!Release::ready($pdo) && Release::allows($pdo, 2, 2) && Release::filter($pdo, $rows, 2) === $rows && Release::tenantIds($pdo, 2) === [], 'Vor Migration 551 weicht das Verhalten ab.'); $checks++;
    $pdo->beginTransaction();
    trReject(fn() => Release::save($pdo, 1, 2, false, [2]), 'Speichern vor Migration nicht abgelehnt.', 'Migration 551');
    $pdo->rollBack(); $checks++;

    // A2 Migration zweimal, Bestand bleibt „alle Mandanten“.
    $runMigration($pdo); $runMigration($pdo);
    trAssert(Release::ready($pdo), 'Migration nicht erkannt.');
    trAssert($pdo->query('SELECT GROUP_CONCAT(all_tenants ORDER BY id) FROM offer_block_template_sets')->fetchColumn() === '1,1,1', 'Bestand nicht für alle Mandanten.');
    trAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_block_template_tenants')->fetchColumn() === 0, 'Zuordnungstabelle nicht leer.'); $checks++;
    foreach ([1, 2, 3] as $tenant) trAssert(Release::allows($pdo, 2, $tenant), 'Bestandsvorlage nach Migration gesperrt.');
    $checks++;

    // A3 Rechte: kein Sysadmin, inaktiver Sysadmin, ohne Transaktion.
    trReject(fn() => Release::save($pdo, 1, 2, false, [2]), 'Speichern ohne Transaktion nicht abgelehnt.');
    foreach ([2 => 'Bearbeiter', 3 => 'inaktiver Sysadmin', 0 => 'ohne Benutzer'] as $actor => $label) {
        $pdo->beginTransaction();
        trReject(fn() => Release::save($pdo, $actor, 2, false, [2]), 'Freigabe durch '.$label.' nicht abgelehnt.', 'globale Sysadmins');
        $pdo->rollBack();
    }
    trAssert((int)$pdo->query('SELECT all_tenants FROM offer_block_template_sets WHERE id=2')->fetchColumn() === 1, 'Abgelehnte Freigabe hat Daten verändert.'); $checks++;

    // A4 Validierung: leere Auswahl, unbekannter Mandant.
    $pdo->beginTransaction();
    try { Release::save($pdo, 1, 2, false, []); throw new RuntimeException('Leere Auswahl angenommen.'); }
    catch (App\Services\OfferBlockTemplateFieldException $e) { trAssert($e->field === 'tenant_release', 'Leere Auswahl nicht am Feld gemeldet.'); }
    $pdo->rollBack();
    $pdo->beginTransaction();
    trReject(fn() => Release::save($pdo, 1, 2, false, [2, 99]), 'Unbekannter Mandant angenommen.', 'existiert nicht');
    $pdo->rollBack(); $checks++;

    // A5 Einschränken auf GlobalMind.
    $pdo->beginTransaction();
    $result = Release::save($pdo, 1, 2, false, ['2', 2, 0, -1]);
    $pdo->commit();
    trAssert($result['all_tenants'] === 0 && $result['tenant_ids'] === [2] && $result['before_all_tenants'] === 1 && $result['before_tenant_ids'] === [], 'Rückgabe der Freigabe falsch.');
    trAssert(!Release::allows($pdo, 2, 1) && Release::allows($pdo, 2, 2) && !Release::allows($pdo, 2, 3) && Release::allows($pdo, 1, 3), 'Einschränkung wirkt nicht.'); $checks++;
    $rows = $pdo->query('SELECT * FROM offer_block_template_sets ORDER BY id')->fetchAll();
    trAssert(array_column(Release::filter($pdo, $rows, 1), 'id') === [1, 3] && array_column(Release::filter($pdo, $rows, 2), 'id') === [1, 2, 3], 'Listenfilter falsch.');
    trAssert(Release::tenantCounts($pdo) === [2 => 1] && Release::tenantIds($pdo, 2) === [2], 'Zähler/Zuordnung falsch.');
    trAssert(Release::filter($pdo, [['id' => 2]], 1) === [['id' => 2]], 'Zeilen ohne all_tenants dürfen nicht gefiltert werden (Altabfragen).'); $checks++;
    trReject(fn() => Release::require($pdo, 2, 3), 'require() lässt nicht freigegebene Vorlage zu.', 'nicht freigegeben'); $checks++;

    // A6 Zweiter Mandant dazu, dann wieder „alle“: Einzelzuordnungen werden entfernt.
    $pdo->beginTransaction(); Release::save($pdo, 1, 2, false, [3, 2]); $pdo->commit();
    trAssert(Release::tenantIds($pdo, 2) === [2, 3] && Release::allows($pdo, 2, 3) && !Release::allows($pdo, 2, 1), 'Erweiterung wirkt nicht.');
    $pdo->beginTransaction(); $result = Release::save($pdo, 1, 2, true, [2]); $pdo->commit();
    trAssert($result['tenant_ids'] === [] && Release::tenantIds($pdo, 2) === [] && Release::allows($pdo, 2, 1), 'Zurück auf „alle Mandanten“ wirkt nicht.'); $checks++;

    // A7 Künftiger Mandant: „alle“ gilt automatisch, Einzelfreigabe nicht.
    $pdo->beginTransaction(); Release::save($pdo, 1, 1, false, [1]); $pdo->commit();
    $pdo->exec("INSERT INTO app_tenants(id,code,name) VALUES(4,'neu','Neuer Mandant')");
    trAssert(Release::allows($pdo, 2, 4) && !Release::allows($pdo, 1, 4), 'Künftiger Mandant falsch behandelt.'); $checks++;

    // A8 Rollback und Löschen eines Mandanten.
    $pdo->beginTransaction(); Release::save($pdo, 1, 1, false, [2]); $pdo->rollBack();
    trAssert(Release::tenantIds($pdo, 1) === [1], 'Rollback nicht atomar.');
    $pdo->beginTransaction(); Release::save($pdo, 1, 1, false, [1, 4]); $pdo->commit();
    $pdo->exec('DELETE FROM app_tenants WHERE id=4');
    trAssert(Release::tenantIds($pdo, 1) === [1], 'Zuordnung eines gelöschten Mandanten bleibt stehen.'); $checks++;

    // A9 Auswahlstellen: Mail-Angebotskatalog und Angebotsdetail filtern je Mandant; Optionen Bestandsmandant zuerst.
    $pdo->exec("INSERT INTO offer_blocks(id,code,is_active) VALUES(5,'a',1); DELETE FROM offer_block_template_items; INSERT INTO offer_block_template_items(template_id,block_id,sort_order) VALUES(1,5,10),(2,5,10)");
    $pdo->beginTransaction(); Release::save($pdo, 1, 2, false, [3]); $pdo->commit();
    trAssert(array_keys(App\Services\MailOfferTemplateService::catalog($pdo)) === [1], 'Mailkatalog Bestandsmandant falsch.');
    trAssert(array_keys(App\Services\MailOfferTemplateService::catalog($pdo, 2)) === [], 'Mailkatalog GlobalMind falsch.');
    trAssert(array_keys(App\Services\MailOfferTemplateService::catalog($pdo, 3)) === [2], 'Mailkatalog WeCombi falsch.');
    trReject(fn() => App\Services\MailOfferTemplateService::selected($pdo, ['block_template_id' => 2, 'template_fingerprint' => ''], 1), 'Mail-Angebot übernimmt nicht freigegebene Vorlage.', 'Angebotsvorlage');
    $detail = static fn(?int $tenant): array => array_map('intval', array_column(App\Services\OfferDetailSupplementService::data($pdo, ['id' => 1], $tenant)['tpls'], 'id'));
    trAssert($detail(null) === [1] && $detail(1) === [1] && $detail(3) === [2] && $detail(2) === [], 'Angebotsdetail filtert nicht je Mandant.');
    trAssert(array_column(Release::tenantOptions($pdo), 'name') === ['Wenzel Logistics GmbH', 'GlobalMind', 'WeCombi'], 'Mandantenoptionen falsch sortiert.'); $checks++;
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}

// ---------- Teil B: Vorlagenformular über HTTP (bestehende synthetische Seitenumgebung) ----------
passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/tests/offer_service_groups_mariadb_test.php').' --ui > /dev/null', $setupCode);
trAssert($setupCode === 0, 'Synthetische Vorlagendatenbank konnte nicht vorbereitet werden.');
$uiDb = trim((string)file_get_contents($runtime.'/ui-database'));
trAssert((bool)preg_match('/^weconnect_servicegroups_[a-f0-9]+$/D', $uiDb), 'Keine Testdatenbank.');
$ui = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$uiDb.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$port = random_int(20000, 40000);
$server = null;
$cookie = tempnam(sys_get_temp_dir(), 'tr');
try {
    $ui->exec('ALTER TABLE offer_block_template_sets MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT');
    $ui->exec('CREATE TABLE app_tenants(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(32) NOT NULL,name VARCHAR(190) NOT NULL,access_enabled TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $ui->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel Logistics GmbH',1),(2,'globalmind','GlobalMind <GM>',1),(3,'wecombi','WeCombi',1)");
    $runMigration($ui);
    $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', $root.'/tests/support/offer_service_groups_router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    $request = static function (string $method, string $path, array $post = []) use ($port, $cookie): array {
        $curl = curl_init('http://127.0.0.1:'.$port.$path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie, CURLOPT_FOLLOWLOCATION => false]);
        if ($method === 'POST') { curl_setopt($curl, CURLOPT_POST, true); curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $body = (string)curl_exec($curl);
        return [(int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body, (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL)];
    };
    $tokens = static function (string $html): array {
        preg_match('/name="csrf" value="([^"]+)"/', $html, $c);
        preg_match('/name="service_template_revision" value="([^"]+)"/', $html, $r);
        return ['csrf' => $c[1] ?? '', 'revision' => $r[1] ?? ''];
    };
    for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) usleep(100000);

    // B1 Sysadmin sieht bearbeitbare Freigabe, Standard „alle“, Liste „alle Mandanten“.
    [$status, $html] = $request('GET', '/system/settings/block-templates?edit=1');
    trAssert($status === 200 && str_contains($html, '<legend>Freigegeben für Mandanten</legend>') && str_contains($html, 'name="tenant_release_present" value="1"'), 'Freigabefeld fehlt für Sysadmin.');
    trAssert((bool)preg_match('/name="all_tenants" value="1" checked/', $html) && str_contains($html, 'GlobalMind &lt;GM&gt;') && !preg_match('/name="tenant_ids\[\]" value="\d+" checked/', $html), 'Standardzustand falsch oder nicht escaped.');
    trAssert(str_contains($html, '4 Bausteine · alle Mandanten'), 'Listenhinweis „alle Mandanten“ fehlt.');
    trAssert(strpos($html, 'id="template-description"') < strpos($html, 'Freigegeben für Mandanten') && strpos($html, 'Freigegeben für Mandanten') < strpos($html, 'name="sort_order"'), 'Freigabe steht nicht unter „Beschreibung“.'); $checks++;

    $t = $tokens($html);
    $base = ['csrf' => $t['csrf'], 'action' => 'save_template', 'id' => 1, 'service_groups_present' => 1, 'service_template_revision' => $t['revision'],
        'name' => 'Synthetische Vorlage', 'description' => 'Synthetische Vorlage', 'sort_order' => 100, 'is_active' => 1, 'block_ids' => [2, 5],
        'service_groups' => [3 => ['kind' => 'warehouse', 'title' => 'Mein Lager']], 'service_membership' => [2 => [3], 5 => [3]], 'service_order' => [2 => [3 => 10], 5 => [3 => 20]], 'tenant_release_present' => 1];

    // B2 Keine Auswahl → 422 am Feld, Eingaben bleiben, nichts gespeichert.
    [$status, $html] = $request('POST', '/system/settings/block-templates', $base + ['tenant_ids' => []]);
    trAssert($status === 422 && str_contains($html, 'id="template-tenants" aria-invalid="true" aria-describedby="template-tenants-error"') && str_contains($html, 'data-template-field-error="tenant_release" role="alert">Bitte mindestens einen Mandanten'), 'Leere Mandantenauswahl nicht am Feld gemeldet.');
    trAssert(!preg_match('/name="all_tenants" value="1" checked/', $html), 'Abgewählter Schalter nicht erhalten.');
    trAssert((int)$ui->query('SELECT all_tenants FROM offer_block_template_sets WHERE id=1')->fetchColumn() === 1, 'Abgelehnte Freigabe gespeichert.'); $checks++;

    // B3 Gültig: nur GlobalMind und WeCombi.
    [$status, , $location] = $request('POST', '/system/settings/block-templates', $base + ['tenant_ids' => [2, 3]]);
    trAssert($status === 302 && str_contains($location, 'saved=1'), 'Freigabe nicht gespeichert: '.$status);
    trAssert((int)$ui->query('SELECT all_tenants FROM offer_block_template_sets WHERE id=1')->fetchColumn() === 0 && $ui->query('SELECT GROUP_CONCAT(tenant_id ORDER BY tenant_id) FROM offer_block_template_tenants WHERE template_id=1')->fetchColumn() === '2,3', 'Gespeicherte Freigabe falsch.');
    [$status, $html] = $request('GET', '/system/settings/block-templates?edit=1');
    trAssert(!preg_match('/name="all_tenants" value="1" checked/', $html) && (bool)preg_match('/name="tenant_ids\[\]" value="2" checked/', $html) && (bool)preg_match('/name="tenant_ids\[\]" value="3" checked/', $html) && !preg_match('/name="tenant_ids\[\]" value="1" checked/', $html), 'Gespeicherte Freigabe nicht angezeigt.');
    trAssert(str_contains($html, '2 Bausteine · 2 Mandanten'), 'Listenhinweis „2 Mandanten“ fehlt.'); $checks++;

    // B4 Altes offenes Formular ohne Freigabefeld lässt die Freigabe unverändert.
    $t = $tokens($html);
    $old = $base; unset($old['tenant_release_present']); $old['csrf'] = $t['csrf']; $old['service_template_revision'] = $t['revision']; $old['description'] = 'Altes Formular';
    [$status] = $request('POST', '/system/settings/block-templates', $old);
    trAssert($status === 302 && $ui->query('SELECT GROUP_CONCAT(tenant_id ORDER BY tenant_id) FROM offer_block_template_tenants WHERE template_id=1')->fetchColumn() === '2,3'
        && (int)$ui->query('SELECT all_tenants FROM offer_block_template_sets WHERE id=1')->fetchColumn() === 0, 'Altes Formular hat die Freigabe verändert.'); $checks++;

    // B5 Ohne Sysadmin: nur lesend, eingeschleuste Felder werden abgelehnt.
    // Bearbeiter mit offers.edit (Rolle 2), aber ohne Sysadmin-Rolle.
    $ui->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=1'); $ui->exec('INSERT IGNORE INTO user_roles VALUES(1,2)');
    [$status, $html] = $request('GET', '/system/settings/block-templates?edit=1');
    trAssert($status === 200 && str_contains($html, '<legend>Freigegeben für Mandanten</legend>') && str_contains($html, 'GlobalMind &lt;GM&gt;, WeCombi</div>') && !str_contains($html, 'name="tenant_release_present"') && !str_contains($html, 'name="tenant_ids[]"'), 'Lesende Anzeige für Nicht-Sysadmin falsch.');
    $t = $tokens($html);
    $forged = $base; $forged['csrf'] = $t['csrf']; $forged['service_template_revision'] = $t['revision']; $forged['all_tenants'] = 1;
    [$status, $html] = $request('POST', '/system/settings/block-templates', $forged);
    trAssert($status === 200 && str_contains($html, 'Vorlage konnte nicht gespeichert werden') && str_contains($html, 'nur globale Sysadmins'), 'Eingeschleuste Freigabe nicht abgelehnt.');
    trAssert((int)$ui->query('SELECT all_tenants FROM offer_block_template_sets WHERE id=1')->fetchColumn() === 0 && $ui->query("SELECT description FROM offer_block_template_sets WHERE id=1")->fetchColumn() === 'Altes Formular', 'Abgelehnter Versuch hat Daten verändert.');
    // Speichern ohne Freigabefeld bleibt für Bearbeiter möglich.
    $plain = $old; $plain['csrf'] = $t['csrf']; $plain['service_template_revision'] = $t['revision']; $plain['description'] = 'Bearbeiter';
    [$status] = $request('POST', '/system/settings/block-templates', $plain);
    trAssert($status === 302 && $ui->query('SELECT description FROM offer_block_template_sets WHERE id=1')->fetchColumn() === 'Bearbeiter' && (int)$ui->query('SELECT all_tenants FROM offer_block_template_sets WHERE id=1')->fetchColumn() === 0, 'Bearbeiter kann Vorlage nicht mehr wie bisher speichern.');
    $ui->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=2'); $ui->exec('INSERT INTO user_roles VALUES(1,1)'); $checks++;

    // B6 Neue Vorlage durch Sysadmin direkt eingeschränkt anlegen.
    [, $html] = $request('GET', '/system/settings/block-templates');
    $t = $tokens($html);
    $new = $base; $new['id'] = 0; $new['name'] = 'Nur Wenzel'; $new['code'] = 'nur_wenzel'; $new['csrf'] = $t['csrf']; $new['service_template_revision'] = $t['revision'];
    [$status] = $request('POST', '/system/settings/block-templates', $new + ['tenant_ids' => [1]]);
    $newId = (int)$ui->query("SELECT id FROM offer_block_template_sets WHERE code='nur_wenzel'")->fetchColumn();
    trAssert($status === 302 && $newId > 0 && (int)$ui->query('SELECT all_tenants FROM offer_block_template_sets WHERE id='.$newId)->fetchColumn() === 0
        && $ui->query('SELECT GROUP_CONCAT(tenant_id) FROM offer_block_template_tenants WHERE template_id='.$newId)->fetchColumn() === '1', 'Neue eingeschränkte Vorlage falsch gespeichert.'); $checks++;

    echo "offer_block_template_tenant_release_mariadb_test: OK ({$checks} Prüfgruppen: Migration wiederholbar, Bestand alle, Sysadmin-/Rechteprüfung, Validierung, Filter, künftige Mandanten, Rollback, Mailkatalog, Angebotsdetail, Formular lesend/schreibend, alte Formulare, neue Vorlage)\n";
} finally {
    if ($server) proc_terminate($server);
    @unlink($cookie);
    $ui->exec('DROP DATABASE IF EXISTS `'.$uiDb.'`');
    @unlink($runtime.'/ui-database');
}
