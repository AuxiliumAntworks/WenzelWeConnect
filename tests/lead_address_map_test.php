<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\AddressMapSnapshotService;
use App\Services\LeadAddressMapService;

function page_start(string $title,string $subtitle=''):void {}
function page_end():void {}

$pdo=portalFixture();
foreach(['319_customer_address_maps','320_lead_address_maps'] as $migration){
    $sql=file_get_contents(__DIR__.'/../_database/migrations/'.$migration.'.sql');
    $sql=str_replace('id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','id INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
    $sql=preg_replace('/^    INDEX .*\n/m','',$sql);
    $sql=preg_replace('/,?\s*\) ENGINE=[^;]+;/m',');',$sql);$pdo->exec($sql);
}
$pdo->exec('CREATE TABLE leads(id INTEGER PRIMARY KEY,customer_id INTEGER,subject TEXT,deleted_at TEXT,updated_at TEXT,updated_by INTEGER)');
$pdo->exec("INSERT INTO leads VALUES(1,1,'Projekt Ä',NULL,NULL,NULL),(2,2,'Anderer Kunde',NULL,NULL,NULL),(3,1,'Gelöscht','2026-09-14',NULL,NULL),(4,NULL,'Ohne Kunde',NULL,NULL,NULL),(5,1,'Weiterer Lead',NULL,NULL,NULL)");
$root=sys_get_temp_dir().'/lead-address-map-'.bin2hex(random_bytes(5));mkdir($root);
$name=str_repeat('a',48).'.png';file_put_contents($root.'/'.$name,'fixture-image');
$pdo->prepare('INSERT INTO customer_address_maps VALUES(1,1,?,?,?,?,NOW())')->execute(['Standorte <Müller>','[]',$name,1]);
$maps=new AddressMapSnapshotService($root);$service=new LeadAddressMapService($maps);
try{
    portalCheck(array_column($service->selection($pdo,1)['leads'],'id')===[1,5],'Selection only contains live leads of this customer');
    foreach([2,3,4,999] as $id)portalReject(fn()=>$service->assign($pdo,$id,1,1));
    portalReject(fn()=>$service->assign($pdo,1,999,1));
    $selection=$service->selection($pdo,1);$map=$selection['map'];$leads=$selection['leads'];
    ob_start();require __DIR__.'/../app/Views/leads/address-map-assign.php';$selectionHtml=ob_get_clean();
    portalCheck(str_contains($selectionHtml,'Projekt Ä') && !str_contains($selectionHtml,'Anderer Kunde') && str_contains($selectionHtml,'name="lead_id"'),'Customer entry point renders scoped lead selection');
    $service->assign($pdo,1,1,1);$service->assign($pdo,1,1,2);
    portalCheck((int)$pdo->query('SELECT COUNT(*) FROM lead_address_maps')->fetchColumn()===1,'Repeated assignment is idempotent');
    portalCheck((int)$pdo->query('SELECT created_by FROM lead_address_maps')->fetchColumn()===1,'Repeated assignment preserves origin');
    portalCheck(array_column($service->selection($pdo,1)['leads'],'id')===[5],'Assigned lead excluded from picker');
    portalReject(fn()=>$maps->deleteForCustomer($pdo,1,1));
    portalCheck(is_file($root.'/'.$name),'Referenced image retained');
    $lead=['id'=>1,'customer_id'=>1];$leadId=1;
    $leadAddressMapData=$service->pageData($pdo,$lead,true);
    portalCheck(count($leadAddressMapData['assigned'])===1 && !$leadAddressMapData['available'],'Panel shows assigned map once');
    ob_start();require __DIR__.'/../app/Views/leads/address-maps.php';$html=ob_get_clean();
    portalCheck(str_contains($html,'Standorte &lt;Müller&gt;') && str_contains($html,'Zuordnung entfernen') && str_contains($html,'/system/tools/address-map/pdf'),'Escaped map with remove/open/PDF actions');
    $leadAddressMapData=$service->pageData($pdo,$lead,false);
    ob_start();require __DIR__.'/../app/Views/leads/address-maps.php';$html=ob_get_clean();
    portalCheck(!str_contains($html,'Zuordnung entfernen') && str_contains($html,'Karte öffnen'),'Readonly panel preserves access without mutation');
    portalCheck(!$service->pageData($pdo,$lead+['deleted_at'=>'2026-09-14'],true)['canEdit'],'Deleted lead cannot be edited');
    $service->assign($pdo,5,1,1);
    $pdo->exec('UPDATE leads SET customer_id=2 WHERE id=1');
    $service->assign($pdo,1,1,1,true);
    portalCheck(count($service->pageData($pdo,$lead,true)['assigned'])===0,'Old relation removable after customer change');
    portalCheck(count($service->pageData($pdo,['id'=>5,'customer_id'=>1],true)['assigned'])===1,'Other lead unaffected');
    portalCheck(is_file($root.'/'.$name) && $maps->find($pdo,1)['title']==='Standorte <Müller>','Removal preserves snapshot and raw data');
    portalReject(fn()=>$maps->deleteForCustomer($pdo,1,1));
    $service->assign($pdo,5,1,1,true);
    unlink($root.'/'.$name);
    try{$service->assign($pdo,5,1,1);throw new LogicException('Missing image should fail');}catch(RuntimeException $e){portalCheck(!$e instanceof LogicException,'Missing image rejected');}
    portalCheck((int)$pdo->query('SELECT COUNT(*) FROM lead_address_maps')->fetchColumn()===0 && !$pdo->inTransaction(),'Failed assignment rolls back');
    file_put_contents($root.'/'.$name,'fixture-image');
    $maps->deleteForCustomer($pdo,1,1);
    portalCheck(!is_file($root.'/'.$name),'Unreferenced map can be deleted');
    $routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
    foreach(["'/system/tools/address-map/lead'","'/system/leads/address-map'"] as $route)portalCheck((bool)preg_match('/'.preg_quote($route,'/').'.*customers.edit/',$routes),'Routes require edit permission');
    $controller=file_get_contents(__DIR__.'/../app/Http/Controller/LeadAddressMapController.php');
    portalCheck(str_contains($controller,'\\csrf_check()') && substr_count($controller,"Auth::requirePermission('customers.edit')")===2,'POST CSRF and controller permission enforcement');
    // Lead-Zuordnung aus dem Kartenwerkzeug im Mandantenweg (26.11.2026): Auswahl nur für Karten des eigenen Mandanten.
    $pdo->prepare('INSERT INTO customer_address_maps VALUES(2,1,?,?,?,?,NOW())')->execute(['Fremde Karte','[]',str_repeat('b',48).'.png',1]);
    $pdo->exec('ALTER TABLE customer_address_maps ADD COLUMN tenant_id INTEGER');$pdo->exec('UPDATE customer_address_maps SET tenant_id=1 WHERE id=2');
    try{$service->selection($pdo,2,new App\Tenancy\LeadRecordAccess($pdo,1,3));throw new LogicException('Foreign tenant map accepted');}catch(DomainException $e){portalCheck($e->getMessage()==='Gespeicherte Karte nicht gefunden.','Foreign tenant map rejected in selection');}
    portalCheck(str_contains($routes,"'/system/tools/address-map/lead', [\\App\\Http\\Controller\\LeadAddressMapController::class, 'index'], 'customers.edit', tenantReady: true"),'Selection route tenant-ready');
    echo "Lead address map tests passed.\n";
}finally{foreach(glob($root.'/*')?:[] as $path)unlink($path);rmdir($root);}
