<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\CustomerAddressDeleteService;

final class AddressDeleteMysqlTestPdo extends PDO
{
    public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME ? 'mysql' : parent::getAttribute($attribute);}
    public function prepare(string $query,array $options=[]):PDOStatement|false {return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if (str_contains($query,'information_schema.COLUMNS')) $query="SELECT m.name AS TABLE_NAME,p.name AS COLUMN_NAME FROM sqlite_master m JOIN pragma_table_info(m.name) p WHERE m.type='table' AND (p.name LIKE '%customer_address_id' OR (m.name='customer_request_access_tokens' AND p.name IN ('pickup_address_id','delivery_address_id')))";
        if (str_contains($query,'information_schema.KEY_COLUMN_USAGE')) $query="SELECT m.name AS TABLE_NAME,k.\"from\" AS COLUMN_NAME FROM sqlite_master m JOIN pragma_foreign_key_list(m.name) k WHERE m.type='table' AND k.\"table\"='customer_addresses'";
        return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$args);
    }
}
foreach ([PDO::class,AddressDeleteMysqlTestPdo::class] as $pdoClass) {
$pdo=new $pdoClass('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,name TEXT)');
$pdo->exec("INSERT INTO customers VALUES(1,'Company'),(2,'Other')");
$pdo->exec("INSERT INTO customer_addresses VALUES(10,1,'branch','Branch'),(11,1,'loading','Loading'),(12,2,'warehouse','Other company')");
$service=new CustomerAddressDeleteService($pdo);
mailThrows(fn()=>$service->delete(2,10),'gehört nicht');
mailThrows(fn()=>$service->delete(1,0),'fehlt');
mailSame(3,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Wrong company cannot delete address');
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_address_id INTEGER REFERENCES customer_addresses(id) ON DELETE SET NULL)');
$pdo->exec('INSERT INTO offers VALUES(1,10)');
mailThrows(fn()=>$service->delete(1,10),'Angebote');
mailSame(10,(int)$pdo->query('SELECT customer_address_id FROM offers')->fetchColumn(),'Foreign-key SET NULL never silently detaches offer');
$pdo->exec('CREATE TABLE customer_request_access_tokens(id INTEGER PRIMARY KEY,pickup_address_id INTEGER,delivery_address_id INTEGER)');
$pdo->exec('INSERT INTO customer_request_access_tokens VALUES(1,11,NULL)');
mailThrows(fn()=>$service->delete(1,11),'Kundenzugänge');
$pdo->exec('UPDATE customer_request_access_tokens SET pickup_address_id=NULL,delivery_address_id=11');
mailThrows(fn()=>$service->delete(1,11),'Kundenzugänge');
$pdo->exec('DELETE FROM customer_request_access_tokens');
$pdo->exec('CREATE TABLE customer_routes(id INTEGER PRIMARY KEY,sender_customer_address_id INTEGER,recipient_customer_address_id INTEGER)');
$pdo->exec('INSERT INTO customer_routes VALUES(1,NULL,11)');
mailThrows(fn()=>$service->delete(1,11),'Routen');
$pdo->exec('DELETE FROM customer_routes');
// Shared addresses must remain protected by operational records in any tenant,
// including hidden offers and historical facts. No tenant filter belongs here.
$pdo->exec('ALTER TABLE offers ADD tenant_id INTEGER');
$pdo->exec('ALTER TABLE offers ADD hidden_at TEXT');
$pdo->exec("INSERT INTO offers VALUES(2,11,2,'2026-09-01')");
$pdo->exec('CREATE TABLE leads(id INTEGER PRIMARY KEY,tenant_id INTEGER,customer_address_id INTEGER)');
$pdo->exec('INSERT INTO leads VALUES(1,3,11)');
$pdo->exec('CREATE TABLE revenue_facts(id INTEGER PRIMARY KEY,tenant_id INTEGER,customer_address_id INTEGER)');
$pdo->exec('INSERT INTO revenue_facts VALUES(1,4,11)');
foreach (['Angebote','Leads','Buchungsverknüpfungen'] as $label) mailThrows(fn()=>$service->delete(1,11),$label);
mailSame(11,(int)$pdo->query('SELECT customer_address_id FROM offers WHERE id=2')->fetchColumn(),'Hidden other-tenant offer reference preserved');
$pdo->exec('DELETE FROM offers WHERE id=2');
mailThrows(fn()=>$service->delete(1,11),'Leads');
$pdo->exec('DELETE FROM leads');
mailThrows(fn()=>$service->delete(1,11),'Buchungsverknüpfungen');
$pdo->exec('DELETE FROM revenue_facts');
mailSame(3,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Cross-tenant deletion attempts changed shared addresses');

$pdo->exec('CREATE TABLE customer_external_ids(id INTEGER PRIMARY KEY,customer_address_id INTEGER,is_active INTEGER)');
$pdo->exec('INSERT INTO customer_external_ids VALUES(1,11,0)');
mailThrows(fn()=>$service->delete(1,11),'Systemzuordnungen');
mailSame(11,(int)$pdo->query('SELECT customer_address_id FROM customer_external_ids')->fetchColumn(),'Inactive historical mapping remains intact');
$pdo->exec('DELETE FROM customer_external_ids');
$pdo->exec('CREATE TABLE custom_history(id INTEGER PRIMARY KEY,location INTEGER REFERENCES customer_addresses(id) ON DELETE CASCADE)');
$pdo->exec('INSERT INTO custom_history VALUES(1,11)');
mailThrows(fn()=>$service->delete(1,11),'verknüpfte Datensätze');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM custom_history')->fetchColumn(),'Unknown cascading relation also protected');
$pdo->exec('DELETE FROM custom_history');
$pdo->exec("CREATE TRIGGER reject_delete BEFORE DELETE ON customer_addresses BEGIN SELECT RAISE(ABORT,'delete failed'); END");
mailThrows(fn()=>$service->delete(1,11),'delete failed');
mailCheck(!$pdo->inTransaction(),'Failure rolls back transaction');
mailSame(3,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Failed deletion preserves all addresses');
$pdo->exec('DROP TRIGGER reject_delete');
$before=$service->delete(1,11);
mailSame('Loading',$before['name'],'Before snapshot returned for audit');
mailSame(2,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Unreferenced loading address deleted');
$pdo->exec('DELETE FROM offers');$service->delete(1,10);
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'Unreferenced branch deleted');
mailSame(2,(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),'Company main records untouched');
mailThrows(fn()=>$service->delete(1,10),'nicht gefunden');
}
$routes=file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
mailCheck(str_contains($routes,"\$router->post('/system/customer-address/delete', [CustomerAddressController::class, 'delete'], 'customers.edit', true)"),'Explicit edit permission on POST route');
mailCheck(!str_contains($routes,"\$router->get('/system/customer-address/delete'"),'No destructive GET route');
echo "customer address delete tests passed\n";
