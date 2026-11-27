<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/offer_sales_permission_fixture.php';
use App\Services\{OfferSalesPotentialEditService,OfferEditGuard,OfferEditLockService,OfferFormValidationException};
function verify(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo=new Pdo\Sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->createFunction('NOW',fn()=>'2026-09-21 12:00:00');
offerSalesPermissionFixture($pdo);
$pdo->exec("INSERT INTO permissions(code) VALUES('offers.view'),('offers.edit')");
$pdo->exec("INSERT INTO role_permissions SELECT 1,id FROM permissions WHERE code IN ('offers.view','offers.edit')");
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,offer_number TEXT,title TEXT,status TEXT,sent_at TEXT,sent_edit_unlocked_at TEXT,sent_edit_unlocked_by INTEGER,hidden_at TEXT,internal_note TEXT,net_total NUMERIC,updated_at TEXT)');
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/335_offer_sales_potential.sql'));
$pdo->exec("INSERT INTO offers(id,offer_number,title,status,sent_at,internal_note,net_total,updated_at) VALUES(1,'AN26-1','Unveränderter Titel','sent','2026-09-01','Notiz',500,'2026-09-01'),(2,'AN26-2','Anderes Angebot','accepted','2026-09-01','Notiz',600,'2026-09-01')");
$service=new OfferSalesPotentialEditService();
$read=fn()=>$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
$post=['offer_sales_potential_present'=>1,'expected_revenue'=>'300.000,00','expected_revenue_period'=>'year','closing_probability'=>'25','status'=>'draft','title'=>'Manipuliert','sent_edit_unlocked_at'=>'2099-01-01','net_total'=>'0','internal_note'=>'Manipuliert'];
foreach (['sent','accepted','rejected','review','approval_pending','expired','cancelled','archived','draft'] as $status) {
    $pdo->prepare('UPDATE offers SET status=? WHERE id=1')->execute([$status]);
    $before=$read();
    verify(OfferEditLockService::isLocked($before),'Fixture must be locked: '.$status);
    verify((new OfferEditGuard())->evaluate($pdo,1,$before,'POST')['state'] !== 'open','General editing stays locked');
    $service->save($pdo,1,$post);
    $after=$read();
    verify((float)$after['expected_revenue']===300000.0 && $after['expected_revenue_period']==='year' && $after['closing_probability']===25,'Planning updates despite lock');
    foreach ($before as $field=>$value) if (!in_array($field,['expected_revenue','expected_revenue_period','closing_probability'],true)) verify($after[$field]===$value,'Unrelated field preserved: '.$field);
    verify(OfferEditLockService::isLocked($after),'Lock still applies after planning save');
}
verify($pdo->query('SELECT expected_revenue FROM offers WHERE id=2')->fetchColumn()===null,'Other offer untouched');
$before=$read();
foreach ([['expected_revenue'=>'-1'],['closing_probability'=>'99'],['expected_revenue_period'=>'day']] as $invalid) {
    try { $service->save($pdo,1,array_replace($post,$invalid)); throw new RuntimeException('Invalid data accepted'); }
    catch (OfferFormValidationException) {}
    verify($read()===$before,'Invalid input writes nothing');
}
foreach ([8,11] as $user) {
    $_SESSION=['user_id'=>$user];
    try { $service->save($pdo,1,$post); throw new RuntimeException('Unauthorized accepted'); }
    catch (DomainException) {}
    verify($read()===$before,'Missing planning or general offer rights writes nothing');
}
$_SESSION=['user_id'=>7];
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
verify(!OfferSalesPotentialEditService::allowed(),'Legacy route cannot bypass tenant pilot');
unset($_ENV['APP_ENV'],$_ENV['TENANT_OFFER_READS']);
$pdo->exec("UPDATE offers SET hidden_at='2026-09-21' WHERE id=1");
foreach ([1,999] as $id) {
    try { $service->save($pdo,$id,$post); throw new RuntimeException('Hidden/missing offer accepted'); }
    catch (OutOfBoundsException) {}
}
$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
$service->save($pdo,1,['offer_sales_potential_present'=>1,'expected_revenue'=>'','expected_revenue_period'=>'once','closing_probability'=>'']);
verify($read()['expected_revenue']===null && $read()['closing_probability']===null,'Planning can be cleared while locked');
function page_start(string $title,string $subtitle=''): void {}
function page_end(): void {}
$renderer=new App\Views\ViewRenderer();
foreach ([true,false] as $canEdit) {
    $html=$renderer->render('offers/edit-locked',['state'=>'status_locked','reason'=>'Angenommen','offerId'=>1,'canEditOfferSalesPotential'=>$canEdit]);
    verify(str_contains($html,'/system/offers/sales-potential?id=1')===$canEdit,'Locked-page link follows permission');
}
$html=$renderer->render('offers/sales-potential-edit',['offer'=>$read(),'offerSalesPotential'=>App\Services\OfferSalesPotentialService::formData($pdo,$read()),'error'=>'']);
verify(str_contains($html,'action="/system/offers/sales-potential?id=1"') && str_contains($html,'method="post"'),'Dedicated form targets narrow endpoint');
verify(str_contains($html,'name="expected_revenue"') && str_contains($html,'name="closing_probability"') && !str_contains($html,' disabled'),'Planning fields remain editable');
verify(!str_contains($html,'name="status"') && !str_contains($html,'name="title"'),'No document editing fields');
$summary=$renderer->render('offers/sales-potential-summary',['o'=>$read(),'canViewOfferSalesPotential'=>true,'canEditOfferSalesPotential'=>true]);
verify(str_contains($summary,'id="offer-sales-potential"') && str_contains($summary,'<span>Umsatzplanung</span>'),'Dedicated planning section');
verify(str_contains($summary,'/system/offers/sales-potential?id=1'),'Empty planning remains editable inside section');
verify(!str_contains($summary,'Nicht angegeben'),'No placeholder for empty values');
verify(trim($renderer->render('offers/sales-potential-summary',['o'=>$read(),'canViewOfferSalesPotential'=>false,'canEditOfferSalesPotential'=>false])) === '', 'Unauthorized section hidden');
$controller=file_get_contents(__DIR__.'/../app/Http/Controller/OfferSalesPotentialController.php');
verify(strpos($controller,'\\csrf_check();')<strpos($controller,'$service->save('),'CSRF checked before write');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
// Decision A2 (26.11.2026): routes carry the base permissions; the legacy sales potential permission is checked in the service.
verify(substr_count($routes,"'/system/offers/sales-potential', [\\App\\Http\\Controller\\TenantOfferSalesPotentialController::class, 'edit'], ['offers.view','offers.edit'], tenantReady: true")===2,'Explicit read and write route permissions');
$editService=file_get_contents(__DIR__.'/../app/Services/OfferSalesPotentialEditService.php');
verify(str_contains($editService,'OfferSalesPotentialAccess::allowed()') && str_contains($editService,"if (!self::allowed()) throw new DomainException"),'Legacy sales potential permission checked before read and write');
echo "Locked offer planning: status/sent locks preserved, whitelist persistence, permissions, invalid/hidden/missing offers passed.\n";
