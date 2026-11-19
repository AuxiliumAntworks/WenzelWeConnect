<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = file_get_contents($root.'/app/Services/OfferSalesAssignmentService.php');
$formData = file_get_contents($root.'/app/Services/OfferFormDataService.php');
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$routes = file_get_contents($root.'/app/Http/routes.php');
$view = file_get_contents($root.'/app/Views/offers/index.php');
$form = file_get_contents($root.'/app/Views/offers/form.php');
$js = file_get_contents($root.'/public/assets/admin/offer-create-livesearch.js');

foreach ([$service,$formData,$controller,$routes,$view,$form,$js] as $source) {
    if (!is_string($source)) { throw new RuntimeException('offer default sales source unavailable'); }
}
foreach (['NOT EXISTS (','assignment_role="sales"','default_sales_contact_id','OfferContactRoleService::isValid','beginTransaction','without_default'] as $needle) {
    if (!str_contains($service, $needle)) { throw new RuntimeException('safe sales backfill missing: '.$needle); }
}
if (!str_contains($formData, '$default=$customerDefault?:')) {
    throw new RuntimeException('customer sales default must take precedence for new offers');
}
foreach (['assignDefaultSalesContacts','OfferSalesAssignmentService','offer.sales_defaults.assigned','csrf_check'] as $needle) {
    if (!str_contains($controller, $needle)) { throw new RuntimeException('superadmin sales action missing: '.$needle); }
}
// Paket C-II-d, D8 (12.11.2026): route via the tenant controller; outside the offer mode it delegates to the previous action.
$tenantController = file_get_contents($root.'/app/Http/Controller/TenantOfferSalesDefaultsController.php');
if (!str_contains($routes, "'/system/offers/assign-default-sales', [\\App\\Http\\Controller\\TenantOfferSalesDefaultsController::class, 'apply'], 'offers.edit', tenantReady: true")
    || !is_string($tenantController) || !str_contains($tenantController, '->assignDefaultSalesContacts()') || !str_contains($tenantController, 'SalesAssignmentPolicy::canManage()')) {
    throw new RuntimeException('sales backfill route must be declarative and superadmin-only');
}
foreach (['SalesAssignmentPolicy::canManage','Kundenbetreuer übernehmen','Bestehende aktive Zuordnungen bleiben unverändert'] as $needle) {
    if (!str_contains($view, $needle)) { throw new RuntimeException('superadmin list action missing: '.$needle); }
}
foreach (['data-offer-id','data-offer-contact-role'] as $needle) {
    if (!str_contains($form, $needle)) { throw new RuntimeException('offer form sales default hook missing: '.$needle); }
}
foreach (['applyCustomerDefaultSales','defaultSalesContactId','data-offer-contact-role="sales"'] as $needle) {
    if (!str_contains($js, $needle)) { throw new RuntimeException('live customer sales default missing: '.$needle); }
}

$testPdo = new PDO('sqlite::memory:');
$testPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function db_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=:name");
    $stmt->execute([':name'=>$table]);
    return (bool)$stmt->fetchColumn();
}
function db_column_exists(string $table, string $column): bool
{
    global $testPdo;
    foreach ($testPdo->query('PRAGMA table_info('.$table.')')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        if ((string)($row['name'] ?? '') === $column) { return true; }
    }
    return false;
}

$testPdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY,default_sales_contact_id INTEGER NULL)');
$testPdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY,customer_id INTEGER NOT NULL)');
$testPdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY,is_active INTEGER NOT NULL,is_sales INTEGER NOT NULL)');
$testPdo->exec('CREATE TABLE offer_contact_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER NOT NULL,contact_id INTEGER NOT NULL,assignment_role TEXT NOT NULL,sort_order INTEGER NOT NULL DEFAULT 100,show_on_offer INTEGER NOT NULL DEFAULT 1,show_on_pdf INTEGER NOT NULL DEFAULT 1,created_at TEXT NULL,UNIQUE(offer_id,contact_id,assignment_role))');
$testPdo->exec('INSERT INTO wenzel_contacts (id,is_active,is_sales) VALUES (10,1,1),(11,1,1),(12,0,1)');
$testPdo->exec('INSERT INTO customers (id,default_sales_contact_id) VALUES (1,10),(2,10),(3,NULL),(4,12)');
$testPdo->exec('INSERT INTO offers (id,customer_id) VALUES (101,1),(102,2),(103,3),(104,4),(105,1)');
$testPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role) VALUES (102,11,'sales'),(105,12,'sales')");

require_once $root.'/app/bootstrap.php';
$result = (new App\Services\OfferSalesAssignmentService())->assignCustomerDefaultsToOffersWithoutSales($testPdo);
if ($result !== ['missing'=>4,'assigned'=>2,'without_default'=>2]) {
    throw new RuntimeException('unexpected sales backfill result: '.json_encode($result));
}
$assigned = $testPdo->query("SELECT offer_id,contact_id FROM offer_contact_assignments WHERE assignment_role='sales' ORDER BY offer_id,contact_id")->fetchAll(PDO::FETCH_NUM);
if ($assigned !== [[101,10],[102,11],[105,10],[105,12]]) {
    throw new RuntimeException('sales assignments were overwritten or not added safely: '.json_encode($assigned));
}

echo "offer default sales backfill test passed\n";
