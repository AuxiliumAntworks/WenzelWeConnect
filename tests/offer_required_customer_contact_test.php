<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferCompanyService {
        public static function ensureSchema(\PDO $pdo): void {}
        public static function legacyPathAllows(\PDO $pdo,int $id): bool { return true; }
        public static function find(\PDO $pdo,int $id,bool $active=false): ?array { return ['id'=>1,'number_prefix'=>'AN']; }
    }
    final class LoadSecuringService { public static function ensureSchema(\PDO $pdo): void {} }
}
namespace {
require __DIR__.'/../app/bootstrap.php';
final class RequiredContactPdo extends \Pdo\Sqlite {
    public function __construct(){parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);$this->createFunction('NOW',fn()=>'2026-09-10 12:00:00');}
    public function query(string $query,?int $mode=null,mixed ...$args):PDOStatement|false {
        if(preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$query,$m))$query='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')';
        return $mode===null?parent::query($query):parent::query($query,$mode,...$args);
    }
    public function lastInsertIdForTable(string $table):string|false {return $this->lastInsertId();}
}
$pdo=new RequiredContactPdo();
function db_column_exists(string $table,string $column):bool {global $pdo;return App\Core\DatabaseSchema::hasColumn($pdo,$table,$column);}
function wenzel_display_text(string $v):string{return $v;}
function same($a,$b):void{if($a!==$b)throw new RuntimeException(json_encode([$a,$b]));}
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec("INSERT INTO customers VALUES(1,'Firma Ä'),(2,'Andere Firma')");
$pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER,customer_address_id INTEGER,salutation TEXT,title TEXT,first_name TEXT,last_name TEXT,position TEXT,department TEXT,email TEXT,phone TEXT,mobile TEXT,is_primary INTEGER,is_offer_contact INTEGER,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec('INSERT INTO customer_contacts(id,customer_id) VALUES(10,1),(20,2)');
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,offer_number TEXT,offer_company_id INTEGER,customer_id INTEGER,customer_contact_id INTEGER,title TEXT,updated_at TEXT)');
$pdo->exec("INSERT INTO offers VALUES(1,'AN1',1,1,10,'Vorher','')");
$pdo->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT)');
$pdo->exec("INSERT INTO customer_addresses VALUES(2,2,'branch')");
$service=new App\Services\OfferFormSaveService();$offer=$pdo->query('SELECT * FROM offers')->fetch();
foreach([0,1] as $id)foreach([0=>'contact_required',20=>'contact_invalid',999=>'contact_invalid'] as $contact=>$error){
    try{$service->save($pdo,$id,$id?$offer:[],['offer_company_id'=>1,'customer_id'=>1,'customer_contact_id'=>$contact],7);throw new RuntimeException('Invalid contact accepted');}
    catch(App\Services\OfferFormValidationException $e){same($error,$e->errorCode);}
    same('Vorher',$pdo->query('SELECT title FROM offers')->fetchColumn());same(1,(int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn());
}
$service->save($pdo,1,$offer,['offer_company_id'=>1,'customer_id'=>1,'customer_contact_id'=>10,'title'=>'Nachher'],7);
same('Nachher',$pdo->query('SELECT title FROM offers')->fetchColumn());
$before=$pdo->query('SELECT * FROM offers')->fetchAll();
$create=new App\Services\OfferCustomerContactCreateService();
foreach([['last_name'=>''],['last_name'=>'Name','email'=>'invalid'],['last_name'=>'Name','customer_address_id'=>2]] as $bad){
    try{$create->save($pdo,1,['salutation'=>'herr']+$bad,7);throw new RuntimeException('Invalid creation accepted');}catch(InvalidArgumentException $e){}
}
$contactsBefore=$pdo->query('SELECT * FROM customer_contacts')->fetchAll();
foreach ([[], ['salutation'=>''], ['salutation'=>'  '], ['salutation'=>'unknown'], ['salutation'=>['herr']], ['salutation'=>false]] as $bad) {
    try {
        $create->save($pdo,1,$bad+['first_name'=>'Jörg','last_name'=>'Müller','email'=>'joerg@example.test'],7);
        throw new RuntimeException('Missing or invalid salutation accepted');
    } catch (InvalidArgumentException $e) { same('Bitte eine Anrede auswählen.',$e->getMessage()); }
    same($contactsBefore,$pdo->query('SELECT * FROM customer_contacts')->fetchAll());
}
foreach (['frau','herr','divers',' HERR '] as $salutation) {
    $contact=$create->save($pdo,1,['salutation'=>$salutation,'last_name'=>'Müller'],7);
    same(strtolower(trim($salutation)),$pdo->query('SELECT salutation FROM customer_contacts WHERE id='.$contact)->fetchColumn());
}
$new=$create->save($pdo,1,['salutation'=>'herr','offer_id'=>1,'first_name'=>'Jörg','last_name'=>'Müller','email'=>' joerg@example.test '],7);
$row=$pdo->query('SELECT * FROM customer_contacts WHERE id='.$new)->fetch();same('Müller',$row['last_name']);same('joerg@example.test',$row['email']);same(1,$row['is_offer_contact']);
same($before,$pdo->query('SELECT * FROM offers')->fetchAll());
echo "required offer customer contact tests passed\n";
}
