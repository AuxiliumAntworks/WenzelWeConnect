<?php
declare(strict_types=1);
/**
 * 30.11.2026 (PDF-Laufzeit, alle Mandanten): Kalkulationsprüfung und Katalogerfassung des Mandanten-PDF lesen jede
 * Tarifzone/Preiszeile und jede Tariffreigabe je Durchlauf nur einmal. Prüft Abfragezahl, unveränderte Ablehnungen
 * und dass ein Freigabeentzug zwischen zwei Durchläufen derselben Instanz wirkt. Synthetische SQLite-Daten.
 */
require __DIR__.'/../app/bootstrap.php';

use App\Tenancy\TenantOfferCalculationAccess;
use App\Tenancy\TenantOfferPdfCatalogs;

final class LookupCountingStatement extends PDOStatement
{
    protected function __construct() {}
    public function execute(?array $params = null): bool { LookupCountingPdo::$count++; return parent::execute($params); }
}
final class LookupCountingPdo extends PDO
{
    public static int $count = 0;
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        self::$count++;
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}
function lookupAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function lookupFails(callable $fn, string $expected): void
{
    try { $fn(); } catch (DomainException $error) { lookupAssert($error->getMessage() === $expected, 'Meldung: '.$error->getMessage()); return; }
    lookupAssert(false, 'Ablehnung erwartet: '.$expected);
}

$pdo = new LookupCountingPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LookupCountingStatement::class, []]);
foreach ([
    'CREATE TABLE app_tenants(id INTEGER PRIMARY KEY, code TEXT)',
    'CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY, tenant_id INTEGER)',
    'CREATE TABLE freight_tariff_sets(id INTEGER PRIMARY KEY, name TEXT, matrix_key TEXT)',
    'CREATE TABLE freight_tariff_zones(id INTEGER PRIMARY KEY, tariff_set_id INTEGER, name TEXT)',
    'CREATE TABLE freight_tariff_price_rows(id INTEGER PRIMARY KEY, tariff_set_id INTEGER, label TEXT)',
    'CREATE TABLE freight_tariff_prices(id INTEGER PRIMARY KEY, tariff_set_id INTEGER, zone_id INTEGER, price_row_id INTEGER, price TEXT)',
    'CREATE TABLE tenant_offer_resources(resource_kind TEXT, resource_id INTEGER, owner_tenant_id INTEGER)',
    'CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT, resource_id INTEGER, tenant_id INTEGER)',
    "INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'second'),(3,'third')",
    'INSERT INTO tenant_operation_primary VALUES(1,1)',
    // Tarif 10 gehört Mandant 3 und ist Mandant 2 ausdrücklich freigegeben; Tarif 11 gehört nur Mandant 3.
    "INSERT INTO freight_tariff_sets VALUES(10,'Freigegeben','m10'),(11,'Fremd','m11')",
    "INSERT INTO tenant_offer_resources VALUES('tariff',10,3),('tariff',11,3)",
    "INSERT INTO tenant_offer_resource_grants VALUES('tariff',10,2)",
    "INSERT INTO freight_tariff_zones VALUES(1,10,'Z1'),(2,10,'Z2'),(3,10,'Z3'),(4,10,'Z4'),(9,11,'fremd')",
    "INSERT INTO freight_tariff_price_rows VALUES(1,10,'P1'),(2,10,'P2'),(3,10,'P3'),(9,11,'fremd')",
] as $sql) $pdo->exec($sql);
$price = 1;
foreach ([1, 2, 3, 4] as $zone) foreach ([1, 2, 3] as $row) $pdo->exec("INSERT INTO freight_tariff_prices VALUES(".$price++.",10,$zone,$row,'1.00')");

// Angebot mit einer Matrix auf Tarif 10: 60 Zeilen, 600 Zellen über 4 Zonen und 3 Preiszeilen.
$snapshot = ['offer' => ['id' => 1, 'tenant_id' => 2, 'template_id' => null],
    'offer_freight_matrices' => [['id' => 1, 'offer_id' => 1, 'source_tariff_set_id' => 10]],
    'offer_freight_matrix_rows' => [], 'offer_freight_matrix_cells' => []];
for ($r = 1; $r <= 60; $r++) {
    $snapshot['offer_freight_matrix_rows'][] = ['id' => $r, 'offer_matrix_id' => 1, 'price_row_id' => ($r % 3) + 1];
    for ($c = 0; $c < 10; $c++) $snapshot['offer_freight_matrix_cells'][] = ['id' => $r * 100 + $c, 'offer_matrix_id' => 1, 'offer_matrix_row_id' => $r, 'zone_id' => ($c % 4) + 1, 'price_row_id' => ($r % 3) + 1];
}

$calculation = new TenantOfferCalculationAccess($pdo);
LookupCountingPdo::$count = 0;
$calculation->validate(2, $snapshot);
$validateQueries = LookupCountingPdo::$count;
echo "validate: $validateQueries Abfragen für 660 Matrixzeilen/-zellen\n";
lookupAssert($validateQueries <= 20, "validate liest Bezüge mehrfach ($validateQueries Abfragen)");

$pdo->beginTransaction();
LookupCountingPdo::$count = 0;
$catalogs = (new TenantOfferPdfCatalogs($pdo))->capture(2, $snapshot);
$catalogQueries = LookupCountingPdo::$count;
$pdo->commit();
echo "catalogs: $catalogQueries Abfragen\n";
lookupAssert($catalogQueries <= 20, "Katalogerfassung liest Bezüge mehrfach ($catalogQueries Abfragen)");
lookupAssert(array_keys($catalogs['tariff'] ?? []) === [10] && count($catalogs['tariff_children'][10]['zones']) === 4
    && count($catalogs['tariff_children'][10]['price_rows']) === 3 && count($catalogs['tariff_children'][10]['prices']) === 12, 'Katalogstand unvollständig');

// Unveränderte Ablehnungen.
$bad = $snapshot; $bad['offer_freight_matrix_cells'][599]['zone_id'] = 9;
lookupFails(fn() => $calculation->validate(2, $bad), 'Zone oder Preiszeile gehört nicht zum gewählten Tarif.');
$bad = $snapshot; $bad['offer_freight_matrix_cells'][300]['price_row_id'] = 77;
lookupFails(fn() => $calculation->validate(2, $bad), 'Zone oder Preiszeile gehört nicht zum gewählten Tarif.');
$bad = $snapshot; $bad['offer_freight_matrix_cells'][5]['zone_id'] = 77;
$pdo->beginTransaction();
lookupFails(fn() => (new TenantOfferPdfCatalogs($pdo))->capture(2, $bad), 'Tarifbestandteil fehlt.');
$pdo->rollBack();

// Dieselbe Instanz: Freigabeentzug wirkt im nächsten Durchlauf, erneute Freigabe ebenso.
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=10 AND tenant_id=2");
lookupFails(fn() => $calculation->validate(2, $snapshot), 'Kalkulationsgrundlage oder Vorlage ist für diesen Mandanten nicht freigegeben.');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',10,2)");
$calculation->validate(2, $snapshot);
// Zone wechselt zwischen zwei Durchläufen den Tarif: kein veralteter Merker.
$pdo->exec('UPDATE freight_tariff_zones SET tariff_set_id=11 WHERE id=1');
lookupFails(fn() => $calculation->validate(2, $snapshot), 'Zone oder Preiszeile gehört nicht zum gewählten Tarif.');

// Bausteinkontext: innerhalb withOfferBlocksCached() einmal je Angebot, außerhalb unverändert jeder Aufruf frisch.
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
foreach ([
    'CREATE TABLE offer_blocks(id INTEGER PRIMARY KEY, name TEXT, code TEXT, block_type TEXT, config_json TEXT, default_title TEXT, default_data_json TEXT, default_text_align TEXT, structure_area_key TEXT)',
    'CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY, offer_id INTEGER, block_id INTEGER, title TEXT, data_json TEXT, is_enabled INTEGER, sort_order INTEGER, document_sort_order INTEGER, structure_parent_id INTEGER)',
    "INSERT INTO offer_blocks VALUES(1,'Text','text','text','{}','Text','{}','left','general')",
    "INSERT INTO offer_block_instances VALUES(1,7,1,'Erster','{}',1,10,NULL,NULL),(2,7,1,'Zweiter','{}',1,20,NULL,NULL)",
] as $sql) $pdo->exec($sql);
use App\Services\OfferLogisticsContextService as LogisticsContext;
$titles = static fn(array $blocks): array => array_map(static fn(array $b): string => (string)$b['title'], $blocks);
$uncached = LogisticsContext::blocksForOffer(7);
lookupAssert($titles($uncached) === ['Erster', 'Zweiter'], 'Bausteinkontext ohne Zwischenspeicher unvollständig');
LookupCountingPdo::$count = 0; LogisticsContext::blocksForOffer(7); $outsideQueries = LookupCountingPdo::$count;
lookupAssert($outsideQueries > 0, 'Außerhalb des Ablaufs muss jeder Aufruf frisch lesen');
$scoped = LogisticsContext::withOfferBlocksCached(function () use ($titles, $uncached): array {
    $first = LogisticsContext::blocksForOffer(7);
    LookupCountingPdo::$count = 0;
    for ($i = 0; $i < 20; $i++) $again = LogisticsContext::blocksForOffer(7);
    lookupAssert(LookupCountingPdo::$count === 0, 'Innerhalb des Ablaufs erneut gelesen ('.LookupCountingPdo::$count.')');
    lookupAssert($again === $first && $first === $uncached, 'Zwischengespeichertes Ergebnis weicht ab');
    // Verschachtelt: der innere Ablauf nutzt den äußeren Speicher und beendet ihn nicht.
    LogisticsContext::withOfferBlocksCached(static fn() => LogisticsContext::blocksForOffer(7));
    LookupCountingPdo::$count = 0; LogisticsContext::blocksForOffer(7);
    lookupAssert(LookupCountingPdo::$count === 0, 'Innerer Ablauf hat den äußeren Speicher beendet');
    return $first;
});
lookupAssert($titles($scoped) === ['Erster', 'Zweiter'], 'Ergebnis des Ablaufs unvollständig');
$pdo->exec("UPDATE offer_block_instances SET title='Geändert' WHERE id=2");
lookupAssert($titles(LogisticsContext::blocksForOffer(7)) === ['Erster', 'Geändert'], 'Nach dem Ablauf veralteter Bausteinkontext');
try { LogisticsContext::withOfferBlocksCached(static function (): void { LogisticsContext::blocksForOffer(7); throw new RuntimeException('Abbruch'); }); } catch (RuntimeException) {}
$pdo->exec("UPDATE offer_block_instances SET title='Nach Abbruch' WHERE id=2");
lookupAssert($titles(LogisticsContext::blocksForOffer(7)) === ['Erster', 'Nach Abbruch'], 'Nach Ausnahme im Ablauf bleibt der Speicher aktiv');

echo "PASS: PDF-Bezugsprüfung liest Zonen/Preiszeilen/Freigaben je Durchlauf einmal, Ablehnungen und Entzug unverändert; Bausteinkontext nur innerhalb des PDF-Ablaufs wiederverwendet.\n";
