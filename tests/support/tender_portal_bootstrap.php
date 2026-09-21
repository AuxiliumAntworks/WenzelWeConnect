<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
$_ENV['APP_KEY'] ??= 'fixture-only-master-key-for-portal-tests-2026';
final class TenderPortalTestPdo extends \Pdo\Sqlite {
 public function lastInsertIdForTable(string $table): string|false { return $this->lastInsertId(); }
 public function __construct(){parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);$this->createFunction('NOW',fn()=>date('Y-m-d H:i:s'));}
 public function query(string $query,?int $mode=null,mixed ...$args):PDOStatement|false {
  if(preg_match('/^SHOW TABLES LIKE (.+)$/',$query,$m))$query="SELECT name FROM sqlite_master WHERE type='table' AND name=".$m[1];
  if(preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$query,$m))$query='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')';
  return $mode===null?parent::query($query):parent::query($query,$mode,...$args);
 }
}
function portalFixture(): PDO {
 $pdo=new TenderPortalTestPdo();
 $schema=file_get_contents(__DIR__.'/../../_database/migrations/318_tender_portals.sql');
 $schema=str_replace('id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','id INTEGER PRIMARY KEY AUTOINCREMENT',$schema);
 $schema=preg_replace('/^    INDEX .*\n/m','',$schema);$schema=preg_replace('/,\s*\) ENGINE=.*;/s',');',$schema);$pdo->exec($schema);
 $pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT)');$pdo->exec("INSERT INTO customers VALUES(1,'Müller & Söhne'),(2,'Zweite Firma')");
 $pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT,is_active INTEGER)');$pdo->exec("INSERT INTO users VALUES(1,'Zeno Adler','adler@example.test','active',1),(2,'Anna Berger','berger@example.test','active',1),(3,'Inaktiver User','inactive@example.test','inactive',0)");
 $pdo->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT)');$pdo->prepare('INSERT INTO offer_settings VALUES(?,?)')->execute(['customer_request_access_crypto_secret',base64_encode(str_repeat('fixture-only-key',2))]);
 $pdo->exec('CREATE TABLE user_preferences(user_id INTEGER,preference_key TEXT,preference_value TEXT)');
 return $pdo;
}
function portalInput(): array { return ['name'=>'Portal Ä','customer_id'=>1,'url'=>'https://portal.example.test/login','username'=>'demo-user','password'=>' leading ä password ','responsible_user_id'=>1,'reminder_enabled'=>1,'login_interval_days'=>30,'next_login_due'=>date('Y-m-d'),'is_active'=>1]; }
function portalCheck(bool $value,string $message): void { if(!$value)throw new RuntimeException($message); }
function portalReject(callable $fn): void { try{$fn();}catch(DomainException){return;}throw new RuntimeException('Expected rejection'); }
