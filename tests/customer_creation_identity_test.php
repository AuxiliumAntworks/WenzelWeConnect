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
$pdo->exec('DELETE FROM customers');
$pdo->exec("INSERT INTO customers (id,name,legal_name,street,zip,city,country_code) VALUES
 (1,'Müller & Söhne GmbH','Müller & Söhne GmbH','Grazerstraße 8/1','8010','Graz','AT'),
 (2,'Anderes Unternehmen','','Grazerstr. 8/1','8010','GRAZ','AT'),
 (3,'Müller & Söhne GmbH','','Grazerstraße 8/1','8010','Graz','DE')");
$pdo->exec("CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT,street TEXT,street_addition TEXT,zip TEXT,city TEXT,country_code TEXT,address_type TEXT)");
$pdo->exec("INSERT INTO customer_addresses VALUES (10,1,'Verein Grün','Hauptstr. 5',NULL,'8020','Graz','AT','branch')");
$input=['name'=>'MUELLER UND SOEHNE GMBH','street'=>'Grazerstr. 8 / 1','zip'=>'8010','city'=>'GRAZ','country_code'=>'Österreich'];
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
$post=['name'=>'Neu GmbH','default_sales_contact_id'=>'0','main_customer_number'=>'K90001'];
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
    $result=$form->process($pdo,0,[],['name'=>'Ausnahme','main_customer_number'=>'K90002','uid_absence_reason'=>$reason],[],$state,'POST',null,true,false,[]);
    mailSame('/system/customers/create?error=sales-selection',$result['redirect'],'Valid exception passes UID validation and reaches the next form rule');
    mailSame($reason,$state['customer_form_recovery']['customer']['uid_absence_reason'],'Reason is part of customer data and survives form recovery');
}
$state=[];
$result=$form->process($pdo,1,[],array_replace($input,['uid_number'=>'','uid_absence_reason'=>'association','default_sales_contact_id'=>'0']),[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/show?id=1&saved=1',$result['redirect'],'Exception can be maintained through the real save flow');
mailSame('association',$pdo->query('SELECT uid_absence_reason FROM customers WHERE id=1')->fetchColumn(),'Absence reason persisted in customer record');
$state=[];
$result=$form->process($pdo,1,[],array_replace($input,['uid_number'=>'ATU87654321','uid_absence_reason'=>'association','default_sales_contact_id'=>'0']),[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/show?id=1&saved=1',$result['redirect'],'UID can be added later');
mailSame(null,$pdo->query('SELECT uid_absence_reason FROM customers WHERE id=1')->fetchColumn(),'Saved UID clears the previous exception reason');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
mailCheck(str_contains($routes,"post('/system/customers/address-duplicates', [CustomerController::class, 'addressDuplicates'], 'customers.edit')"),'Duplicate API retains explicit access control');
echo "customer creation identity tests passed\n";
