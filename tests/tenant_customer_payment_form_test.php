<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Tenancy\TenantCustomerPaymentTerms as Store;
function offer_setting(string $key,string $default=''):string{return $default;}
$pdo=packageFixture();
foreach(['customer_type_code','uid_absence_reason','company_register_number','zvr_number','invoice_cycle'] as $column)if(!App\Core\DatabaseSchema::hasColumn($pdo,'customers',$column))$pdo->exec('ALTER TABLE customers ADD COLUMN '.$column.' TEXT');
$pdo->exec('ALTER TABLE customers ADD COLUMN payment_terms_days INT');
$pdo->exec('ALTER TABLE customers ADD COLUMN lvs_prohibited_customer INT NOT NULL DEFAULT 0');
$pdo->exec('ALTER TABLE customers ADD COLUMN svs_prohibited_customer INT NOT NULL DEFAULT 0');
mailCheck(App\Core\DatabaseSchema::hasColumn($pdo,'customers','lvs_prohibited_customer'),'LVS fixture column present');
$pdo->exec('CREATE TABLE customer_types(code TEXT PRIMARY KEY,name TEXT,sort_order INTEGER,is_active INTEGER)');
foreach(App\Services\CustomerTypeService::TYPES as $code=>$name)$pdo->prepare('INSERT INTO customer_types VALUES(?,?,10,1)')->execute([$code,$name]);
$pdo->exec('ALTER TABLE users ADD COLUMN status TEXT');$pdo->exec("UPDATE users SET status='active' WHERE id=7");
foreach([
'CREATE TABLE app_tenants(id INT PRIMARY KEY,code TEXT,name TEXT,access_enabled INT)',
'CREATE TABLE roles(id INT PRIMARY KEY,code TEXT,name TEXT)',
'CREATE TABLE user_roles(user_id INT,role_id INT)',
'CREATE TABLE permissions(id INT PRIMARY KEY,code TEXT)',
'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
'CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status TEXT)',
'CREATE TABLE tenant_customer_payment_rollout(id INT PRIMARY KEY,enabled INT)',
'CREATE TABLE tenant_customer_defaults(tenant_id INT PRIMARY KEY,payment_terms_days INT,invoice_cycle_days INT,revision INT,use_base INT)',
'CREATE TABLE customer_tenant_relations(tenant_id INT,customer_id INT,payment_terms_days INT,invoice_cycle TEXT,revision INT DEFAULT 0,created_by INT,updated_by INT,updated_at TEXT,PRIMARY KEY(tenant_id,customer_id))',
'CREATE TABLE customer_tenant_discount_tiers(tenant_id INT,customer_id INT,sort_order INT,days INT,discount_percent REAL,PRIMARY KEY(tenant_id,customer_id,sort_order))',
'CREATE TABLE customer_tenant_audit(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INT,customer_id INT,actor_id INT,before_values TEXT,after_values TEXT)'
] as $sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',0)");
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");$pdo->exec('INSERT INTO user_roles VALUES(7,1)');
$pdo->exec('INSERT INTO tenant_customer_defaults VALUES(1,30,14,1,0),(2,60,90,1,0)');
$pdo->exec('INSERT INTO tenant_customer_payment_rollout VALUES(1,1)');
$pdo->exec("UPDATE customers SET customer_type_code='private_person',payment_terms_days=99,invoice_cycle='global legacy' WHERE id=1");
$store=new Store($pdo);$form=new App\Services\CustomerFormService();$state=[];
$fresh=fn(int $id):array=>['actor'=>7,'tenant'=>2,'expected'=>Store::version($store->read(2,$id))];
$post=['name'=>'Synthetischer Zahlungskunde','legal_name'=>'Synthetischer Zahlungskunde','customer_type_code'=>'private_person','default_sales_contact_id'=>'0','payment_terms_days'=>'60','invoice_cycle'=>'nach Vereinbarung','payment_discount_days'=>['10','20'],'payment_discount_percent'=>['2','1'],'customer_form_tab'=>'register','lvs_prohibited_customer'=>'1','svs_prohibited_customer'=>'0'];
$ctx=$fresh(1);$state['customer_payment_recovery_tenant']=2;
$result=$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[],null,$ctx);
mailCheck(str_contains($result['redirect'],'saved=1'),'Actual full customer form save');
mailSame(60,$store->read(2,1)['payment_terms_days'],'Selected tenant net saved');
mailSame(2,count($store->read(2,1)['tiers']),'Both tiers saved');
mailSame(99,(int)$pdo->query('SELECT payment_terms_days FROM customers WHERE id=1')->fetchColumn(),'Global legacy net unchanged');
mailSame(1,(int)$pdo->query('SELECT lvs_prohibited_customer FROM customers WHERE id=1')->fetchColumn(),'LVS status saved in customer record');
mailSame(0,(int)$pdo->query('SELECT svs_prohibited_customer FROM customers WHERE id=1')->fetchColumn(),'SVS status independent of LVS');
mailSame('global legacy',$pdo->query('SELECT invoice_cycle FROM customers WHERE id=1')->fetchColumn(),'Global legacy invoice unchanged');
mailSame(false,$store->read(1,1)['exists'],'Other tenant not created by save');
$result=$form->process($pdo,1,[],array_replace($post,['name'=>'Unsaved concurrent customer name','payment_terms_days'=>'80']),[],$state,'POST',7,true,false,[],null,$ctx);
mailCheck(str_contains($result['redirect'],'payment-conflict'),'Stale full form rejected');
mailSame('Synthetischer Zahlungskunde',$pdo->query('SELECT name FROM customers WHERE id=1')->fetchColumn(),'Stale form rolls back shared data too');
mailSame(80,$state['customer_form_recovery']['customer']['payment_terms_days'],'Conflict preserves entered terms');
mailSame('Unsaved concurrent customer name',$state['customer_form_recovery']['customer']['name'],'Conflict preserves other inputs');
$unchanged=$fresh(1);$result=$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[],null,$unchanged);
mailCheck(str_contains($result['redirect'],'saved=1'),'Unchanged payment profile permits ordinary customer save');
mailSame($unchanged['expected'],Store::version($store->read(2,1)),'Unrelated customer save does not advance payment revision');
$expired=$fresh(1)+['expired'=>true];$result=$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[],null,$expired);
mailCheck(str_contains($result['redirect'],'payment-conflict'),'Expired form uses input recovery');
mailSame('nach Vereinbarung',$state['customer_form_recovery']['customer']['invoice_cycle'],'Expired form preserves input');
// Invalid terms preserve the user's input through existing validation recovery.
$result=$form->process($pdo,1,[],array_replace($post,['payment_discount_days'=>['70'],'payment_discount_percent'=>['0']]),[],$state,'POST',7,true,false,[],null,$fresh(1));
mailCheck(str_contains($result['redirect'],'error='),'Invalid tier form rejected');mailSame(60,$store->read(2,1)['payment_terms_days'],'Validation leaves data unchanged');
$result=$form->process($pdo,1,[],array_replace($post,['invoice_cycle'=>str_repeat('x',121)]),[],$state,'POST',7,true,false,[],null,$fresh(1));
mailCheck(str_contains($result['redirect'],'error=payment-terms'),'Overlong cycle rejected before customer/file writes');
mailThrows(fn()=>$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[]),'Mandantenbezug');
// New customers also save payments only in the signed tenant.
$state=[];$result=$form->process($pdo,0,[],array_replace($post,['name'=>'Neuer synthetischer Kunde','main_customer_number'=>'K94001']),[],$state,'POST',7,true,false,[],null,$fresh(0));
mailCheck(str_contains($result['redirect'],'saved=1'),'Creation saves with signed new-customer context');
$new=(int)$pdo->query("SELECT id FROM customers WHERE main_customer_number='K94001'")->fetchColumn();
mailSame(60,$store->read(2,$new)['payment_terms_days'],'Creation tenant terms persist');
$switch=array_replace($post,['lvs_prohibited_customer'=>'0','svs_prohibited_customer'=>'1']);
$form->process($pdo,1,[],$switch,[],$state,'POST',7,true,false,[],null,$fresh(1));
mailSame(0,(int)$pdo->query('SELECT lvs_prohibited_customer FROM customers WHERE id=1')->fetchColumn(),'LVS can be unset independently');
mailSame(1,(int)$pdo->query('SELECT svs_prohibited_customer FROM customers WHERE id=1')->fetchColumn(),'SVS can be set independently');
unset($switch['lvs_prohibited_customer'],$switch['svs_prohibited_customer']);
$form->process($pdo,1,[],$switch,[],$state,'POST',7,true,false,[],null,$fresh(1));
mailSame(1,(int)$pdo->query('SELECT svs_prohibited_customer FROM customers WHERE id=1')->fetchColumn(),'Previously opened customer form preserves insurance status');
// Translogica-Feldsperre abgeschaltet (Adresspool, Entscheidung 10 vom 21.11.2026): Auch bei aktiver TL-Nummer sind Name,
// Name 2, Adresse, Land sowie Zahlungsziel/Skonto des Mandanten mit TL-Nummer wieder bearbeitbar (vorher Sperre vom 20.11.2026).
if(!App\Core\DatabaseSchema::tableExists($pdo,'customer_external_ids'))$pdo->exec("CREATE TABLE customer_external_ids(id INTEGER PRIMARY KEY AUTOINCREMENT,source TEXT,tenant_id INT,external_address_id TEXT,customer_id INT,customer_address_id INT,source_customer_number TEXT,source_customer_name TEXT,is_active INT DEFAULT 1,valid_from TEXT,valid_until TEXT,created_by INT,updated_by INT,created_at TEXT,updated_at TEXT,is_customer_flag INT DEFAULT 0)");
if(!App\Core\DatabaseSchema::hasColumn($pdo,'customers','name_addition'))$pdo->exec('ALTER TABLE customers ADD COLUMN name_addition TEXT');
App\Core\DatabaseSchema::forget($pdo);
$lockedBefore=$pdo->query('SELECT name,name_addition,street,zip,city,country_code FROM customers WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$netBefore=$store->read(2,1)['payment_terms_days'];
$tiersBefore=$store->read(2,1)['tiers'];
$pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,customer_id,source_customer_number,is_active) VALUES('translogica',2,1,'210999',1)");
mailSame(['linked'=>false,'tenants'=>[]],App\Services\TranslogicaFieldLock::forCustomer($pdo,1),'TL field lock disabled');
$edited=array_replace($post,['name'=>'Bearbeitet','name_addition'=>'X','street'=>'Andere Gasse 1','zip'=>'9999','city'=>'Nirgendwo','country_code'=>'DE','payment_terms_days'=>'75','payment_discount_days'=>['5'],'payment_discount_percent'=>['9'],'invoice_cycle'=>'monatlich']);
$result=$form->process($pdo,1,[],$edited,[],$state,'POST',7,true,false,[],null,$fresh(1));
mailCheck(str_contains($result['redirect'],'saved=1'),'Customer with TL number saves: '.$result['redirect']);
mailSame(['name'=>'Bearbeitet','name_addition'=>'X','street'=>'Andere Gasse 1','zip'=>'9999','city'=>'Nirgendwo','country_code'=>'DE'],$pdo->query('SELECT name,name_addition,street,zip,city,country_code FROM customers WHERE id=1')->fetch(PDO::FETCH_ASSOC),'Master data editable despite TL number');
mailSame(75,$store->read(2,1)['payment_terms_days'],'TL tenant net editable');
mailSame('monatlich',$store->read(2,1)['invoice_cycle'],'Invoice cycle editable');
// Ausgangswerte des Mandanten 2 für die folgenden Prüfungen wiederherstellen.
$pdo->exec("UPDATE customer_external_ids SET is_active=1 WHERE source_customer_number='210999'");
$restore=array_replace($post,['payment_terms_days'=>(string)$netBefore,'payment_discount_days'=>array_map(static fn(array $t): string => (string)$t['days'],$tiersBefore),'payment_discount_percent'=>array_map(static fn(array $t): string => (string)$t['discount_percent'],$tiersBefore)]);
$result=$form->process($pdo,1,[],$restore,[],$state,'POST',7,true,false,[],null,$fresh(1));
mailCheck(str_contains($result['redirect'],'saved=1'),'Restore save: '.$result['redirect']);
mailSame($netBefore,$store->read(2,1)['payment_terms_days'],'Tenant 2 net restored');
// Ausgangsstand für Folgetests (z. B. customer_invoice_cycle_test) wiederherstellen: kein Profil in Mandant 1, ursprünglicher Name.
foreach(['customer_tenant_discount_tiers','customer_tenant_audit','customer_tenant_relations'] as $tlCleanupTable)$pdo->exec('DELETE FROM '.$tlCleanupTable.' WHERE tenant_id=1 AND customer_id=1');
$pdo->exec('DELETE FROM customer_external_ids');
$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[],null,$fresh(1));
mailSame('Synthetischer Zahlungskunde',$pdo->query('SELECT name FROM customers WHERE id=1')->fetchColumn(),'Fixture name restored');
echo "PASS actual customer form: edit/create, tenant-only writes, validation, stale shared-data rollback and input recovery.\n";
