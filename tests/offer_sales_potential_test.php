<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferCompanyService {
        public static function ensureSchema(\PDO $pdo): void {}
        public static function legacyPathAllows(\PDO $pdo,int $id): bool { return true; }
        public static function find(\PDO $pdo, int $id, bool $active = false): ?array { return ['id'=>1,'number_prefix'=>'AN']; }
    }
    final class LoadSecuringService { public static function ensureSchema(\PDO $pdo): void {} }
    final class OfferNumberService { public static function reserve(\PDO $pdo, string $prefix): string { return 'AN-test'; } }
    final class CustomerActivityNotificationService { public static function notify(mixed ...$args): void {} }
}
namespace {
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferSalesPotentialService as Sales;
use App\Services\OfferFormValidationException;
final class OfferSalesPdo extends \Pdo\Sqlite {
    public function lastInsertIdForTable(string $table): string|false { return $this->lastInsertId(); }
}
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo = new OfferSalesPdo('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->createFunction('NOW', fn()=>'2026-09-21 12:00:00');
require __DIR__.'/support/offer_sales_permission_fixture.php';
offerSalesPermissionFixture($pdo);
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY); INSERT INTO customers VALUES(1)');
$pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER); INSERT INTO customer_contacts VALUES(10,1)');
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,offer_number TEXT,offer_company_id INTEGER,customer_id INTEGER,customer_contact_id INTEGER,title TEXT,created_at TEXT,updated_at TEXT)');
check(!Sales::ready($pdo), 'Old schema is unavailable');
check(Sales::fromPost($pdo, []) === null, 'Old form is compatible with old schema');
try { Sales::fromPost($pdo, ['offer_sales_potential_present'=>1]); throw new RuntimeException('Missing schema accepted'); }
catch (OfferFormValidationException $e) { check($e->errorCode === 'sales_potential_unavailable', 'Missing migration reported'); }
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/335_offer_sales_potential.sql'));
check(Sales::ready($pdo), 'Migration enables fields');
$service = new App\Services\OfferFormSaveService();
$base = ['offer_company_id'=>1,'customer_id'=>1,'customer_contact_id'=>10,'title'=>'Test','offer_sales_potential_present'=>1];
$saved = $service->save($pdo, 0, [], $base + ['expected_revenue'=>'25.000,50','expected_revenue_period'=>'month','closing_probability'=>'75'], 7);
$id = $saved['id'];
$read = fn()=>$pdo->query('SELECT * FROM offers WHERE id='.$id)->fetch();
$row = $read();
check((float)$row['expected_revenue'] === 25000.5 && $row['expected_revenue_period'] === 'month' && $row['closing_probability'] === 75, 'Create persists all fields');
foreach (array_keys(Sales::PERIODS) as $period) foreach (Sales::PROBABILITIES as $probability) {
    $service->save($pdo, $id, $read(), $base + ['expected_revenue'=>'1.234,56','expected_revenue_period'=>$period,'closing_probability'=>(string)$probability], 7);
    $row = $read();
    check((float)$row['expected_revenue'] === 1234.56 && $row['expected_revenue_period'] === $period && $row['closing_probability'] === $probability, 'Every period/probability roundtrips');
}
$before = $read();
foreach ([['expected_revenue'=>'-1'],['expected_revenue'=>'1,234'],['expected_revenue'=>'10000000000000'],['expected_revenue'=>[]],['expected_revenue_period'=>'day'],['expected_revenue_period'=>[]],['closing_probability'=>0],['closing_probability'=>101],['closing_probability'=>[]],['closing_probability'=>'50.0']] as $invalid) {
    foreach ([0,$id] as $target) {
        try { $service->save($pdo, $target, $target ? $before : [], array_replace($base, ['title'=>'Must not save'], $invalid), 7); throw new RuntimeException('Invalid data accepted'); }
        catch (OfferFormValidationException $e) { check($e->errorCode === 'sales_potential_invalid', 'Invalid sales data reported'); }
        check($read() === $before && (int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn() === 1, 'Invalid input changes no records');
    }
}
$oldForm = $base; unset($oldForm['offer_sales_potential_present']);
$service->save($pdo, $id, $before, $oldForm, 7);
check($read() === $before, 'Older forms preserve estimates');
$pdo->exec("CREATE TRIGGER reject_sales BEFORE UPDATE ON offers WHEN NEW.expected_revenue=42 BEGIN SELECT RAISE(ABORT,'fixture'); END");
try { $service->save($pdo, $id, $before, array_replace($base,['title'=>'Atomic change','expected_revenue'=>'42']), 7); throw new RuntimeException('Expected SQL failure'); }
catch (PDOException) {}
check($read() === $before, 'SQL failure preserves master data and estimates atomically');
$pdo->exec('DROP TRIGGER reject_sales');
$service->save($pdo, $id, $before, $base + ['expected_revenue'=>'','closing_probability'=>''], 7);
check($read()['expected_revenue'] === null && $read()['closing_probability'] === null, 'Optional values can be cleared');
$service->save($pdo, $id, $read(), $base + ['expected_revenue'=>'0','closing_probability'=>'10'], 7);
check((float)$read()['expected_revenue'] === 0.0, 'Zero differs from unspecified');
$view = new App\Views\ViewRenderer();
$html = $view->render('offers/sales-potential-fields', ['offerSalesPotential'=>Sales::formData($pdo, $before)]);
check(str_contains($html, 'value="once" selected') && str_contains($html, 'value="100" selected') && str_contains($html, '1.234,56'), 'Edit form restores formatted saved values');
check(str_contains($view->render('offers/sales-potential-summary', ['o'=>$before,'canViewOfferSalesPotential'=>true]), '€ 1,23T einmalig'), 'Internal detail includes period');
check(trim($view->render('offers/sales-potential-fields', ['offerSalesPotential'=>['ready'=>false]])) === '', 'No fields before migration');
foreach ([7=>true,8=>false,9=>true,10=>true,11=>true] as $user=>$allowed) {
    $_SESSION=['user_id'=>$user];
    check(App\Services\OfferSalesPotentialAccess::allowed() === $allowed, 'Role-specific access '.$user);
    $data=Sales::formData($pdo,$read());
    check($data['ready'] === $allowed, 'Form permission '.$user);
    if (!$allowed) {
        check(!array_key_exists('amount',$data), 'Unauthorized form contains no estimates');
        $unchanged=$read();
        try { $service->save($pdo,$id,$unchanged,$base + ['expected_revenue'=>'999'],7); throw new RuntimeException('Unauthorized write accepted'); }
        catch (OfferFormValidationException $e) { check($e->errorCode === 'sales_potential_forbidden','Forged POST denied'); }
        check($read() === $unchanged,'Unauthorized request leaves data intact');
        $service->save($pdo,$id,$unchanged,$oldForm,8);
        check($read() === $unchanged,'Unrelated edits preserve estimates');
    }
}
$_SESSION=['user_id'=>9,'superadmin_view_role_id'=>2];
check(!App\Services\OfferSalesPotentialAccess::allowed(),'Role preview does not bypass restriction');
$_SESSION=['user_id'=>11];
$pdo->exec('DELETE FROM user_roles WHERE user_id=11');
check(!App\Services\OfferSalesPotentialAccess::allowed(),'Revocation applies immediately');
check(trim($view->render('offers/sales-potential-summary',['o'=>$before])) === '', 'Detail fails closed without permission');
foreach ([[],['expected_revenue'=>null,'closing_probability'=>null],['expected_revenue'=>'','closing_probability'=>'']] as $empty) {
    check(trim($view->render('offers/sales-potential-list',['offer'=>$empty])) === '', 'Missing planning data leaves list cell blank');
    check(trim($view->render('offers/sales-potential-summary',['o'=>$empty,'canViewOfferSalesPotential'=>true])) === '', 'Missing planning data leaves detail blank');
}
foreach ([['expected_revenue'=>'0','expected_revenue_period'=>'month'],['closing_probability'=>75]] as $partial) {
    $html=$view->render('offers/sales-potential-list',['offer'=>$partial]);
    check(!str_contains($html,'Nicht angegeben'),'No missing-data placeholder');
    if (isset($partial['expected_revenue'])) check(str_contains($html,'€ 0 pro Monat') && !str_contains($html,'Abschlusswahrscheinlichkeit'),'Zero remains visible without absent probability');
    else check(str_contains($html,'75%') && !str_contains($html,'Erwartetes Umsatzpotenzial'),'Probability alone remains visible');
}
foreach (['offers/sales-potential-list'=>['offer'=>$before], 'offers/sales-potential-summary'=>['o'=>$before,'canViewOfferSalesPotential'=>true]] as $template=>$data) {
    $html=$view->render($template,$data);
    check(!str_contains($html,'Erwartetes Umsatzpotenzial') && !str_contains($html,'Abschlusswahrscheinlichkeit'),'Values have no repeated labels');
    check(str_contains($html,'€ 1,23T einmalig') && str_contains($html,'100%'),'Both values remain visible');
}
foreach ([
    ['300000','year',25,'€ 300T pro Jahr | 25%'],
    ['25000.50','month',75,'€ 25T pro Monat | 75%'],
    ['1500','week',null,'€ 1,5T pro Woche'],
    ['999.50','once',null,'€ 999,5 einmalig'],
    [null,'year',50,'50%'],
    [null,'year',null,''],
] as [$amount,$period,$probability,$expected]) {
    check(Sales::summary(['expected_revenue'=>$amount,'expected_revenue_period'=>$period,'closing_probability'=>$probability])['compact'] === $expected,'Compact values and separator');
}
$_SESSION=['user_id'=>9];
$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
check(!App\Services\OfferSalesPotentialAccess::allowed(), 'Global admin cannot bypass tenant potential gate');
check(Sales::formData($pdo,$read())===['ready'=>false], 'Tenant form exposes no potential');
$unchanged=$read();
try { Sales::fromPost($pdo,$base + ['expected_revenue'=>'999']); throw new RuntimeException('Tenant potential POST accepted'); }
catch (OfferFormValidationException $e) { check($e->errorCode==='sales_potential_forbidden','Tenant potential POST denied'); }
check(Sales::fromPost($pdo,$oldForm)===null && $read()===$unchanged,'Normal tenant edits preserve existing potential');
$_ENV['TENANT_OFFER_READS']='0';
check(App\Services\OfferSalesPotentialAccess::allowed(),'Legacy permission preserved');
$_SESSION=[];
check(!App\Services\OfferSalesPotentialAccess::allowed(),'Anonymous denied');
$pdo->exec('ALTER TABLE offers ADD COLUMN tenant_id INTEGER NULL');
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT NOT NULL UNIQUE)');
$pdo->exec("INSERT INTO app_tenants VALUES(3,'wenzel'),(4,'globalmind')");
$owned=$service->save($pdo,0,[],$oldForm+['title'=>'Mandantenzuordnung'],7);
check((int)$pdo->query('SELECT tenant_id FROM offers WHERE id='.(int)$owned['id'])->fetchColumn()===3,'Legacy creation does not assign the primary Wenzel tenant');
echo "Offer sales potential migration, create/edit, validation, atomicity and view tests passed.\n";
}
