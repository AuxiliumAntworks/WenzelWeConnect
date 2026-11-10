<?php
declare(strict_types=1);
// User decision 09.11.2026: catalog tariff sets of the legacy owner (registered to it or unregistered, not imported in
// an offer) are readable by every tenant; imported sets and sets of other tenants stay private; changes stay with the
// owner. Covers TenantOfferResources::permitted/filter and LegacyOfferResourceFilter::scope (tenant path). SQLite only.
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
function tariffCheck(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
use App\Tenancy\{TenantOfferResources, LegacyOfferResourceFilter};

$p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$p->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY, code TEXT); INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'globalmind'),(3,'wecombi');
CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY, tenant_id INT); INSERT INTO tenant_operation_primary VALUES(1,1);
CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INT,owner_tenant_id INT);
CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INT,tenant_id INT);
CREATE TABLE freight_tariff_sets(id INTEGER PRIMARY KEY, name TEXT, matrix_key TEXT);
INSERT INTO freight_tariff_sets VALUES
 (1,'Katalog Wenzel','AT|1|EUR|0-1000'),
 (2,'Katalog neu, ohne Zuordnung','DE|EUR|0-600|2026'),
 (3,'Import Wenzel','offer_import_20260601_x'),
 (4,'Import ohne Zuordnung','offer_import_20260602_y'),
 (5,'Katalog Global Mind','AT|GM'),
 (6,'Import Global Mind','offer_import_20261101_z'),
 (7,'Katalog ohne Schlüssel',NULL),
 (8,'Import WeCombi','offer_import_20261109_w');
INSERT INTO tenant_offer_resources VALUES('tariff',1,1),('tariff',3,1),('tariff',5,2),('tariff',6,2),('tariff',8,3);");
$r = new TenantOfferResources($p);
$expect = [
    1 => [1 => true, 3 => true, 4 => false, 7 => true],
    2 => [1 => true, 2 => true, 3 => false, 4 => false, 5 => true, 6 => true, 7 => true, 8 => false],
    3 => [1 => true, 2 => true, 3 => false, 4 => false, 5 => false, 6 => false, 7 => true, 8 => true],
];
foreach ($expect as $tenant => $sets) foreach ($sets as $id => $ok) tariffCheck($r->permitted($tenant, 'tariff', $id) === $ok, "permitted tenant $tenant set $id");
$all = array_map(static fn(int $id): array => ['id' => $id], range(1, 9));
$ids = static fn(array $rows): array => array_map(static fn(array $row): int => (int)$row['id'], $rows);
tariffCheck($ids($r->filter(3, 'tariff', $all)) === [1, 2, 7, 8], 'filter WeCombi: '.json_encode($ids($r->filter(3, 'tariff', $all))));
tariffCheck($ids($r->filter(2, 'tariff', $all)) === [1, 2, 5, 6, 7], 'filter Global Mind');
tariffCheck(!$r->permitted(99, 'tariff', 1) && $r->filter(99, 'tariff', $all) === [], 'Unknown tenant accepted');
// Explicit grants keep working for private sets.
$p->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',5,3)");
tariffCheck($r->permitted(3, 'tariff', 5), 'Explicit grant lost');
$p->exec('DELETE FROM tenant_offer_resource_grants');
// Tenant-path selection lists (LegacyOfferResourceFilter::scope) use the same rule.
$condition = TenantOfferResources::sharedTariffCondition($p, 's');
$sql = 'SELECT s.id FROM freight_tariff_sets s WHERE 1=1 AND ('
    ."EXISTS(SELECT 1 FROM tenant_offer_resources t WHERE t.resource_kind='tariff' AND t.resource_id=s.id AND t.owner_tenant_id=3) OR ".$condition.') ORDER BY s.id';
tariffCheck(array_map('intval', $p->query($sql)->fetchAll(PDO::FETCH_COLUMN)) === [1, 2, 7, 8], 'Shared condition in list SQL');
$source = (string)file_get_contents($root.'/app/Tenancy/LegacyOfferResourceFilter.php');
tariffCheck(str_contains($source, "if (\$kind === 'tariff') return ' AND ('.\$own.' OR '.TenantOfferResources::sharedTariffCondition(\$pdo, \$alias).')';"), 'Tenant selection lists must use the shared rule');
// Without a determinable legacy owner nothing is shared.
$q = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$q->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY); INSERT INTO app_tenants VALUES(1),(2); CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INT,owner_tenant_id INT); CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INT,tenant_id INT); CREATE TABLE freight_tariff_sets(id INTEGER PRIMARY KEY, matrix_key TEXT); INSERT INTO freight_tariff_sets VALUES(1,'AT'); INSERT INTO tenant_offer_resources VALUES('tariff',1,1)");
tariffCheck(!(new TenantOfferResources($q))->permitted(2, 'tariff', 1), 'Shared without legacy owner');
// Writes stay owner-only (C5): the write check reads the ownership row only.
$gate = (string)file_get_contents($root.'/app/Tenancy/LegacyOfferTenantGate.php');
tariffCheck(str_contains($gate, "SELECT 1 FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=? AND owner_tenant_id=?") && str_contains($gate, 'Gemeinsame Tarifmatrizen sind im aktuellen Mandanten nur lesbar.'), 'Write check must require ownership');
echo "tenant_shared_catalog_tariffs_test OK\n";
