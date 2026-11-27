<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\CustomerRegisterPolicy as Policy;
function offer_setting(string $key, string $default = ''): string { return $default; }
foreach ([null,'','company','custom'] as $type) mailSame(['company'=>true,'association'=>false],Policy::visibility($type),'Company registers for legacy, company and custom types');
mailSame(['company'=>false,'association'=>true],Policy::visibility('association'),'Association has only its register');
mailSame(['company'=>false,'association'=>false],Policy::visibility('private_person'),'Private person has no registers');
mailSame(['company'=>false,'association'=>false],Policy::visibility('virtual_holding'),'Virtual holding has no UID/company register');
mailSame('Virtuelle Holding',App\Services\CustomerVatRequirementService::reasons()['virtual_holding'] ?? null,'Virtual holding is a UID absence reason');
$pdo=packageFixture();
foreach (['customer_type_code','uid_absence_reason','company_register_number','zvr_number'] as $column) {
    if (!App\Core\DatabaseSchema::hasColumn($pdo,'customers',$column)) $pdo->exec('ALTER TABLE customers ADD COLUMN '.$column.' TEXT');
}
$pdo->exec('CREATE TABLE customer_types(code TEXT PRIMARY KEY,name TEXT,sort_order INTEGER,is_active INTEGER)');
foreach (App\Services\CustomerTypeService::TYPES as $code=>$name) $pdo->prepare('INSERT INTO customer_types VALUES(?,?,10,1)')->execute([$code,$name]);
$pdo->exec("INSERT INTO customer_types VALUES('virtual_holding','Virtuelle Holding',50,1)");
// Renaming must never affect register behavior.
$pdo->exec("UPDATE customer_types SET name='Verein & Verband' WHERE code='association'");
$pdo->exec("UPDATE customers SET customer_type_code='company',uid_number='ATU87654321',company_register_number='123456a',zvr_number='000123456' WHERE id=1");
$form=new App\Services\CustomerFormService();$state=[];
$post=['legal_name'=>'Rechtlicher Testname','name'=>'Synthetischer Registertest','default_sales_contact_id'=>'0'];
$read=static fn()=> $pdo->query('SELECT customer_type_code,uid_number,uid_absence_reason,company_register_number,zvr_number FROM customers WHERE id=1')->fetch();
foreach (['association','private_person','company'] as $type) {
    $input=$post+['customer_type_code'=>$type,'uid_number'=>'ATU12345678','company_register_number'=>'654321b','zvr_number'=>'999111222'];
    $result=$form->process($pdo,1,[],$input,[],$state,'POST',7,true,false,[]);
    mailCheck(str_contains($result['redirect'],'saved=1'),'Real save succeeds after type change');
    $row=$read();
    mailSame($type,$row['customer_type_code'],'Type saved');
    mailSame($type==='company'?'ATU12345678':'ATU87654321',$row['uid_number'],'Only visible UID writable');
    mailSame($type==='company'?'654321b':'123456a',$row['company_register_number'],'Only visible company register writable');
    mailSame('999111222',$row['zvr_number'],'Association can update ZVR; other types retain it');
}
$pdo->exec("UPDATE customers SET customer_type_code='private_person' WHERE id=1");
$before=$read();
$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[]);
mailSame($before,$read(),'Omitted type and hidden fields preserve existing data');
foreach (['association','private_person'] as $index=>$type) {
    $result=$form->process($pdo,0,[],$post+['name'=>'Neue Person '.$index,'customer_type_code'=>$type,'main_customer_number'=>'K9200'.$index,'zvr_number'=>'001234567'],[],$state,'POST',7,true,false,[]);
    mailCheck(str_contains($result['redirect'],'saved=1'),'New association/private person requires no hidden UID field');
    $row=$pdo->query("SELECT uid_number,uid_absence_reason,company_register_number,zvr_number FROM customers WHERE main_customer_number='K9200".$index."'")->fetch();
    mailSame('',$row['uid_number'],'No synthetic UID created');
    mailSame($type,$row['uid_absence_reason'],'Known type supplies appropriate absence reason');
    mailSame('',$row['company_register_number'],'No company register set');
    mailSame($type==='association'?'001234567':'',$row['zvr_number'],'Only association gets posted register');
}
$state=[];
$result=$form->process($pdo,0,[],$post+['name'=>'Holding Synthetisch','customer_type_code'=>'virtual_holding','main_customer_number'=>'K92100','company_register_number'=>'777777x'],[],$state,'POST',7,true,false,[]);
mailCheck(str_contains($result['redirect'],'saved=1'),'New virtual holding saves without UID');
$holding=$pdo->query("SELECT id,uid_number,uid_absence_reason,company_register_number,parent_customer_id FROM customers WHERE main_customer_number='K92100'")->fetch();
mailSame('',(string)$holding['uid_number'],'Virtual holding stores no posted UID');
mailSame('virtual_holding',$holding['uid_absence_reason'],'Virtual holding gets its UID absence reason');
mailSame('',(string)$holding['company_register_number'],'Virtual holding stores no company register number');
$state=[];
$result=$form->process($pdo,(int)$holding['id'],[],$post+['name'=>'Holding Synthetisch','customer_type_code'=>'virtual_holding','uid_number'=>'ATU11112222','company_register_number'=>'888888y'],[],$state,'POST',7,true,false,[]);
mailCheck(str_contains($result['redirect'],'saved=1'),'Virtual holding update saves');
mailSame(['',''],array_map('strval',$pdo->query('SELECT uid_number,company_register_number FROM customers WHERE id='.(int)$holding['id'])->fetch(PDO::FETCH_NUM)),'Crafted UID/register posts are ignored for virtual holding');
$state=[];
$result=$form->process($pdo,(int)$holding['id'],[],$post+['name'=>'Holding Synthetisch','customer_type_code'=>'virtual_holding','parent_customer_id'=>'1'],[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/edit?id='.(int)$holding['id'].'&error=company-relationship',$result['redirect'],'Virtual holding cannot get a parent company');
mailCheck(str_contains((string)($state['customer_upload_error'] ?? ''),'Virtuelle Holding'),'Parent rejection explains the rule');
mailSame(null,$pdo->query('SELECT parent_customer_id FROM customers WHERE id='.(int)$holding['id'])->fetchColumn() ?: null,'Rejected parent is not stored');
$state=[];
$result=$form->process($pdo,1,[],$post+['customer_type_code'=>'company','uid_number'=>'ATU12345678','parent_customer_id'=>(string)$holding['id']],[],$state,'POST',7,true,false,[]);
mailCheck(str_contains($result['redirect'],'saved=1'),'Virtual holding is selectable as parent company');
mailSame((int)$holding['id'],(int)$pdo->query('SELECT parent_customer_id FROM customers WHERE id=1')->fetchColumn(),'Child stores virtual holding as parent');
$state=[];
$result=$form->process($pdo,0,[],$post+['customer_type_code'=>'company','main_customer_number'=>'K93000'],[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/create?error=uid-required',$result['redirect'],'Company still needs UID or explicit absence reason');
echo "Customer registers: type policy, virtual holding, hidden-data preservation, renamed catalog, creation and company validation passed.\n";
