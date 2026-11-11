<?php
declare(strict_types=1);
// Zwischenblatt-Überschriftgröße je PDF-Vorlage (Nutzerauftrag 10.11.2026): Migration 498 (wiederholt),
// Speichern über den bestehenden Vorlagenweg mit Revision, Rechten, Bausteinbezug und atomarem Audit.
// Nur gegen die socket-only Instanz aus tools/local-test/mariadb.sh, nie gegen Anwendungsdaten.
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required (tools/local-test/mariadb.sh start)');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1) { throw new RuntimeException('Wrong local server'); }

function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function rejects(callable $f, string $message): void { try { $f(); } catch (DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict) { return; } throw new RuntimeException($message); }

$db = 'test_interleaf_template_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30));CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60));CREATE TABLE user_roles(user_id INT,role_id INT);CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(60));CREATE TABLE role_permissions(role_id INT,permission_id INT);
        CREATE TABLE app_tenants(id INT PRIMARY KEY,name VARCHAR(100),access_enabled INT);CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(30));
        CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id));
        CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),group_code VARCHAR(100),block_type VARCHAR(100),config_json TEXT);
        INSERT INTO offer_blocks VALUES(1,'cover.customer','cover','cover',NULL),(2,'intro.signature','intro','intro_text',NULL),(5,'custom.interleaf.logistik','terms','content','{\"editor\":\"interleaf\"}'),(6,'custom.text.hinweis','terms','content','{\"editor\":\"free_text\"}');
        CREATE TABLE offer_templates(id INT PRIMARY KEY,name VARCHAR(100),is_active INT,is_default INT,pdf_layout_key VARCHAR(20),updated_at DATETIME);
        CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME);
        INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'blocked'),(4,'active');INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor');INSERT INTO user_roles VALUES(1,1),(2,2),(3,2);INSERT INTO permissions VALUES(1,'offers.blocks');INSERT INTO role_permissions VALUES(2,1);
        INSERT INTO app_tenants VALUES(1,'Eigen',1),(2,'Fremd',1);INSERT INTO user_tenant_memberships VALUES(2,1,'active'),(3,1,'active');
        INSERT INTO offer_templates VALUES(11,'Jahresofferte',1,0,'annual',NOW()),(12,'Tagespreisofferte',1,0,'daily',NOW()),(14,'Fremde Vorlage',1,0,'daily',NOW());
        INSERT INTO tenant_offer_resources VALUES('template',11,1),('template',12,1),('template',14,2)");
    $pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/417_offer_pdf_template_layout.sql'));
    $settings = new App\Services\OfferPdfTemplateSettings($pdo);
    $layout = App\Services\OfferPdfInterleafLayout::class;
    $get = static fn(int $id): array => $pdo->query('SELECT * FROM offer_templates WHERE id='.$id)->fetch();
    $revisionsBefore = [11=>$settings::revision($get(11)), 12=>$settings::revision($get(12))];
    check(!$settings->interleafReady() && $layout::forOffer($pdo, ['template_id'=>11]) === 28.0, 'Ohne Migration Startwert und keine Pflege');
    rejects(fn() => $settings->save(2, 1, 11, 'separate', $settings::revision($get(11)), 5, interleafTitleSize: 30.0), 'Speichern ohne Migration angenommen');

    // Migration: additiv, wiederholbar, ohne Datenänderung; offene Formulare bleiben gültig.
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/498_offer_pdf_interleaf_title_size.sql');
    $before = [$get(11), $get(12), $get(14)];
    $pdo->exec($migration); $pdo->exec($migration);
    App\Core\DatabaseSchema::forget($pdo);
    $column = $pdo->query("SELECT DATA_TYPE,NUMERIC_PRECISION,NUMERIC_SCALE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_templates' AND COLUMN_NAME='pdf_interleaf_title_size_pt'")->fetch();
    check($column['DATA_TYPE'] === 'decimal' && (int)$column['NUMERIC_PRECISION'] === 4 && (int)$column['NUMERIC_SCALE'] === 1 && $column['IS_NULLABLE'] === 'YES', 'Spaltendefinition: '.json_encode($column));
    foreach ([[11, 0], [12, 1], [14, 2]] as [$id, $index]) {
        $row = $get($id); check($row['pdf_interleaf_title_size_pt'] === null, 'Migration setzt Wert'); unset($row['pdf_interleaf_title_size_pt']);
        check($row === $before[$index], 'Migration ändert Bestandsdaten');
    }
    check($settings->interleafReady(), 'Migration nicht erkannt');
    check($settings::revision($get(11)) === $revisionsBefore[11] && $settings::revision($get(12)) === $revisionsBefore[12], 'Revision offener Formulare geändert');
    check($layout::forOffer($pdo, ['template_id'=>11]) === 28.0 && $layout::forOffer($pdo, ['template_id'=>999]) === 28.0, 'Startwert 28 pt');
    check(array_key_exists('pdf_interleaf_title_size_pt', $settings->rows(2, 1)[0]), 'Vorlagenliste ohne Zwischenblattwert');

    // Speichern im Zwischenblatt-Baustein, je Vorlage getrennt.
    $saved = $settings->save(2, 1, 11, 'separate', $settings::revision($get(11)), 5, interleafTitleSize: 32.5);
    check($layout::forOffer($pdo, ['template_id'=>11]) === 32.5 && $layout::forOffer($pdo, ['template_id'=>12]) === 28.0, 'Wert nur für die gewählte Vorlage');
    check($settings::revision($saved) === $settings::revision($get(11)), 'Antwortrevision weicht vom gespeicherten Stand ab');
    $audit = json_decode((string)$pdo->query("SELECT new_data FROM audit_logs ORDER BY created_at DESC LIMIT 1")->fetchColumn(), true);
    check($audit['interleaf_title_size_before'] === null && $audit['interleaf_title_size_after'] === '32.5' && $audit['tenant_id'] === 1, 'Audit: '.json_encode($audit));
    rejects(fn() => $settings->save(2, 1, 11, 'separate', $revisionsBefore[11], 5, interleafTitleSize: 40.0), 'Veraltetes Formular überschreibt');
    rejects(fn() => $settings->save(2, 1, 12, 'inherit', $settings::revision($get(12)), 2, interleafTitleSize: 40.0), 'Wert im Einleitungsbaustein angenommen');
    rejects(fn() => $settings->save(2, 1, 12, 'inherit', $settings::revision($get(12)), 6, interleafTitleSize: 40.0), 'Wert im Freitextbaustein angenommen');
    rejects(fn() => $settings->save(2, 1, 12, 'inherit', $settings::revision($get(12)), null, interleafTitleSize: 40.0), 'Wert ohne Bausteinbezug angenommen');
    foreach ([11.5, 72.5, 30.25, NAN, INF] as $invalid) {
        rejects(fn() => $settings->save(2, 1, 12, 'inherit', $settings::revision($get(12)), 5, interleafTitleSize: $invalid), 'Ungültige Größe angenommen: '.var_export($invalid, true));
    }
    rejects(fn() => $settings->save(2, 1, 14, 'inherit', $settings::revision($get(14)), 5, interleafTitleSize: 40.0), 'Fremde Vorlage geändert');
    rejects(fn() => $settings->save(3, 1, 12, 'inherit', $settings::revision($get(12)), 5, interleafTitleSize: 40.0), 'Gesperrtes Konto speichert');
    rejects(fn() => $settings->save(4, 1, 12, 'inherit', $settings::revision($get(12)), 5, interleafTitleSize: 40.0), 'Konto ohne Recht speichert');
    $settings->save(1, 1, 14, 'inherit', $settings::revision($get(14)), 5, interleafTitleSize: 72.0);
    check($layout::forOffer($pdo, ['template_id'=>14]) === 72.0, 'Globaler Sysadmin ohne Mitgliedschaft');

    // Andere Vorlagenformulare (Einleitung) erhalten den Wert; erneute Migration setzt nichts zurück.
    $settings->save(2, 1, 11, 'inherit', $settings::revision($get(11)), 2);
    check($layout::forOffer($pdo, ['template_id'=>11]) === 32.5, 'Einleitungsformular löscht Zwischenblattwert');
    $pdo->exec($migration);
    check($layout::forOffer($pdo, ['template_id'=>11]) === 32.5, 'Migration setzt Wert zurück');
    check(App\Services\OfferBlockPdfTemplatePanel::supports($pdo->query('SELECT * FROM offer_blocks WHERE id=5')->fetch())
        && !App\Services\OfferBlockPdfTemplatePanel::supports($pdo->query('SELECT * FROM offer_blocks WHERE id=6')->fetch()), 'Vorlagenreiter nur für Zwischenblatt');

    // Atomar: Auditfehler rollt die Änderung zurück.
    $pdo->exec('RENAME TABLE audit_logs TO audit_logs_hidden');
    try { $settings->save(2, 1, 11, 'inherit', $settings::revision($get(11)), 5, interleafTitleSize: 20.0); throw new RuntimeException('Auditfehler ignoriert'); } catch (PDOException) {}
    $pdo->exec('RENAME TABLE audit_logs_hidden TO audit_logs');
    check($layout::forOffer($pdo, ['template_id'=>11]) === 32.5, 'Rollback bei Auditfehler');
    echo "offer interleaf template settings mariadb test passed\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
