<?php
declare(strict_types=1);
// Paket C-II-d d2 (decision D7, 25.11.2026): status analysis in the tenant offer mode. Offers of the working tenant only (tenant
// report scope as for "Angebote nach Typ"), sales filter from the tenant's customer relation; legacy owner keeps the customer
// master data; previous path unchanged. Synthetic SQLite fixture of commercial_status_analysis_test.
require __DIR__.'/support/commercial_status_analysis_bootstrap.php';
use App\Services\CommercialStatusAnalysisService as Analysis;
$assert = static function(bool $condition,string $message): void { if (!$condition) { throw new RuntimeException($message); } };
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("ALTER TABLE offers ADD COLUMN tenant_id INTEGER;
    UPDATE offers SET tenant_id=1 WHERE id IN (1,2,3,4,5);
    UPDATE offers SET tenant_id=3 WHERE id IN (6,7,8,9);
    CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,default_sales_contact_id INTEGER);
    INSERT INTO customer_tenant_relations VALUES(3,2,13),(3,1,11);");
$pdo->exec('PRAGMA query_only=ON');
$input=['from'=>'2026-09-01','to'=>'2026-09-30'];
$scope=static fn(int $tenant, bool $legacy, array $sales): array => ['where'=>['o.tenant_id=:report_tenant'],'params'=>[':report_tenant'=>$tenant],'tenant'=>$tenant,'legacy_owner'=>$legacy,'sales_ids'=>$sales];

// Previous path unchanged: five visible September offers of all tenants.
$assert(Analysis::report($pdo,'offers',Analysis::selection('offers',$input))['total']===5,'Previous path counts all offers');

// Further tenant: only its own offers (7, 8, 9) and its own undated offer (6).
$tenant=Analysis::report($pdo,'offers',Analysis::selection('offers',$input),$scope(3,false,[11,13]));
$assert($tenant['total']===3 && $tenant['missing_date']===1,'Tenant scope restricts offers and undated warning: '.json_encode([$tenant['total'],$tenant['missing_date']]));
$assert(!isset($tenant['customers'][1]),'Offers of another tenant are not listed');

// Sales filter of a further tenant reads the tenant relation (customer 2 → 13), not the master data (customer 2 → 12).
$bySales=Analysis::report($pdo,'offers',Analysis::selection('offers',$input+['sales_contact_id'=>'13']),$scope(3,false,[11,13]));
$assert(array_keys($bySales['customers'])===[2] && $bySales['total']===2 && $bySales['missing_date']===1,'Tenant sales filter uses customer_tenant_relations');
$none=Analysis::report($pdo,'offers',Analysis::selection('offers',$input+['sales_contact_id'=>'11']),$scope(3,false,[11,13]));
$assert($none['total']===0,'Tenant relation of customer 1 has no September offers of the tenant');
try { Analysis::report($pdo,'offers',Analysis::selection('offers',$input+['sales_contact_id'=>'12']),$scope(3,false,[11,13])); throw new LogicException('Foreign sales contact accepted'); }
catch (InvalidArgumentException) {}

// Legacy owner in offer mode: own offers, sales filter from the customer master data as before.
$legacy=Analysis::report($pdo,'offers',Analysis::selection('offers',$input+['sales_contact_id'=>'11']),$scope(1,true,[11,12]));
$assert(array_keys($legacy['customers'])===[1] && $legacy['total']===2,'Legacy owner keeps master-data sales filter within its own offers');

// Tender analysis is not affected by the offer scope.
$assert(Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input))['total']===3,'Tender analysis unchanged');

// GM-5 (28.11.2026): with a working tenant the tender analysis (page and exports) counts only that tenant's tenders.
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec('ALTER TABLE tenders ADD COLUMN tenant_id INTEGER; UPDATE tenders SET tenant_id=1; UPDATE tenders SET tenant_id=3 WHERE id=(SELECT MIN(id) FROM tenders WHERE created_at>=\'2026-09-01\' AND created_at<\'2026-10-01\')');
$pdo->exec('PRAGMA query_only=ON');
$context=static function(?int $tenant): void {
    $class=new ReflectionClass(\App\Tenancy\TenantRequestContext::class);
    $class->setStaticPropertyValue('memo',$tenant===null?null:['tenant'=>$tenant,'name'=>'T'.$tenant,'legacy_owner'=>$tenant===1,'areas'=>[]]);
    $class->setStaticPropertyValue('resolved',true);
};
$context(1);
$own=Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input));
$assert($own['total']===2,'Legacy owner sees only its own tenders: '.$own['total']);
$context(3);
$assert(Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input))['total']===1,'Further tenant sees only its own tender');
$context(null);
$assert(Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input))['total']===3,'Without working tenant unchanged');

// GM-5 (28.11.2026, 11.2): tender analysis in the tenant path uses the tender list scope (tenant, read right, trash) and,
// for further tenants, the sales filter of their customer relation (customer 2 → 13 for tenant 3).
$tenderScope=static fn(int $tenant,bool $legacy,array $sales,string $read='1=1'): array => ['where'=>['t.tenant_id=:tender_report_tenant',$read],'params'=>[':tender_report_tenant'=>$tenant],'tenant'=>$tenant,'legacy_owner'=>$legacy,'sales_ids'=>$sales,'sales_options'=>[]];
$context(3);
$scoped=Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input),$tenderScope(3,false,[11,13]));
$assert($scoped['total']===1,'Tenant scope counts only the tenant tenders: '.$scoped['total']);
$assert(Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input),$tenderScope(3,false,[11,13],'1=0'))['total']===0,'Read right of the list applies');
$context(1);
$assert(Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input),$tenderScope(1,true,[11,12]))['total']===2,'Legacy owner tender scope');
$context(null);
foreach (["'/system/tenders/analysis', [\\App\\Http\\Controller\\CommercialStatusAnalysisController::class, 'tenders'], ['tenders.view','tenders.analytics'], tenantReady: true);",
    "'/system/tenders/analysis/kunden.xlsx', [\\App\\Http\\Controller\\CommercialStatusAnalysisController::class, 'exportTenderCustomers'], ['tenders.view','tenders.analytics'], tenantReady: true);",
    "'/system/tenders/analysis/kategorien.xlsx', [\\App\\Http\\Controller\\CommercialStatusAnalysisController::class, 'exportTenderCategories'], ['tenders.view','tenders.analytics'], tenantReady: true);"] as $route)
    $assert(str_contains((string)file_get_contents(__DIR__.'/../app/Http/routes.php'),$route),'Tender analysis route tenant-ready: '.$route);
$controllerSource=(string)file_get_contents(__DIR__.'/../app/Http/Controller/CommercialStatusAnalysisController.php');
$assert(str_contains($controllerSource,"TenantScopeReadFilter::forUser((int)\$context['actor'], \$tenant, 'tenders', 'tender_report_')") && str_contains($controllerSource,'TenantTenderTrash::activeSql($pdo)') && str_contains($controllerSource,'TenderCategoryExportService::create($pdo, $_GET, $customers, $tenderScope)'),'Page and exports use the tender list scope');

// Routes and list buttons (D7).
$routes=(string)file_get_contents(__DIR__.'/../app/Http/routes.php');
$assert(str_contains($routes,"\$router->get('/system/offers/analysis', [\\App\\Http\\Controller\\CommercialStatusAnalysisController::class, 'offers'], ['offers.view','offers.analytics'], tenantReady: true);"),'Analysis route tenant-ready with unchanged permissions');
$list=(string)file_get_contents(__DIR__.'/../app/Views/offers/index.php');
$assert(str_contains($list,"if (\\App\\Auth\\Auth::can('offers.analytics')) {") && !str_contains($list,"if (!\$tenantId && \\App\\Auth\\Auth::can('offers.analytics'))"),'Report buttons also in the tenant list');
$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/CommercialStatusAnalysisController.php');
$assert(str_contains($controller,'TenantOfferReportScope::current($pdo)') && str_contains($controller,'CustomerListService::salesOptions($pdo, $tenant)'),'Controller uses tenant report scope and tenant sales options');
echo "commercial_status_analysis_tenant_test: OK\n";
