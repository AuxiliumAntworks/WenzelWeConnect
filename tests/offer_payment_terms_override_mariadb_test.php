<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Zahlungsziele im Angebot übersteuern – Migration 495 und Speicherweg auf MariaDB 10.11
// (native Prepares, produktive offers-Struktur, Wiederholbarkeit, Sperrzeit, Fingerprint-Stabilität).
// Verbindet sich ausschließlich mit der isolierten lokalen Instanz.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
use App\Database\MigrationRunner;
use App\Services\OfferPaymentTermsService as Terms;
use App\Services\OfferCreationTemplateCatalog as Catalog;

function payOverrideAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
payOverrideAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
payOverrideAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
payOverrideAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');
payOverrideAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');
$pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");

$db = 'weconnect_payment_override_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('SET foreign_key_checks=0');
    $pdo->exec(rtrim(preg_replace('/^--.*$/m', '', (string)file_get_contents(__DIR__.'/fixtures/offers_schema_20261110.sql')), ";\n "));
    // Synthetische Zeilen ohne referenzierte Stammdaten; Fremdschlüssel sind nicht Gegenstand dieses Tests.
    $pdo->exec("INSERT INTO offers (id,tenant_id,offer_number,customer_id,title) VALUES (1,1,'AN-1',10,'Bestand'),(2,1,'AN-2',10,'Zweites')");
    $pdo->exec('SET foreign_key_checks=1');
    $before = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();

    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/495_offer_payment_terms_override.sql');
    // INSTANT-fähig: auf der produktiven Struktur ohne Tabellenumbau (kurze Sperrzeit).
    $instant = preg_replace('/;\s*$/', ', ALGORITHM=INSTANT', trim(implode("\n", MigrationRunner::splitStatements($migration))));
    $pdo->exec($instant);
    foreach ([1, 2] as $_) { foreach (MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    $columns = array_column($pdo->query("SHOW COLUMNS FROM offers LIKE 'payment_override%'")->fetchAll(), 'Type', 'Field');
    payOverrideAssert($columns === ['payment_override_mode'=>'varchar(20)','payment_override_net_days'=>'smallint(5) unsigned','payment_override_invoice_cycle'=>'varchar(120)','payment_override_tiers_json'=>'text'], 'Unexpected columns: '.json_encode($columns));

    // Bestandsdaten unverändert, Standard 'customer', Fingerprint wie vor der Migration.
    $after = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    payOverrideAssert(array_intersect_key($after, $before) === $before, 'Existing offer data changed by migration');
    payOverrideAssert($after['payment_override_mode'] === 'customer' && $after['payment_override_net_days'] === null, 'Unexpected defaults');
    payOverrideAssert(Catalog::snapshotOffer($after) === Catalog::snapshotOffer($before), 'Migration changed the fingerprint of open offer forms');
    payOverrideAssert(Terms::overrideFromRow($after) === null, 'Default row reported an override');

    // Speichern mit nativen Prepares (je Platzhalter genau einmal), wie OfferFormSaveService.
    $values = Terms::overrideFromPost(['payment_override_mode'=>'custom','payment_terms_days'=>'60','invoice_cycle_mode'=>'period','invoice_cycle'=>'monatlich','payment_discount_days'=>['10','20'],'payment_discount_percent'=>['3','1,5']]);
    $parts = []; $params = [':id'=>1];
    foreach ($values as $column=>$value) { $parts[] = $column.'=:'.$column; $params[':'.$column] = $value; }
    $pdo->prepare('UPDATE offers SET '.implode(', ', $parts).', updated_at=NOW() WHERE id=:id')->execute($params);
    $stored = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    payOverrideAssert(Terms::overrideFromRow($stored) === ['payment_terms_days'=>60,'invoice_cycle'=>'monatlich','tiers'=>[['days'=>10,'discount_percent'=>3.0],['days'=>20,'discount_percent'=>1.5]]], 'Stored override did not round-trip: '.json_encode(Terms::overrideFromRow($stored)));
    payOverrideAssert(Catalog::snapshotOffer($stored) !== Catalog::snapshotOffer($after), 'Override change not visible to the conflict fingerprint');
    $snapshot = Terms::formatSnapshot(...[60, 'monatlich', Terms::overrideFromRow($stored)['tiers'], 30, 30, false, true]);
    payOverrideAssert($snapshot['content'] === "Zahlungsbedingungen: 3 % Skonto in 10 Tagen, 1,5 % Skonto in 20 Tagen, netto 60 Tage\nFakturenlauf: monatlich", 'Unexpected PDF text: '.$snapshot['content']);
    $other = $pdo->query('SELECT * FROM offers WHERE id=2')->fetch();
    payOverrideAssert(Terms::overrideFromRow($other) === null, 'Override leaked to another offer');

    // Zurück auf Unternehmensstandard: Werte geleert, Fingerprint wieder wie vor der Migration.
    $values = Terms::overrideFromPost(['payment_override_mode'=>'customer']);
    $parts = []; $params = [':id'=>1];
    foreach ($values as $column=>$value) { $parts[] = $column.'=:'.$column; $params[':'.$column] = $value; }
    $pdo->prepare('UPDATE offers SET '.implode(', ', $parts).' WHERE id=:id')->execute($params);
    $reset = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    unset($reset['updated_at'], $before['updated_at']);
    payOverrideAssert(Catalog::snapshotOffer($reset) === Catalog::snapshotOffer($before), 'Reset did not restore the default fingerprint');
    echo "offer_payment_terms_override_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
