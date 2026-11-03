<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\CustomerAddressDuplicateService as Duplicates;
use App\Services\CustomerVatRequirementService as Requirement;
function offer_setting(string $key, string $default = ''): string { return $default; }

mailThrows(static fn()=>Requirement::validate('',null,true), 'UID eingeben');
mailThrows(static fn()=>Requirement::validate('  ','',true), 'UID eingeben');
mailThrows(static fn()=>Requirement::validate('', 'invented',true), 'gültigen Grund');
mailThrows(static fn()=>Requirement::validate([],null,true), 'Ungültige');
foreach (array_keys(Requirement::reasons()) as $reason) {
    mailSame($reason, Requirement::validate('', $reason, true), 'Explicit absence reason accepted');
    mailSame(null, Requirement::validate('ATU12345678', $reason, true), 'Adding UID clears obsolete absence reason');
}
mailSame(null, Requirement::validate('',null,false), 'Unchanged legacy customer remains editable');

$pdo = packageFixture();
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/326_customer_uid_absence_reason.sql'));
$pdo->exec('ALTER TABLE customers ADD COLUMN street_addition TEXT');
$pdo->exec('ALTER TABLE customers ADD COLUMN name_addition TEXT');
$pdo->exec('ALTER TABLE customers ADD COLUMN customer_type_code TEXT');
$pdo->exec('CREATE TABLE customer_types(code TEXT PRIMARY KEY,name TEXT,sort_order INTEGER,is_active INTEGER)');
foreach (App\Services\CustomerTypeService::TYPES as $code=>$name) $pdo->prepare('INSERT INTO customer_types VALUES(?,?,10,1)')->execute([$code,$name]);
$pdo->exec('DELETE FROM customers');
$pdo->exec("INSERT INTO customers (id,name,legal_name,street,zip,city,country_code) VALUES
 (1,'Müller & Söhne GmbH','Müller & Söhne GmbH','Grazerstraße 8/1','8010','Graz','AT'),
 (2,'Anderes Unternehmen','','Grazerstr. 8/1','8010','GRAZ','AT'),
 (3,'Müller & Söhne GmbH','','Grazerstraße 8/1','8010','Graz','DE')");
$pdo->exec("CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT,street TEXT,street_addition TEXT,zip TEXT,city TEXT,country_code TEXT,address_type TEXT)");
$pdo->exec("INSERT INTO customer_addresses VALUES (10,1,'Verein Grün','Hauptstr. 5',NULL,'8020','Graz','AT','branch')");
$input=['customer_type_code'=>'company','legal_name'=>'Müller & Söhne GmbH','name'=>'MUELLER UND SOEHNE GMBH','street'=>'Grazerstr. 8 / 1','zip'=>'8010','city'=>'GRAZ','country_code'=>'Österreich'];
$matches=Duplicates::search($pdo,$input);
mailSame(2,count($matches),'Same address in another country excluded');
mailSame(true,$matches[0]['exact'],'Case, umlauts and street abbreviation count as identical');
mailSame(false,$matches[1]['exact'],'Different company at same address is only a warning');
mailCheck(Duplicates::hasExact($matches),'Exact duplicate blocks creation');
foreach (['Grazerstraße 81','Grazerstraße 8-1','Grazerstraße 8/2'] as $street) {
    mailSame([],Duplicates::search($pdo,array_replace($input,['street'=>$street])),'Different unit/house number must not match');
}
mailSame(false,Duplicates::hasExact(Duplicates::search($pdo,array_replace($input,['street_addition'=>'Tür 2']))),'Unit/address addition prevents a hard match');
mailSame([],Duplicates::search($pdo,array_replace($input,['city'=>''])),'Incomplete address does not create a false duplicate');
mailSame(false,Duplicates::hasExact(Duplicates::search($pdo,$input,1)),'Exclude current customer');
$branch=Duplicates::search($pdo,['name'=>'VEREIN GRUEN','street'=>'Hauptstraße 5','zip'=>'8020','city'=>'Graz','country_code'=>'AT']);
mailSame(true,$branch[0]['exact'],'Existing branch blocks duplicate company creation');
mailSame(10,$branch[0]['address_id'],'Address result retains address identity');
mailSame('/system/customers/show?id=1#customer-tab-addresses',$branch[0]['url'],'Link to customer addresses');

// Real form-service POST must reject absent UID and exact address before INSERT/upload.
$state=[];
$post=['customer_type_code'=>'company','legal_name'=>'Neu GmbH','name'=>'Neu GmbH','default_sales_contact_id'=>'0','main_customer_number'=>'K90001'];
$form=new App\Services\CustomerFormService();
$result=$form->process($pdo,0,[],$post,[],$state,'POST',null,true,false,[]);
mailSame('/system/customers/create?error=uid-required',$result['redirect'],'Server-side UID rule wired into creation');
mailSame('Neu GmbH',$state['customer_form_recovery']['customer']['name'],'Input survives validation redirect');
mailSame(3,(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),'Missing UID writes no customer');
$state=[];
$result=$form->process($pdo,0,[],array_replace($post,$input,['uid_number'=>'ATU87654321']),[],$state,'POST',null,true,false,[]);
mailSame('/system/customers/create?error=duplicate-address',$result['redirect'],'Server-side duplicate rule cannot be bypassed by direct POST');
mailCheck(!empty($state['customer_address_duplicates']),'Blocking matches retained for links after redirect');
mailSame(3,(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),'Duplicate writes no customer');
foreach (array_keys(Requirement::reasons()) as $reason) {
    $state=[];
    $result=$form->process($pdo,0,[],['customer_type_code'=>'company','name'=>'Ausnahme','main_customer_number'=>'K90002','uid_absence_reason'=>$reason],[],$state,'POST',null,true,false,[]);
    mailSame('/system/customers/create?error=sales-selection',$result['redirect'],'Valid exception passes UID validation and reaches the next form rule');
    mailSame($reason,$state['customer_form_recovery']['customer']['uid_absence_reason'],'Reason is part of customer data and survives form recovery');
}
$state=[];
$result=$form->process($pdo,1,[],array_replace($input,['uid_number'=>'','uid_absence_reason'=>'association','default_sales_contact_id'=>'0']),[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/edit?id=1&saved=1',$result['redirect'],'Exception can be maintained through the real save flow');
mailSame('association',$pdo->query('SELECT uid_absence_reason FROM customers WHERE id=1')->fetchColumn(),'Absence reason persisted in customer record');
$state=[];
$result=$form->process($pdo,1,[],array_replace($input,['uid_number'=>'ATU87654321','uid_absence_reason'=>'association','default_sales_contact_id'=>'0']),[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/edit?id=1&saved=1',$result['redirect'],'UID can be added later');
mailSame(null,$pdo->query('SELECT uid_absence_reason FROM customers WHERE id=1')->fetchColumn(),'Saved UID clears the previous exception reason');
// Required legal name must also reject direct POSTs and retain all entered data.
foreach ([0, 1] as $customerId) {
    foreach ([null, '', '   '] as $legalName) {
        $invalidPost = array_replace($post, ['main_customer_number'=>'K99999', 'uid_absence_reason'=>'association']);
        if ($legalName === null) { unset($invalidPost['legal_name']); }
        else { $invalidPost['legal_name'] = $legalName; }
        $before = $pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll();
        $state = [];
        $result = $form->process($pdo, $customerId, [], $invalidPost, [], $state, 'POST', 7, true, false, []);
        mailSame($customerId ? '/system/customers/edit?id=1&error=validation' : '/system/customers/create?error=validation', $result['redirect'], 'Legal name is required on create and edit');
        mailSame('Rechtlicher Name ist ein Pflichtfeld.', $state['customer_upload_error'], 'Specific field error');
        mailSame('Neu GmbH', $state['customer_form_recovery']['customer']['name'], 'Other input survives rejection');
        mailSame($before, $pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll(), 'Invalid legal name never writes customer data');
    }
}
// Editing cannot change, clear or accidentally overwrite the assigned number.
$pdo->exec("UPDATE customers SET main_customer_number='K000012' WHERE id=1");
$pdo->exec("UPDATE customers SET main_customer_number='K000013' WHERE id=2");
foreach ([null, '', 'K009999', 'K000013'] as $attemptedNumber) {
    $editPost = array_replace($input, ['uid_number'=>'ATU87654321', 'default_sales_contact_id'=>'0']);
    if ($attemptedNumber !== null) { $editPost['main_customer_number'] = $attemptedNumber; }
    $state = [];
    $result = $form->process($pdo, 1, [], $editPost, [], $state, 'POST', 7, true, false, []);
    mailSame('/system/customers/edit?id=1&saved=1', $result['redirect'], 'Other fields save despite missing or forged number');
    mailSame('K000012', $pdo->query('SELECT main_customer_number FROM customers WHERE id=1')->fetchColumn(), 'Assigned number remains unchanged');
}
$state=['customer_form_recovery'=>['customer_id'=>1, 'customer'=>['main_customer_number'=>'KFORGED', 'name'=>'Recovered name']]];
$recovered=$form->process($pdo,1,[],[],[],$state,'GET',7,true,false,[]);
mailSame('K000012',$recovered['data']['customer']['main_customer_number'],'Recovery cannot replace the displayed number');
mailSame('Recovered name',$recovered['data']['customer']['name'],'Other recovered input survives');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
mailCheck(str_contains($routes,"post('/system/customers/address-duplicates', [CustomerController::class, 'addressDuplicates'], 'customers.edit', true)"),'Duplicate API retains explicit access control');
foreach (['register'=>'#customer-edit-register','relationships'=>'#customer-company-hierarchy','access'=>'#customer-edit-access','https://example.test/'=>'','invalid'=>''] as $tab=>$fragment) {
    $result=$form->process($pdo,1,[],array_replace($input,['uid_number'=>'ATU87654321','default_sales_contact_id'=>'0','customer_form_tab'=>$tab]),[],$state,'POST',7,true,false,[]);
    mailSame('/system/customers/edit?id=1&saved=1'.$fragment,$result['redirect'],'Save stays in editor with allowed tab only');
}
echo "customer creation identity tests passed\n";
