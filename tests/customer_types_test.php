<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\CustomerTypeService as Types;
function offer_setting(string $key, string $default = ''): string { return $default; }
$pdo=packageFixture();
mailSame(false,Types::installed($pdo),'Catalog requires migration');
mailThrows(static fn()=>Types::requireSchema($pdo),'363');
$pdo->exec('CREATE TABLE customer_types(code VARCHAR(30) PRIMARY KEY,name VARCHAR(160),sort_order INTEGER,is_active INTEGER)');
$pdo->exec('ALTER TABLE customers ADD COLUMN customer_type_code TEXT');
$pdo->exec('ALTER TABLE customers ADD COLUMN uid_absence_reason TEXT');
foreach (Types::TYPES as $code=>$name) $pdo->prepare('INSERT INTO customer_types VALUES(?,?,?,1)')->execute([$code,$name,10*(count(Types::rows($pdo,true))+1)]);
Types::rows($pdo,true);
mailSame(Types::TYPES,Types::options(null,$pdo),'Three initial choices');
$custom=Types::save($pdo,['name'=>'Öffentliche Einrichtung','sort_order'=>'5','is_active'=>'1']);
mailSame($custom,array_key_first(Types::options(null,$pdo)),'Custom option sorted first');
Types::save($pdo,['code'=>'association','name'=>'Verein & Verband','sort_order'=>'20','is_active'=>'0']);
mailSame('Verein & Verband',Types::label('association',$pdo),'Renamed labels resolve by stable code');
mailCheck(!isset(Types::options(null,$pdo)['association']),'Inactive option excluded for new assignment');
mailSame('Verein & Verband (inaktiv)',Types::options('association',$pdo)['association'],'Current inactive option retained');
mailSame('association',Types::assignment('association','association',$pdo),'Existing inactive assignment accepted');
mailThrows(static fn()=>Types::assignment('association','company',$pdo),'inaktiv');
foreach (['invented',[],42] as $invalid) mailThrows(static fn()=>Types::assignment($invalid,null,$pdo),'gültige');
foreach ([['name'=>''],['name'=>str_repeat('ü',161)],['name'=>' unternehmen '],['name'=>[]],['name'=>'Test','sort_order'=>'-1'],['name'=>'Test','is_active'=>[]],['code'=>'invented','name'=>'Test']] as $bad) {
    $before=Types::rows($pdo,true);
    try { Types::save($pdo,$bad); throw new RuntimeException('Invalid catalog input accepted'); } catch (InvalidArgumentException) {}
    mailSame($before,Types::rows($pdo,true),'Invalid input never changes catalog');
}
$form=new App\Services\CustomerFormService();
$post=['legal_name'=>'Rechtlicher Testname','name'=>'Testkunde','uid_number'=>'ATU87654321','default_sales_contact_id'=>'0'];
$state=[];
foreach (['company','private_person',$custom] as $code) {
    $result=$form->process($pdo,1,[], $post+['customer_type_code'=>$code],[],$state,'POST',7,true,false,[]);
    mailSame('/system/customers/edit?id=1&saved=1',$result['redirect'],'Real form saves customer type');
    mailSame($code,$pdo->query('SELECT customer_type_code FROM customers WHERE id=1')->fetchColumn(),'Customer type persisted');
}
$pdo->exec("UPDATE customers SET customer_type_code='association' WHERE id=1");
$result=$form->process($pdo,1,[],$post+['customer_type_code'=>'association'],[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/edit?id=1&saved=1',$result['redirect'],'Existing inactive type survives save');
$result=$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[]);
mailSame('association',$pdo->query('SELECT customer_type_code FROM customers WHERE id=1')->fetchColumn(),'Omitted field preserves stored type');
foreach (['invented',[],null,'','   '] as $invalid) {
    $result=$form->process($pdo,1,[],$post+['customer_type_code'=>$invalid],[],$state,'POST',7,true,false,[]);
    mailSame('/system/customers/edit?id=1&error=customer-type',$result['redirect'],'Invalid type rejected through real form');
    mailSame('association',$pdo->query('SELECT customer_type_code FROM customers WHERE id=1')->fetchColumn(),'Invalid type does not overwrite assignment');
    mailSame('Testkunde',$state['customer_form_recovery']['customer']['name'],'Validation retains other input');
}
foreach (['company','private_person',$custom] as $code) {
    $state=[];
    $result=$form->process($pdo,0,[],['name'=>'Neuanlage','main_customer_number'=>'K90001','uid_absence_reason'=>'private_person','customer_type_code'=>$code],[],$state,'POST',7,true,false,[]);
    mailSame('/system/customers/create?error=sales-selection',$result['redirect'],'Creation type passes validation into remaining creation rules');
    mailSame($code,$state['customer_form_recovery']['customer']['customer_type_code'],'Creation type survives recovery');
}
foreach (['company','private_person',$custom] as $index=>$code) {
    $state=[];
    $result=$form->process($pdo,0,[],['legal_name'=>'Rechtlicher Testname','name'=>'Neuer Datensatz '.$index,'main_customer_number'=>'K9100'.$index,'uid_absence_reason'=>'private_person','customer_type_code'=>$code,'default_sales_contact_id'=>'0'],[],$state,'POST',7,true,false,[]);
    mailCheck(str_contains($result['redirect'],'&saved=1'),'Complete creation succeeds');
    $saved=$pdo->query("SELECT customer_type_code,uid_absence_reason FROM customers WHERE main_customer_number='K9100".$index."'")->fetch();
    mailSame($code,$saved['customer_type_code'],'Complete creation persists selected type');
    mailSame('private_person',$saved['uid_absence_reason'],'Private customer creation accepts explicit absence reason');
}
// A new customer using any nonempty UID is assigned the stable company code.
Types::save($pdo,['code'=>'company','name'=>'Firma umbenannt','sort_order'=>'10','is_active'=>'1']);
foreach ([null, '', 'private_person', $custom] as $index=>$selectedType) {
    $state=[];
    $uidPost=array_replace($post,['name'=>'UID-Neuanlage '.$index,'uid_number'=>'ATU1000000'.$index,'main_customer_number'=>'K9400'.$index]);
    if ($selectedType !== null) $uidPost['customer_type_code']=$selectedType;
    $result=$form->process($pdo,0,[],$uidPost,[],$state,'POST',7,true,false,[]);
    mailCheck(str_contains($result['redirect'],'&saved=1'),'UID creation succeeds without manual company selection');
    $saved=$pdo->query("SELECT customer_type_code,uid_number FROM customers WHERE main_customer_number='K9400".$index."'")->fetch();
    mailSame('company',$saved['customer_type_code'],'UID overrides missing or different type using stable code');
    mailSame($uidPost['uid_number'],$saved['uid_number'],'Used UID is retained');
}
foreach ([0,1] as $customerId) {
    foreach ([null,''] as $selection) {
        if ($customerId) $pdo->exec("UPDATE customers SET customer_type_code=NULL WHERE id=1");
        $invalidPost=array_replace($post,['uid_number'=>'','uid_absence_reason'=>'private_person']);
        if ($selection!==null) $invalidPost['customer_type_code']=$selection;
        $before=$pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll();
        $state=[];
        $result=$form->process($pdo,$customerId,[],$invalidPost,[],$state,'POST',7,true,false,[]);
        mailSame($customerId?'/system/customers/edit?id=1&error=customer-type':'/system/customers/create?error=customer-type',$result['redirect'],'Type required without UID, including legacy unassigned customers');
        mailSame('Kundenart ist ein Pflichtfeld.',$state['customer_upload_error'],'Clear required-type error');
        mailSame('Testkunde',$state['customer_form_recovery']['customer']['name'],'Other input survives');
        mailSame($before,$pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll(),'Missing type never writes customer data');
    }
}
$state=[];
$failedUidPost=array_replace($post,['legal_name'=>'','uid_number'=>'ATU20000000','customer_type_code'=>'private_person']);
$result=$form->process($pdo,0,[],$failedUidPost,[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/create?error=validation',$result['redirect'],'Other validation still applies to UID creation');
mailSame('company',$state['customer_form_recovery']['customer']['customer_type_code'],'Automatic assignment survives validation failure');
Types::save($pdo,['code'=>'company','name'=>'Firma umbenannt','sort_order'=>'10','is_active'=>'0']);
$result=$form->process($pdo,0,[],$post,[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/create?error=customer-type',$result['redirect'],'Inactive company cannot silently become another type');
mailCheck(str_contains($state['customer_upload_error'],'inaktiv'),'Inactive company error remains actionable');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
mailCheck(str_contains($routes,"'index'], ['settings.view','settings.edit'])"),'Write route requires settings edit');
$pdo->exec('ALTER TABLE customers DROP COLUMN customer_type_code');
$result=$form->process($pdo,1,[],$post+['customer_type_code'=>'company'],[],$state,'POST',7,true,false,[]);
mailSame('/system/customers/edit?id=1&error=customer-type',$result['redirect'],'Missing migration does not silently discard submitted type');
mailCheck(str_contains($state['customer_upload_error'],'363'),'Migration error is actionable');
echo "Customer types: catalog, sorting, validation, assignments, real form persistence and recovery passed.\n";
