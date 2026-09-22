<?php
declare(strict_types=1);
// The existing full tender-write fixture supplies real create/update and portal registration.
require __DIR__.'/tender_category_write_test.php';
require __DIR__.'/support/tender_sales_permission_fixture.php';
use App\Services\TenderSalesPotentialService as Sales;
use App\Services\TenderWriteService;
use App\Services\SalesPotentialValues;
tenderSalesPermissionFixture($pdo);
$assert(!Sales::ready($pdo), 'Old schema detected');
$assert(Sales::fromPost($pdo,[]) === null, 'Unrelated forms remain compatible');
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/338_tender_sales_potential.sql'));
$assert(Sales::ready($pdo), 'Migration enables planning');
$post = ['tender_sales_potential_present'=>1, 'expected_revenue'=>'25.000,50', 'expected_revenue_period'=>'month', 'closing_probability'=>'75'];
$id = TenderWriteService::create($pdo, $input + $post, 7);
$read = fn()=>$pdo->query('SELECT * FROM tenders WHERE id='.$id)->fetch();
$assert((float)$read()['expected_revenue'] === 25000.5 && $read()['closing_probability'] === 75, 'Creation stores planning');
$assert(SalesPotentialValues::summary($read())['compact'] === '€ 25T pro Monat | 75%', 'Same compact display as offers');
$service = new Sales();
foreach (['draft','won','lost','submitted','cancelled'] as $status) {
    $pdo->prepare('UPDATE tenders SET status_code=? WHERE id=?')->execute([$status,$id]);
    $before = $read();
    $service->save($pdo,$id,$post + ['status_code'=>'hacked','title'=>'hacked','portal_username'=>'hacked']);
    $assert($read() === $before, 'Planning preserves status and all unrelated fields');
}
foreach (array_keys(Sales::PERIODS) as $period) foreach (Sales::PROBABILITIES as $probability) {
    $service->save($pdo,$id,array_replace($post,['expected_revenue'=>'1.234,56','expected_revenue_period'=>$period,'closing_probability'=>(string)$probability]));
    $assert((float)$read()['expected_revenue'] === 1234.56 && $read()['closing_probability'] === $probability && $read()['expected_revenue_period'] === $period, 'All choices roundtrip');
}
$before = $read();
foreach ([['expected_revenue'=>'-1'],['expected_revenue'=>'10000000000000'],['closing_probability'=>'99'],['expected_revenue_period'=>'day']] as $bad) {
    try { TenderWriteService::update($pdo,array_replace($input,$post,$bad,['title'=>'Should not save']),7,$before); throw new LogicException('Invalid planning accepted'); } catch (InvalidArgumentException) {}
    $assert($read() === $before, 'Invalid planning must roll back whole tender');
}
TenderWriteService::update($pdo,$input,7,$before);
$assert($read()['expected_revenue'] === $before['expected_revenue'], 'Older forms preserve estimates');
foreach ([8,11] as $user) {
    $_SESSION=['user_id'=>$user];
    $assert(!Sales::canEdit(), 'Planning requires both own and tender rights');
    $assert(Sales::formData($pdo,$read()) === ['ready'=>false], 'Unauthorized forms contain no values');
    try { $service->save($pdo,$id,$post); throw new LogicException('Unauthorized save'); } catch (DomainException) {}
}
$_SESSION=['user_id'=>7];
try { $service->save($pdo,999999,$post); throw new LogicException('Missing tender saved'); } catch (OutOfBoundsException) {}
$service->save($pdo,$id,array_replace($post,['expected_revenue'=>'','closing_probability'=>'']));
$assert($read()['expected_revenue'] === null && $read()['closing_probability'] === null, 'Values can be cleared');
$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
$assert(!Sales::canView() && !Sales::canEdit(), 'Tenant pilot cannot enter global planning');
unset($_ENV['APP_ENV'],$_ENV['TENANT_OFFER_READS']);
$renderer = new App\Views\ViewRenderer();
$t = $read() + [];
$t['expected_revenue'] = '300000'; $t['expected_revenue_period']='year'; $t['closing_probability']=25;
foreach ([false,true] as $allowed) {
    $html = $renderer->render('tenders/sales-potential-summary',['t'=>$t,'canViewTenderSalesPotential'=>$allowed,'canEditTenderSalesPotential'=>$allowed]);
    $assert(str_contains($html,'€ 300T pro Jahr | 25%') === $allowed, 'Summary follows read permission');
    $assert(str_contains($html,'/system/tenders/sales-potential?id=') === $allowed, 'Edit link follows permission');
}
echo "Tender planning: migration, create/edit, statuses, validation, preservation, permissions and summary passed.\n";
