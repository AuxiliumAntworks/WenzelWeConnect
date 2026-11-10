<?php
declare(strict_types=1);
// Decision E1 (09.11.2026): on the previous (legacy owner) offer path an offering company owned by another tenant
// (WeCombi GmbH after its assignment to WeCombi) is neither listed, preselected nor accepted for new selections.
// Registered companies of the legacy owner and unregistered companies stay unchanged. SQLite only.
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
function companyCheck(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
use App\Services\OfferCompanyService as C;

$p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$p->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY, code TEXT); INSERT INTO app_tenants VALUES(1,'wenzel'),(3,'wecombi');
CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY, tenant_id INT); INSERT INTO tenant_operation_primary VALUES(1,1);
CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INT,owner_tenant_id INT);");
// SQLite: create the table directly; inside a transaction ensureSchema() only checks that it exists.
$p->exec('CREATE TABLE offer_companies(id INTEGER PRIMARY KEY, name TEXT, number_prefix TEXT, service_scope TEXT, is_active INT, is_default INT, sort_order INT)');
$p->beginTransaction();
$cols = array_column($p->query('PRAGMA table_info(offer_companies)')->fetchAll(), 'name');
$ins = static function (array $row) use ($p, $cols): void { $row = array_intersect_key($row, array_flip($cols)); $p->prepare('INSERT INTO offer_companies ('.implode(',', array_keys($row)).') VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row)); };
$ins(['id' => 1, 'name' => 'Wenzel Logistics GmbH', 'number_prefix' => 'WEL', 'service_scope' => 'all', 'is_active' => 1, 'is_default' => 1, 'sort_order' => 10]);
$ins(['id' => 2, 'name' => 'WeCombi GmbH', 'number_prefix' => 'WEC', 'service_scope' => 'intermodal', 'is_active' => 1, 'is_default' => 0, 'sort_order' => 20]);
$ins(['id' => 3, 'name' => 'WeCo GmbH', 'number_prefix' => 'WER', 'service_scope' => 'intermodal', 'is_active' => 0, 'is_default' => 0, 'sort_order' => 30]);
$ins(['id' => 4, 'name' => 'Ohne Zuordnung', 'number_prefix' => 'XXX', 'service_scope' => 'all', 'is_active' => 1, 'is_default' => 0, 'sort_order' => 40]);
$p->exec("INSERT INTO tenant_offer_resources VALUES('company',1,1),('company',2,1),('company',3,1)");
$ids = static fn(array $rows): array => array_map(static fn(array $r): int => (int)$r['id'], $rows);

// Before the assignment (production today): unchanged list.
companyCheck($ids(C::legacyPathAll($p, true)) === $ids(C::all($p, true)) && $ids(C::all($p, true)) === [1, 2, 4], 'Unchanged list before the assignment');
companyCheck(C::legacyPathAllows($p, 2), 'WeCombi allowed before the assignment');
// After assigning WeCombi GmbH to WeCombi.
$p->exec("UPDATE tenant_offer_resources SET owner_tenant_id=3 WHERE resource_kind='company' AND resource_id=2");
companyCheck($ids(C::legacyPathAll($p, true)) === [1, 4], 'Legacy list must hide the WeCombi company');
companyCheck($ids(C::legacyPathAll($p, false)) === [1, 3, 4], 'Inactive own company stays in the full list');
companyCheck(!C::legacyPathAllows($p, 2) && C::legacyPathAllows($p, 1) && C::legacyPathAllows($p, 4) && !C::legacyPathAllows($p, 0) && !C::legacyPathAllows($p, 99), 'Single-company rule');
companyCheck($ids(C::all($p, true)) === [1, 2, 4], 'all() (tenant path input) must stay unfiltered');
// Wiring on the previous path.
$form = (string)file_get_contents($root.'/app/Services/OfferFormDataService.php');
companyCheck(str_contains($form, '$offerCompanies=$tenantId===null?OfferCompanyService::legacyPathAll($pdo,true):OfferCompanyService::all($pdo,true);'), 'Form list');
companyCheck(str_contains($form, "if(\$tenantId===null&&\$offerCompanies&&!in_array((int)\$offer['offer_company_id'],array_map('intval',array_column(\$offerCompanies,'id')),true))\$offer['offer_company_id']=(int)\$offerCompanies[0]['id'];"), 'Preselection fallback');
$save = (string)file_get_contents($root.'/app/Services/OfferFormSaveService.php');
companyCheck(str_contains($save, "if(\$tenantId===null&&(\$id<=0||\$offerCompanyChanged)&&!OfferCompanyService::legacyPathAllows(\$pdo,\$offerCompanyId))throw new OfferFormValidationException('offer_company_invalid');"), 'Save check');
companyCheck(str_contains((string)file_get_contents($root.'/app/Services/OfferListPageService.php'), ": OfferCompanyService::legacyPathAll(\$pdo,true),"), 'List filter');
echo "legacy_offer_company_tenant_filter_test OK\n";
