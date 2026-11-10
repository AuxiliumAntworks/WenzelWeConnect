<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: "Kein Ansprechpartner" nur mit ausdrücklicher Auswahl und aktiver Mandanteneinstellung.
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
final class OptionalContactPdo extends \Pdo\Sqlite {
    public function __construct(){parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);$this->createFunction('NOW',fn()=>'2026-11-09 12:00:00');}
    public function query(string $query,?int $mode=null,mixed ...$args):PDOStatement|false {
        if(preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$query,$m))$query='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')';
        return $mode===null?parent::query($query):parent::query($query,$mode,...$args);
    }
    public function lastInsertIdForTable(string $table):string|false {return $this->lastInsertId();}
}
$pdo=new OptionalContactPdo();
function db_column_exists(string $table,string $column):bool {global $pdo;return App\Core\DatabaseSchema::hasColumn($pdo,$table,$column);}
function wenzel_display_text(string $v):string{return $v;}
function same($a,$b,string $m=''):void{if($a!==$b)throw new RuntimeException($m.' '.json_encode([$a,$b]));}
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec("INSERT INTO customers VALUES(1,'Firma Ä')");
$pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER)');
$pdo->exec('INSERT INTO customer_contacts(id,customer_id) VALUES(10,1)');
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,offer_number TEXT,offer_company_id INTEGER,customer_id INTEGER,customer_contact_id INTEGER,title TEXT,updated_at TEXT)');
$pdo->exec("INSERT INTO offers VALUES(1,'AN1',1,1,10,'Vorher','')");
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$service=new App\Services\OfferFormSaveService();$offer=$pdo->query('SELECT * FROM offers')->fetch();
$base=['offer_company_id'=>1,'customer_id'=>1];

// Grundwert und Lesehilfe: ohne gespeicherten Wert ist die Pflicht aktiv.
same('0',App\Tenancy\TenantOfferNumberingSettings::DEFAULTS['offer_contact_optional'],'Default');
same(false,App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,null),'Default legacy');

// Einstellung aus: weder die Checkbox noch ein leerer Kontakt umgehen die Pflicht; nichts wird geschrieben.
foreach([0,1] as $id)foreach([['customer_contact_none'=>'1','customer_contact_id'=>0],['customer_contact_none'=>'1','customer_contact_id'=>10],['customer_contact_id'=>0],['customer_contact_none'=>'0','customer_contact_id'=>0]] as $post){
    try{$service->save($pdo,$id,$id?$offer:[],$base+$post,7);throw new RuntimeException('Offer without contact accepted while setting is off');}
    catch(App\Services\OfferFormValidationException $e){same('contact_required',$e->errorCode,'Off');}
    same('Vorher',$pdo->query('SELECT title FROM offers')->fetchColumn());same(1,(int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn());
}

// Einstellung an: nur die ausdrückliche Auswahl erlaubt "ohne Ansprechpartner".
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('offer_contact_optional','1',1)");
same(true,App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,null),'Enabled legacy');
try{$service->save($pdo,1,$offer,$base+['customer_contact_id'=>0],7);throw new RuntimeException('Forgotten contact accepted');}
catch(App\Services\OfferFormValidationException $e){same('contact_required',$e->errorCode,'Forgotten');}
// Ein mitgesendeter Kontakt wird bei "Kein Ansprechpartner" verworfen, auch die Zusatzkontakte.
$saved=$service->save($pdo,1,$offer,$base+['customer_contact_none'=>'1','customer_contact_id'=>10,'customer_contact_ids'=>[10],'customer_contact_email_ids'=>[10],'title'=>'Ohne Kontakt'],7);
same(0,$saved['customer_contact_id'],'Saved contact');same([],$saved['customer_contact_ids'],'Saved ids');same([],$saved['customer_contact_email_ids'],'Saved mail ids');
$row=$pdo->query('SELECT title,customer_contact_id FROM offers WHERE id=1')->fetch();
same('Ohne Kontakt',$row['title']);same(null,$row['customer_contact_id'],'Stored contact');
// Fremder Kontakt bleibt ungültig, wenn die Checkbox nicht gesetzt ist.
try{$service->save($pdo,1,$offer,$base+['customer_contact_id'=>999],7);throw new RuntimeException('Foreign contact accepted');}
catch(App\Services\OfferFormValidationException $e){same('contact_invalid',$e->errorCode,'Invalid');}
// Normaler Weg mit Kontakt bleibt unverändert.
$service->save($pdo,1,$offer,$base+['customer_contact_id'=>10,'title'=>'Mit Kontakt'],7);
same(10,(int)$pdo->query('SELECT customer_contact_id FROM offers WHERE id=1')->fetchColumn(),'Contact restored');

// Mandantenwert: getrennt je Mandant aus tenant_offer_numbering_defaults; der Wenzel-Altwert gilt nicht für andere Mandanten.
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT)");
$pdo->exec("INSERT INTO app_tenants VALUES(2,'logistik','Logistik'),(3,'wecombi','WeCombi')");
$pdo->exec('CREATE TABLE tenant_offer_numbering_defaults(tenant_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER)');
App\Core\DatabaseSchema::forget($pdo);
$pdo->exec("INSERT INTO tenant_offer_numbering_defaults VALUES(3,'{\"default_validity_days\":\"14\",\"default_currency\":\"EUR\",\"default_wenzel_contact_id\":\"0\",\"offer_contact_optional\":\"1\"}',1)");
$pdo->exec("INSERT INTO tenant_offer_numbering_defaults VALUES(2,'{\"default_validity_days\":\"14\",\"default_currency\":\"EUR\",\"default_wenzel_contact_id\":\"0\"}',1)");
same(true,App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,3),'Tenant 3 enabled');
same(false,App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,2),'Tenant 2 existing JSON without key');
echo "offer contact optional tests passed\n";
}
