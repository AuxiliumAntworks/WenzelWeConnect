<?php
// Exercise real SQL, controllers and XLSX contents against the isolated fixture.
// Authentication is supplied by the fixture; global permission and tenant checks stay real.
function require_login(): void {}
$pdo->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40)); INSERT INTO roles VALUES(1,'superadmin','Superadmin'); CREATE TABLE user_roles(user_id INT,role_id INT); INSERT INTO user_roles VALUES(1,1)");
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
$_SESSION=['user_id'=>1]; $_GET=[];
$workspace=new App\Tenancy\TenantWorkspace($pdo);
$state=$workspace->state(1,$_SESSION);
$workspace->select(1,$w,$state['revision'],$_SESSION);
$pdo->exec("ALTER TABLE customers ADD street VARCHAR(100), ADD zip VARCHAR(20), ADD city VARCHAR(100), ADD country_code VARCHAR(2)");
$pdo->exec("UPDATE customers SET street='Teststreet',zip='1010',city='Testcity',country_code='AT'");
$pdo->exec("CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(100),status VARCHAR(20)); INSERT INTO customer_contacts VALUES(11,1,'ScopeProbe','Own','own@example.invalid','active'),(12,2,'ScopeProbe','Foreign','foreign@example.invalid','active'),(13,3,'ScopeProbe','Unassigned','none@example.invalid','active')");
$pdo->exec('ALTER TABLE offers DROP FOREIGN KEY fk_offer_tenant_customer, ADD CONSTRAINT fk_offer_relation FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id)');
// Same shared identity has an offer in each tenant; relation alone is insufficient.
$pdo->exec("INSERT INTO customer_tenant_relations VALUES($g,1,'active')");
$pdo->exec("INSERT INTO offers(id,customer_id,offer_number,title,status,tenant_id) VALUES(7,1,'CROSS-TENANT-SHARED','Foreign shared','draft',$g)");
$pdo->exec("CREATE TABLE customer_addresses(id INT PRIMARY KEY,customer_id INT,address_type VARCHAR(20),label VARCHAR(50),name VARCHAR(50),street VARCHAR(100),zip VARCHAR(20),city VARCHAR(100),country_code VARCHAR(2),is_default INT,is_active INT);
INSERT INTO customer_addresses VALUES(201,2,'branch','Shared branch','Branch','Shared street','8010','Graz','AT',1,1),(202,2,'branch','Inactive','Inactive','Hidden street','8010','Graz','AT',0,0)");
$controller=new App\Http\Controller\LeadLookupController();
$request=static function(string $method,array $get) use($controller):array {
    $_GET=$get; http_response_code(200);
    return [http_response_code(), json_decode($controller->$method(),true,512,JSON_THROW_ON_ERROR), http_response_code()];
};
$own=$request('contactSearch',['customer_id'=>1]);
repairAssert($own[2]===200 && array_column($own[1]['items'],'id')===[11], 'Own contact lookup failed');
foreach([2,3] as $customer) {
    repairAssert(array_column($request('contactSearch',['customer_id'=>$customer])[1]['items'],'id')===[$customer+10], 'Shared customer contact missing');
    $context=$request('customerContext',['customer_id'=>$customer]);
    repairAssert($context[2]===200 && $context[1]['offers']===[] && count($context[1]['customer_addresses'])===($customer===2?2:1), 'Shared addresses missing or foreign offers exposed');
}
repairAssert(array_column($request('customerContext',['customer_id'=>2])[1]['customer_addresses'],'id')===['main-2',201], 'Shared branch address missing or inactive address exposed');
repairAssert($request('customerContext',['customer_id'=>999])[2]===404 && $request('contactSearch',['customer_id'=>999])[1]['items']===[], 'Unknown shared customer accepted');
repairAssert(array_column($request('contactSearch',['q'=>'ScopeProbe'])[1]['items'],'id')===[12,11,13], 'Global contact search lost shared relationships');
$context=$request('customerContext',['customer_id'=>1]);
repairAssert($context[2]===200 && array_column($context[1]['offers'],'id')===[2,1] && count($context[1]['customer_addresses'])===1, 'Context crossed tenant/own/hidden offer scope or lost address');
foreach(['contactSearch','customerContext'] as $method) {
    repairAssert($request($method,['customer_id'=>1,'tenant'=>$g])[2]===403, 'Tenant mismatch not denied');
}
$saved=$_SESSION; unset($_SESSION['tenant_workspace']);
foreach(['contactSearch','customerContext'] as $method) repairAssert($request($method,['customer_id'=>1])[2]===403,'Missing workspace accepted');
$_SESSION=$saved;
$pdo->exec("UPDATE customer_tenant_relations SET status='blocked' WHERE tenant_id=$w AND customer_id=1");
repairAssert(array_column($request('contactSearch',['q'=>'ScopeProbe'])[1]['items'],'id')===[12,13] && $request('customerContext',['customer_id'=>1])[2]===404, 'Blocked relation selectable');
// Parent-company lookup returns shared identity even when operational use is blocked.
$companyLookup=new App\Services\CustomerLookupService();
$_GET=['q'=>'','exclude_id'=>2];http_response_code(200);
$sharedCompanies=json_decode($companyLookup->search(),true,512,JSON_THROW_ON_ERROR);
repairAssert(array_column($sharedCompanies['items'],'id')===[3,1],'Shared relationship picker used tenant status or ignored exclusion');
foreach($sharedCompanies['items'] as $sharedCompany)repairAssert(!array_diff(array_keys($sharedCompany),['id','name','number','city','display','subline']),'Relationship picker exposed non-identity data');
$pdo->exec("UPDATE customer_tenant_relations SET status='archived' WHERE tenant_id=$w AND customer_id=1");
$_GET=['q'=>'Wenzel'];$archivedShared=json_decode($companyLookup->search(),true);
repairAssert(array_column($archivedShared['items'],'id')===[1],'Archived operational status hid shared company relationship');
$pdo->exec("UPDATE customer_tenant_relations SET status='active' WHERE tenant_id=$w AND customer_id=1");
// Shared Wenzel addresses do not require tenant-specific customer data.
$pdo->exec("INSERT INTO customers(id,name,street,city,country_code) VALUES(1424,'Wenzel address','Private street','Private city','AT')");
repairAssert(count($request('customerContext',['customer_id'=>1])[1]['address_groups'])===2, 'Shared Wenzel addresses missing without tenant extras');
$pdo->exec("INSERT INTO customer_tenant_relations VALUES($w,1424,'active')");
repairAssert(count($request('customerContext',['customer_id'=>1])[1]['address_groups'])===2, 'Related Wenzel address fallback lost');
$_GET=[];
$pdo->exec("ALTER TABLE offers ADD created_by INT,ADD rejection_reason_id INT,ADD rejection_reason_label VARCHAR(100)");
$pdo->exec("CREATE TABLE offer_rejection_reasons(id INT PRIMARY KEY,label VARCHAR(100))");
$pdo->exec("ALTER TABLE offer_block_instances ADD block_id INT,ADD block_code VARCHAR(100),ADD group_code VARCHAR(100)");
$pdo->exec("ALTER TABLE offer_blocks ADD code VARCHAR(100),ADD name VARCHAR(100),ADD block_type VARCHAR(50),ADD group_code VARCHAR(100),ADD config_json TEXT");
$pdo->exec("UPDATE offers SET offer_date='2026-09-01',created_by=CASE WHEN id IN (1,2) THEN 1 ELSE 3 END");
$selection=App\Services\OfferTypeStatisticsService::selection(['from'=>'2026-01-01','to'=>'2026-12-31']);
$options=App\Services\OfferTypeStatisticsService::options($pdo);
repairAssert(array_column($options['customer_id'],'id')===[1] && array_column($options['created_by'],'id')===[1], 'Report filter options crossed scope');
$report=App\Services\OfferTypeStatisticsService::report($pdo,$selection);
repairAssert($report['total']===2 && count($report['customers'])===1, 'Report service crossed scope');
$detail=['category'=>'general','metric'=>'total','page'=>1];
$rows=iterator_to_array(App\Services\OfferTypeStatisticsService::matchingOffers($pdo,$selection+$detail));
repairAssert(array_column($rows,'id')===[2,1], 'Drilldown crossed scope');
$trend=App\Services\OfferTypeStatisticsService::yearlyTrend($pdo,$selection);
repairAssert($trend['months']['2026-09']['general']['total']===2, 'Trend crossed scope');
foreach(['customers','offers'] as $kind) {
    $path=$kind==='customers' ? App\Services\OfferTypeExcelExportService::customers($pdo,$selection,$options) : App\Services\OfferTypeExcelExportService::offers($pdo,$selection,$detail,$options);
    try {
        $zip=new ZipArchive(); repairAssert($zip->open($path)===true,'XLSX invalid');
        $xml=$zip->getFromName('xl/worksheets/sheet1.xml'); $zip->close();
        foreach(['Foreign Test','Private person','CROSS-TENANT-SHARED','UNASSIGNED','HIDDEN','OTHER'] as $secret) repairAssert(!str_contains($xml,$secret), 'XLSX leak: '.$secret);
        repairAssert(str_contains($xml,'Wenzel Test'), 'Own customer absent from XLSX');
        if($kind==='offers') repairAssert(str_contains($xml,'OWN-CREATOR') && str_contains($xml,'OWN-SALES'), 'Own/assigned offers absent from XLSX');
    } finally { unlink($path); }
}
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w AND role_id=1");
repairAssert(App\Services\OfferTypeStatisticsService::report($pdo,$selection)['total']===3, 'All-read setting lost legitimate same-tenant offers');
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='own' WHERE tenant_id=$w AND role_id=1");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");
repairAssert($request('customerContext',['customer_id'=>1])[1]['offers']===[], 'Revoked view permission ignored');
try { App\Services\OfferTypeStatisticsService::report($pdo,$selection); throw new RuntimeException('Report accepted revoked permission'); }
catch(DomainException) {}
