<?php
declare(strict_types=1);
require_once __DIR__.'/mail_communication_bootstrap.php';
final class CustomerListTestPdo extends \Pdo\Sqlite
{
    public array $queries=[];
    public function __construct(){
        parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
        $this->createFunction('CONCAT',static fn(...$values)=>implode('',$values));
        $this->createFunction('CONCAT_WS',static fn($sep,...$values)=>implode($sep,array_filter($values,static fn($value)=>$value!==null)));
        $this->createFunction('UPPER',static fn($value)=>mb_strtoupper((string)$value,'UTF-8'));
    }
    private function sql(string $sql):string {
        $this->queries[]=$sql;
        if(str_contains(strtolower($sql),'revenue')||str_contains($sql,'user_preferences')){throw new RuntimeException('Revenue must not be consulted');}
        if(preg_match('/^SHOW TABLES LIKE (.+)$/',$sql,$m)){return 'SELECT name FROM sqlite_master WHERE type="table" AND name LIKE '.$m[1];}
        if(preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$sql,$m)){return 'SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')';}
        $sql=preg_replace_callback('/GROUP_CONCAT\(DISTINCT (.*?) ORDER BY .*? SEPARATOR "(.*?)"\)/',static fn($m)=>'REPLACE(GROUP_CONCAT(DISTINCT '.$m[1].'),\',\',\''.$m[2].'\')',$sql);
        $sql=str_replace('LEFT(TRIM(c.name),1)','SUBSTR(TRIM(c.name),1,1)',$sql);
        return str_replace('=:sales_contact_id','=CAST(:sales_contact_id AS INTEGER)',$sql);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{return parent::prepare($this->sql($query),$options);}
    public function query(string $query,?int $mode=null,mixed ...$args):PDOStatement|false{$sql=$this->sql($query);return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);}
}
function customerListFixture():CustomerListTestPdo {
    $pdo=new CustomerListTestPdo();
    $pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT,uid_number TEXT,city TEXT,street TEXT,zip TEXT,country_code TEXT,phone TEXT,email TEXT,status TEXT,created_at TEXT,default_sales_contact_id INTEGER,region_id INTEGER)');
    $pdo->exec('CREATE TABLE wenzel_contacts(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER,is_sales INTEGER)');
    $pdo->exec('CREATE TABLE customer_system_numbers(customer_id INTEGER,system_code TEXT,customer_number TEXT)');
    $pdo->exec('CREATE TABLE customer_external_ids(customer_id INTEGER,source TEXT,is_active INTEGER,source_customer_number TEXT,external_address_id TEXT)');
    $pdo->exec('CREATE TABLE customer_tags(id INTEGER PRIMARY KEY,name TEXT,color TEXT,sort_order INTEGER,is_active INTEGER,description TEXT)');
    $pdo->exec('CREATE TABLE customer_tag_assignments(customer_id INTEGER,tag_id INTEGER)');
    $pdo->exec("INSERT INTO wenzel_contacts VALUES(11,'Jörg Müller',1,1),(12,'Özlem Groß',1,1),(13,'Ehemaliger Kundenbetreuer',0,1)");
    $pdo->exec("INSERT INTO customer_tags VALUES(1,'Logistik','#82BC21',1,1,''),(2,'Neukunde','#123456',2,1,'')");
    $insert=$pdo->prepare('INSERT INTO customers(id,name,main_customer_number,uid_number,city,street,zip,country_code,phone,email,status,created_at,default_sales_contact_id) VALUES(:id,:name,:number,:uid,:city,:street,:zip,:country,:phone,:email,:status,:created,:sales)');
    foreach([
        [1,'Äpfel & Söhne','2026-09-09 00:00:00',11,'active'],
        [2,'Alt GmbH','2026-09-08 23:59:59',11,'active'],
        [3,'Özlem GmbH','2026-09-09 15:00:00',12,'active'],
        [4,'Ohne Kundenbetreuer','2026-09-10 00:00:00',null,'active'],
        [5,'Historisch','2026-09-10 00:00:00',13,'inactive'],
        [6,'=HYPERLINK("https://example.test")','2026-09-10 00:00:00',11,'active'],
    ] as [$id,$name,$created,$sales,$status]){$insert->execute([':id'=>$id,':name'=>$name,':number'=>'000'.$id,':uid'=>'ATU000'.$id,':city'=>'Graz',':street'=>'Straße 1',':zip'=>'0100',':country'=>'AT',':phone'=>'+43 12345',':email'=>'office@example.test',':status'=>$status,':created'=>$created,':sales'=>$sales]);}
    $pdo->exec("INSERT INTO customer_system_numbers VALUES(1,'TL','001'),(1,'TL','002')");
    $pdo->exec("INSERT INTO customer_external_ids VALUES(1,'shippingnet',1,'0003','AB-01'),(1,'shippingnet',1,'0003','AB-01')");
    $pdo->exec('INSERT INTO customer_tag_assignments VALUES(1,1),(1,2),(2,1),(3,2)');
    return $pdo;
}

function customerAddressListFixture(): CustomerListTestPdo {
    $pdo = customerListFixture();
    $pdo->exec('CREATE TABLE freight_country_regions(id INTEGER PRIMARY KEY,country_code TEXT,region_code TEXT,name TEXT,is_active INTEGER,sort_order INTEGER)');
    $pdo->exec("INSERT INTO freight_country_regions VALUES(1,'AT','6','Steiermark',1,1),(2,'AT','9','Wien',1,2),(3,'DE','BY','Bayern',1,3)");
    $pdo->exec("UPDATE customers SET zip='8010',city='Graz',region_id=1 WHERE id IN (1,3)");
    $pdo->exec("UPDATE customers SET zip='1010',city='Wien',region_id=2 WHERE id=2");
    $pdo->exec("UPDATE customers SET zip='80331',city='München',country_code='DE',region_id=3 WHERE id=4");
    $pdo->exec("UPDATE customers SET zip='08000',city='Ort_100%',country_code='PL' WHERE id=5");
    return $pdo;
}
