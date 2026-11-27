<?php
declare(strict_types=1);
require_once __DIR__.'/mail_communication_bootstrap.php';
// Local test installation: external services (VIES) are never called without an injected transport.
$_ENV['APP_ENV']='local';
// Die Tests des bisherigen Abgleichs prüfen dessen Schreiblogik weiter; im Betrieb ist sie abgeschaltet (Adresspool Paket 2,
// ShippingnetAddressWriteGate, abgesichert durch tests/customer_source_shippingnet_mariadb_test.php).
\App\Services\ShippingnetAddressWriteGate::$enabled=true;
final class ShippingnetAddressTestPdo extends \Pdo\Sqlite
{
    public array $queries=[];
    public function __construct() { parent::__construct('sqlite::memory:'); $this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC); $this->createFunction('NOW',static fn()=>date('Y-m-d H:i:s')); }
    private function sql(string $sql): string {
        $this->queries[]=$sql;
        if (preg_match('/\brevenue_|shippingnet_company_import_/i',$sql)) throw new RuntimeException('Company reconciliation must not use legacy or revenue tables');
        if (preg_match('/^SHOW TABLES LIKE (.+)$/',$sql,$m)) return 'SELECT name FROM sqlite_master WHERE type=\'table\' AND name LIKE '.$m[1];
        if (preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$sql,$m)) return 'SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')';
        $sql=str_replace(' FOR UPDATE','',$sql);
        if(str_contains($sql,' ON DUPLICATE KEY UPDATE ')) {
            [$sql,$updates]=explode(' ON DUPLICATE KEY UPDATE ',$sql,2);
            $updates=preg_replace('/VALUES\(`?(\w+)`?\)/','excluded.$1',$updates);
            $sql.=' ON CONFLICT(setting_key) DO UPDATE SET '.$updates;
        }
        return $sql;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {return parent::prepare($this->sql($query),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {return $fetchMode===null ? parent::query($this->sql($query)) : parent::query($this->sql($query),$fetchMode,...$args);}
}

function shippingnetAddressFixture(): ShippingnetAddressTestPdo
{
$pdo=new ShippingnetAddressTestPdo();
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY AUTOINCREMENT, main_customer_number TEXT UNIQUE, external_customer_id TEXT, name TEXT, legal_name TEXT, name_addition TEXT, street TEXT,zip TEXT,city TEXT,country_code TEXT,phone TEXT,email TEXT,uid_number TEXT,source TEXT,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY AUTOINCREMENT,customer_id INTEGER,address_type TEXT,label TEXT,note TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE customer_external_ids(id INTEGER PRIMARY KEY AUTOINCREMENT,source TEXT,external_address_id TEXT,customer_id INTEGER,customer_address_id INTEGER,source_customer_number TEXT,source_customer_name TEXT,is_active INTEGER,is_customer_flag INTEGER,shippingnet_seen_at TEXT,shippingnet_missing_since TEXT,shippingnet_missing_ack_at TEXT,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE shippingnet_address_runs(id INTEGER PRIMARY KEY AUTOINCREMENT,filename TEXT,sha256 TEXT,source_mtime INTEGER,status TEXT,result_json TEXT,archive_path TEXT,notification_status TEXT,notification_error TEXT,created_by INTEGER,created_at TEXT,UNIQUE(filename,sha256))');
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec("INSERT INTO customers(id,main_customer_number,external_customer_id,name,zip,city,country_code,uid_number) VALUES(1,'K001','001','Müller Logistik GmbH','8010','Graz','AT','ATU12345678'),(2,'K002',NULL,'Alpen Transporte GmbH','6020','Innsbruck','AT',NULL),(3,'K003',NULL,'Fehlend AG','1010','Wien','AT',NULL)");
$pdo->exec("INSERT INTO customer_external_ids(source,external_address_id,customer_id,source_customer_number,source_customer_name,is_active) VALUES('shippingnet','ADDRESS-OLD',3,'MISSING','Fehlend AG',1)");
return $pdo;
}
