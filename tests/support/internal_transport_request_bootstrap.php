<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static array $allowed=['customers.view','customers.edit','offers.mail'];
        public static function requirePermission(string $permission): void { if (!in_array($permission,self::$allowed,true)) { throw new \RuntimeException('Forbidden',403); } }
    }
}
namespace App\Services {
    final class PublicRequestMailService {
        public static array $sent=[];
        public static bool $success=true;
        public static function sendNotification(mixed ...$args): bool { self::$sent[]=$args;return self::$success; }
    }
    final class CustomerActivityNotificationService {
        public static int $calls=0;
        public static function notify(mixed ...$args): void { ++self::$calls; }
    }
    final class LeadSchemaService {
        public static function ensure(\PDO $pdo): bool { return true; }
        public static function ensureDocuments(\PDO $pdo): void {
            $pdo->exec('CREATE TABLE IF NOT EXISTS lead_documents (id INTEGER PRIMARY KEY, lead_id INTEGER, uploaded_by INTEGER, original_name TEXT, stored_name TEXT, mime_type TEXT, file_size INTEGER, storage_path TEXT, created_at TEXT)');
        }
    }
}
namespace {
    require __DIR__.'/../../vendor/autoload.php';
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    function require_login(): void {}
    function current_user_id(): int { return 1; }
    function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'fixture') { throw new RuntimeException('CSRF',419); } }
    function csrf_field(): string { return '<input type="hidden" name="_csrf" value="fixture">'; }
    function page_start(string $title,string $subtitle=''): void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script><link rel="stylesheet" href="/assets/admin/admin-pro.css"><script src="/assets/admin/country-select.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'; }
    function page_end(): void { echo '</main></body></html>'; }
    final class InternalRequestPdo extends \Pdo\Sqlite {
        public function query(string $sql,?int $fetchMode=null,mixed ...$args): \PDOStatement|false {
            if (preg_match('/^SHOW TABLES LIKE (.+)$/',$sql,$m)) { $sql="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1]; }
            if (preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$sql,$m)) { $sql='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'; }
            return $fetchMode===null ? parent::query($sql) : parent::query($sql,$fetchMode,...$args);
        }
        public function exec(string $sql): int|false {
            $sql=preg_replace('/BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY/','INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
            $sql=preg_replace('/\s+UNSIGNED\b/','',$sql);
            $sql=preg_replace('/, INDEX \w+ \([^)]*\)/','',$sql);
            $sql=preg_replace('/ ENGINE=InnoDB.*$/','',$sql);
            return parent::exec($sql);
        }
    }
    function internalRequestFixture(): PDO {
        $pdo=new InternalRequestPdo('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);$pdo->createFunction('NOW',static fn()=>'2026-09-21 12:00:00');
        (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
        $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,email TEXT,phone TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,status TEXT,main_customer_number TEXT);
            INSERT INTO customers VALUES(1,'Musterkunde & Partner','kunde@example.test','123','Teststraße 1','8200','Gleisdorf','AT','active','K001'),(2,'Zweiter Kunde','zweiter@example.test','','','','','AT','active','K002');
            CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER,first_name TEXT,last_name TEXT,email TEXT,phone TEXT,status TEXT);
            INSERT INTO customer_contacts VALUES(11,1,'Alex','Muster','alex@example.test','456','active'),(22,2,'Andere','Person','andere@example.test','','active');
            CREATE TABLE wenzel_contacts(id INTEGER PRIMARY KEY,name TEXT,email TEXT,is_active INTEGER);
            INSERT INTO wenzel_contacts VALUES(5,'Bearbeiter','bearbeiter@example.test',1),(6,'Ohne Konto','ohne@example.test',1),(7,'Inaktiv','inaktiv@example.test',0),(8,'E-Mail-Zuordnung','email@example.test',1);
            CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT,wenzel_contact_id INTEGER);
            INSERT INTO users VALUES(1,'Ersteller','ersteller@example.test','active',NULL),(2,'Bearbeiter','login@example.test','active',5),(3,'E-Mail-Konto','email@example.test','active',NULL);
            CREATE TABLE leads(id INTEGER PRIMARY KEY,customer_id INTEGER,customer_contact_id INTEGER,responsible_user_id INTEGER,created_by INTEGER,updated_by INTEGER,lead_type_code TEXT,status_code TEXT,subject TEXT,description TEXT,source TEXT,source_reference TEXT,metadata_json TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE lead_entries(id INTEGER PRIMARY KEY,lead_id INTEGER,user_id INTEGER,entry_text TEXT,result_code TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT);
            INSERT INTO offer_settings VALUES('app_base_url','https://weconnect.example.test');");
        App\Services\PublicRequestRepository::ensureSchema($pdo);
        return $pdo;
    }
    function internalRequestInput(): array {
        return ['customer_id'=>'1','recipient_id'=>'5','customer_contact_id'=>'11','email'=>'alex@example.test','phone'=>'456','service_type'=>'general_cargo','pickup_country'=>'AT','pickup_city'=>'Gleisdorf','delivery_country'=>'DE','delivery_city'=>'Hamburg','load_items'=>[['quantity'=>'2','package_type'=>'carton','weight_per_colli_kg'=>'20','length_cm'=>'100','width_cm'=>'50','height_cm'=>'40','stackable'=>'no','goods_description'=>'Testware']]];
    }
    function internalCheck(bool $condition,string $message): void { if (!$condition) { throw new RuntimeException($message); } }
}
