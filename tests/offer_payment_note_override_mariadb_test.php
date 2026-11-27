<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: Zusatztext der Zahlungsbedingungen je Angebot überschreiben – Migration 549 auf
// MariaDB 10.11 (INSTANT, Wiederholbarkeit, Bestandsdaten, Fingerabdruck) sowie Speichern und wirksamer Text.
// Verbindet sich ausschließlich mit der isolierten lokalen Instanz (WC_TEST_MARIADB_RUNTIME oder Standardpfad).
require dirname(__DIR__).'/vendor/autoload.php';
use App\Database\MigrationRunner;
use App\Services\OfferPaymentNoteOverride as Note;
use App\Services\OfferCreationTemplateCatalog as Catalog;
use App\Tenancy\TenantCustomerDefaults;

function noteAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function noteFails(callable $fn, string $type): void { try { $fn(); } catch (Throwable $e) { if ($e instanceof $type) return; throw $e; } throw new RuntimeException('Expected '.$type); }

$uid = posix_geteuid();
$runtime = getenv('WC_TEST_MARIADB_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
noteAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
noteAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
noteAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Server is not the isolated local instance');
noteAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');
// Wie produktiv (Gesamtprüfung 23.11.2026: kein strict mode) und wie offer_payment_terms_override_mariadb_test.
$pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
$run = static function(string $file) use ($pdo): void { foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql) $pdo->exec($sql); };

$db = 'weconnect_payment_note_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('SET foreign_key_checks=0');
    $pdo->exec(rtrim(preg_replace('/^--.*$/m', '', (string)file_get_contents(__DIR__.'/fixtures/offers_schema_20261110.sql')), ";\n "));
    $pdo->exec("INSERT INTO offers (id,tenant_id,offer_number,customer_id,title) VALUES (1,3,'WC-1',10,'WeCombi'),(2,1,'AN-2',10,'Wenzel'),(3,3,'WC-3',10,'WeCombi 2')");
    $pdo->exec('SET foreign_key_checks=1');
    $run('495_offer_payment_terms_override.sql');
    $pdo->exec('CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(30),name VARCHAR(90),access_enabled INT)');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(90) PRIMARY KEY,setting_value VARCHAR(90),is_active INT)');
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(3,'wecombi','WeCombi',1)");
    $run('346_tenant_customer_defaults.sql'); $run('348_customer_default_base.sql'); $run('547_tenant_intro_payment_note.sql');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    App\Core\DatabaseSchema::forget($pdo);
    $defaults = new TenantCustomerDefaults($pdo);
    $wecombiNote = 'Rechnungsversand: ausschließlich elektronisch per Mail';
    noteAssert(!Note::available($pdo) && $defaults->introPaymentNoteForOffer(1) === $wecombiNote && $defaults->introPaymentNoteForOffer(2) === '', 'Pre-549 live text wrong');
    $before = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();

    // INSTANT auf der produktiven Struktur, danach zweimal regulär.
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/549_offer_payment_note_override.sql');
    $alter = array_values(array_filter(MigrationRunner::splitStatements($migration), static fn($sql) => stripos($sql, 'ALTER TABLE') !== false));
    noteAssert(count($alter) === 1, 'Expected exactly one ALTER');
    $pdo->exec(preg_replace('/;?\s*$/', ', ALGORITHM=INSTANT', trim($alter[0])));
    $run('549_offer_payment_note_override.sql'); $run('549_offer_payment_note_override.sql');
    App\Core\DatabaseSchema::forget($pdo);
    $columns = array_column($pdo->query("SHOW COLUMNS FROM offers LIKE 'payment_note%'")->fetchAll(), 'Type', 'Field');
    noteAssert($columns === ['payment_note_mode'=>'varchar(20)','payment_note_text'=>'varchar(255)'], 'Unexpected columns: '.json_encode($columns));
    noteAssert(Note::available($pdo), 'Columns not detected');

    $after = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    noteAssert(array_intersect_key($after, $before) === $before && $after['payment_note_mode'] === 'tenant' && $after['payment_note_text'] === null, 'Existing data or defaults wrong');
    noteAssert(Catalog::snapshotOffer($after) === Catalog::snapshotOffer($before), 'Migration changed the fingerprint of open offer forms');
    noteAssert($defaults->introPaymentNoteForOffer(1) === $wecombiNote && $defaults->introPaymentNoteForOffer(2) === '', 'Default offers lost tenant text');

    // Validierung wie beim Mandantenfeld.
    noteAssert(Note::fromPost([]) === ['payment_note_mode'=>'tenant','payment_note_text'=>null], 'Missing mode default');
    noteAssert(Note::fromPost(['payment_note_mode'=>'tenant','payment_note_text'=>'ignoriert']) === ['payment_note_mode'=>'tenant','payment_note_text'=>null], 'Tenant mode kept text');
    foreach ([['payment_note_mode'=>'x'],['payment_note_mode'=>['custom']],['payment_note_mode'=>'custom','payment_note_text'=>"a\nb"],['payment_note_mode'=>'custom','payment_note_text'=>str_repeat('x',256)],['payment_note_mode'=>'custom','payment_note_text'=>['x']]] as $bad) noteFails(fn() => Note::fromPost($bad), RuntimeException::class);

    $save = static function(int $id, array $post) use ($pdo): void {
        $parts = []; $params = [':id'=>$id];
        foreach (Note::fromPost($post) as $column=>$value) { $parts[] = $column.'=:'.$column; $params[':'.$column] = $value; }
        $pdo->prepare('UPDATE offers SET '.implode(', ', $parts).' WHERE id=:id')->execute($params);
    };
    // Abweichender Text, leerer Text (= keine Zeile), Wenzel-Angebot mit eigenem Text.
    $save(1, ['payment_note_mode'=>'custom','payment_note_text'=>'  Rechnung per Post  ']);
    $save(3, ['payment_note_mode'=>'custom','payment_note_text'=>'']);
    $save(2, ['payment_note_mode'=>'custom','payment_note_text'=>'Nur für Wenzel-Angebot']);
    noteAssert($defaults->introPaymentNoteForOffer(1) === 'Rechnung per Post', 'Custom text not used');
    noteAssert($defaults->introPaymentNoteForOffer(3) === '' && $pdo->query('SELECT payment_note_text FROM offers WHERE id=3')->fetchColumn() === null, 'Empty custom text must suppress the line');
    noteAssert($defaults->introPaymentNoteForOffer(2) === 'Nur für Wenzel-Angebot', 'Tenant without default text cannot override');
    $stored = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    noteAssert(Catalog::snapshotOffer($stored) !== Catalog::snapshotOffer($after), 'Override not visible to the conflict fingerprint');
    noteAssert(Note::resolve($stored, 'Mandant') === 'Rechnung per Post' && Note::resolve(['payment_note_mode'=>'tenant'], ' Mandant ') === 'Mandant' && Note::resolve([], 'Mandant') === 'Mandant', 'Resolve wrong');

    // Zurück auf Mandantenstandard: Text geleert, Fingerabdruck wie vor der Migration, Mandantentext wirkt.
    $save(1, ['payment_note_mode'=>'tenant','payment_note_text'=>'x']);
    $reset = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    noteAssert(Catalog::snapshotOffer($reset) === Catalog::snapshotOffer($before) && $defaults->introPaymentNoteForOffer(1) === $wecombiNote, 'Reset did not restore the default');
    echo "offer_payment_note_override_mariadb_test: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
