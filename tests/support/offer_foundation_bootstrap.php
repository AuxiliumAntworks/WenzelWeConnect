<?php
declare(strict_types=1);
require_once __DIR__.'/offer_trash_bootstrap.php';

/** Real data SQL, with MySQL metadata, DDL and locking syntax adapted for SQLite. */
final class OfferFoundationTestPdo extends \Pdo\Sqlite
{
    public array $queries = [];
    public string $failure = '';
    public bool $noisyInsertId = false;
    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createFunction('NOW', static fn(): string => '2026-09-06 12:34:56');
    }
    private function sql(string $sql): string {
        $this->queries[] = $sql;
        if ($this->failure !== '' && str_starts_with($sql, $this->failure)) { throw new PDOException('Test database failure'); }
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $sql, $m)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1];
        }
        if (preg_match('/^SHOW COLUMNS FROM `?(\w+)`?(?: LIKE (.+))?$/', $sql, $m)) {
            return 'SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'.(isset($m[2])?' WHERE name LIKE '.$m[2]:'');
        }
        if (preg_match('/^SHOW INDEX FROM (\w+) WHERE Key_name=(.+)$/', $sql, $m)) {
            if ($m[1] === 'cooperation_agreements') { return "SELECT 'uq_cooperation_offer'"; }
            return "SELECT name FROM sqlite_master WHERE type='index' AND tbl_name=".$this->quote($m[1]).' AND name='.$m[2];
        }
        if (preg_match('/^ALTER TABLE (\w+) ADD (?:UNIQUE KEY|INDEX) (\w+) (\(.+\))$/', $sql, $m)) {
            return 'CREATE '.(str_contains($sql,'UNIQUE')?'UNIQUE ':'').'INDEX '.$m[2].' ON '.$m[1].' '.$m[3];
        }
        $sql = preg_replace('/ FOR UPDATE\b/', '', $sql);
        $sql = preg_replace('/ AFTER \w+$/', '', $sql);
        if (str_starts_with($sql, 'DELETE FROM') || str_starts_with($sql, 'UPDATE')) { $sql = preg_replace('/ LIMIT 1$/', '', $sql); }
        if (str_starts_with($sql, 'CREATE TABLE')) {
            $sql = preg_replace('/(?:BIGINT|INT) UNSIGNED (?:NOT NULL )?AUTO_INCREMENT PRIMARY KEY/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
            $sql = preg_replace('/UNIQUE KEY \w+ \(/', 'UNIQUE (', $sql);
            $sql = preg_replace('/,\s*(?:KEY|INDEX) \w+ \([^)]*\)/', '', $sql);
            $sql = preg_replace('/\) ENGINE=InnoDB.*$/s', ')', $sql);
        }
        $sql = str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $sql);
        if (str_contains($sql, 'ON DUPLICATE KEY UPDATE')) {
            $sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(setting_key) DO UPDATE SET', $sql);
            $sql = preg_replace('/VALUES\((`?\w+`?)\)/', 'excluded.$1', $sql);
        }
        return $sql;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        $sql=$this->sql($query);return $fetchMode===null ? parent::query($sql) : parent::query($sql,$fetchMode,...$args);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        preg_match_all('/:[a-zA-Z_]\w*/', $query, $m);
        trashSame(count($m[0]),count(array_unique($m[0])),'Native PDO placeholders must be unique');
        return parent::prepare($this->sql($query), $options);
    }
    public function exec(string $statement): int|false { return parent::exec($this->sql($statement)); }
    public function lastInsertId(?string $name = null): string|false { return $this->noisyInsertId ? '999999' : parent::lastInsertId($name); }
}
function db_table_exists(PDO $pdo, string $table): bool { return App\Core\DatabaseSchema::tableExists($pdo,$table); }
function db_table_columns(PDO $pdo, string $table, bool $refresh=false): array { return App\Core\DatabaseSchema::columns($pdo,$table); }
function db_has_column(PDO $pdo, string $table, string $column): bool { return App\Core\DatabaseSchema::hasColumn($pdo,$table,$column); }
function wenzel_contact_display_name(array $row): string { return trim((string)($row['name']??'')) ?: trim(($row['title']??'').' '.($row['first_name']??'').' '.($row['last_name']??'')); }
function foundationFixture(bool $settings=true): OfferFoundationTestPdo {
    $pdo=new OfferFoundationTestPdo();
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT)');
    $pdo->exec("INSERT INTO customers VALUES (1,'Müller & Söhne','K001')");
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
    $pdo->exec("INSERT INTO users VALUES (7,'Größe & Süd','south@example.test','active'),(8,'Eingeladen','invite@example.test','invited'),(9,'Inaktiv','inactive@example.test','inactive')");
    $pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY AUTOINCREMENT, offer_number TEXT UNIQUE, title TEXT, customer_id INTEGER, customer_contact_id INTEGER, version_root_id INTEGER,version_number INTEGER,source_offer_id INTEGER,status TEXT,approval_status TEXT,offer_date TEXT,valid_until TEXT,currency TEXT,internal_note TEXT,customer_note TEXT,load_securing_mode TEXT,load_securing_requirements TEXT,show_load_securing INTEGER,customer_reminder_days INTEGER,sales_reminder_days INTEGER,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT,public_token TEXT,sent_at TEXT)');
    $pdo->exec("INSERT INTO offers (id,offer_number,title,customer_id,customer_contact_id,status,approval_status,internal_note,created_by,updated_by,public_token,sent_at) VALUES (11,'AN26-00001','  Größe & Süd  ',1,21,'accepted','approved','Notiz Ö',9,9,'do-not-copy','2026-09-01')");
    $pdo->exec('CREATE TABLE customer_contacts (id INTEGER PRIMARY KEY,customer_id INTEGER,title TEXT,first_name TEXT,last_name TEXT,position TEXT,department TEXT,email TEXT,status TEXT,is_primary INTEGER,is_offer_contact INTEGER)');
    $pdo->exec("INSERT INTO customer_contacts VALUES (21,1,'Dr.','Jörg','Müller','','','contact@example.test','active',1,1)");
    $pdo->exec('CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,block_id INTEGER,block_code TEXT,group_code TEXT,display_number TEXT,document_sort_order INTEGER,title TEXT,content TEXT,data_json TEXT,page_hint TEXT,sort_order INTEGER,is_enabled INTEGER,edit_status TEXT,required_hint TEXT,sector_code TEXT,text_align TEXT,page_break_mode TEXT,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
    $st=$pdo->prepare('INSERT INTO offer_block_instances (offer_id,block_id,block_code,title,content,data_json,sort_order,is_enabled) VALUES (11,1,:code,:title,:content,:json,10,1)');
    $st->execute([':code'=>'freight.spot',':title'=>'Österreich',':content'=>'Preis & Größe',':json'=>'{"spot_rows":[{"price":"12,50 €","loading_type":"side_rear"}],"snapshot":{"ä":"Öß"}}']);
    $pdo->exec("INSERT INTO offer_block_instances (offer_id,block_id,block_code,title,sort_order,is_enabled) VALUES (11,2,'optional','Inaktiv',20,0)");
    $pdo->exec('CREATE TABLE offer_documents (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,document_type TEXT,file_name TEXT,file_path TEXT,mime_type TEXT,file_size INTEGER,created_by INTEGER,archive_event TEXT,offer_status_snapshot TEXT,sha256 TEXT,archived_at TEXT,is_immutable INTEGER,created_at TEXT)');
    if($settings){$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');}
    if ($settings) { foundationSetting($pdo, 'offer_number_format', 'AN26-{number:5}'); }
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    App\Core\Audit::$events=[];$pdo->queries=[];
    return $pdo;
}
function foundationSetting(PDO $pdo,string $key,string $value): void {
    App\Services\OfferSettingStore::ensure($pdo,$key,$value);
    $st=$pdo->prepare('UPDATE offer_settings SET setting_value=:value WHERE setting_key=:key');$st->execute([':value'=>$value,':key'=>$key]);
}
