<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\CustomerLiveSearchService;
$pdo=portalFixture();$service=new CustomerLiveSearchService();
portalCheck(count($service->search($pdo,''))===2,'Empty focus search returns suggestions even with minimal schema');
foreach(['main_customer_number','city','zip','uid_number','email','status','address_quality_status','address_quality_reason'] as $column) $pdo->exec('ALTER TABLE customers ADD COLUMN '.$column.' TEXT');
$pdo->exec("UPDATE customers SET main_customer_number='K00130',city='Gleisdorf',zip='8200',uid_number='ATU12345678',email='office@example.test',address_quality_status='review',address_quality_reason='Straße prüfen' WHERE id=1");
foreach(['Müll','K00130','8200','Gleisdorf','ATU12345678','office@example.test','Gleisdorf, Müller','Müll 8200'] as $query) {
 $items=$service->search($pdo,$query);portalCheck(count($items)===1 && $items[0]['id']===1,'Lookup matches '.$query);
 portalCheck(str_contains($items[0]['subline'],'K00130 · 8200 Gleisdorf'),'Result metadata');
 portalCheck(str_contains($items[0]['address_quality_warning'],'Straße prüfen'),'Address warning preserved');
 portalCheck((new App\Services\TenderPortalService())->customers($pdo,$query)===$items,'Portals use shared search');
}
portalCheck($service->search($pdo,"' OR 1=1 --")===[],'Bound parameters');
$pdo->exec("UPDATE customers SET status='archived' WHERE id=1");
portalCheck($service->search($pdo,'Müll')===[],'Archived customers excluded');
portalCheck($service->selected($pdo,1)['name']==='Müller & Söhne','Historical selection remains readable');
portalCheck($service->selected($pdo,999)===null,'Unknown selection');
for($i=3;$i<30;$i++)$pdo->exec("INSERT INTO customers(id,name) VALUES($i,'Firma $i')");
portalCheck(count($service->search($pdo,''))===20,'Bounded focus suggestions');
echo "shared customer live search tests passed\n";
