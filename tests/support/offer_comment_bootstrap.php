<?php
declare(strict_types=1);
namespace App\Core {
    final class Audit {
        public static array $events = [];
        public static function log(string $event, ?int $userId = null, ?string $entity = null, ?string $id = null, ?array $data = null): void {
            self::$events[] = compact('event','userId','entity','id','data');
        }
    }
}
namespace App\Services {
    final class LeadSchemaService {
        public static function ensure(\PDO $pdo): bool {
            $pdo->schemaCalls[]='leads';
            if ($pdo->leadSchemaFailure) { throw new \RuntimeException('Lead schema failed'); }
            return true;
        }
    }
}
namespace {
require_once dirname(__DIR__,2).'/app/bootstrap.php';

final class OfferCommentTestPdo extends \Pdo\Sqlite
{
    public string $failure = '';
    public array $queries = [];
    public array $schemaCalls = [];
    public bool $leadSchemaFailure = false;
    public bool $calendarSchemaFailure = false;

    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
        $this->createFunction('NOW',static fn(): string => '2026-09-06 12:34:56');
    }
    private function record(string $query): void {
        $this->queries[]=$query;
        if ($this->failure !== '' && str_starts_with($query,$this->failure)) { throw new PDOException('Test database failure'); }
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->record($query);
        if (preg_match('/^SHOW TABLES LIKE (.+)$/',$query,$m)) {
            $query="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1];
        } elseif (preg_match('/^SHOW COLUMNS FROM (\w+) LIKE (.+)$/',$query,$m)) {
            $query='SELECT name FROM pragma_table_info('.$this->quote($m[1]).') WHERE name LIKE '.$m[2];
        }
        return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$fetchModeArgs);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->record($query); return parent::prepare($query,$options);
    }
    public function exec(string $statement): int|false {
        $this->record($statement);
        if (str_starts_with($statement,'CREATE TABLE IF NOT EXISTS offer_notes')) {
            $statement=str_replace('BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY AUTOINCREMENT',$statement);
            $statement=preg_replace('/,\s*INDEX \w+ \(\w+\)/','',$statement);
            $statement=preg_replace('/\) ENGINE=InnoDB.*$/s',')',$statement);
        }
        return parent::exec($statement);
    }
}
function commentSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) { throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual)); }
}
function commentThrows(callable $call, string $message): void {
    try { $call(); } catch (Throwable $e) { commentSame($message,$e->getMessage(),'Expected failure'); return; }
    throw new RuntimeException('Expected exception: '.$message);
}
function commentFixture(bool $deletedColumn = true): OfferCommentTestPdo {
    $pdo=new OfferCommentTestPdo();
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT)');
    $pdo->exec("INSERT INTO users VALUES (2,'Zweiter Benutzer'),(7,'Müller & Söhne'),(9,'Ersteller'),(10,'Bearbeiter')");
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT)');
    $pdo->exec("INSERT INTO customers VALUES (1,'Größe & Süd','00123')");
    $pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY,customer_id INTEGER,customer_contact_id INTEGER,offer_number TEXT,title TEXT,updated_by INTEGER,created_by INTEGER)');
    $pdo->exec("INSERT INTO offers VALUES (11,1,33,'A-Ö-001','Lieferung Süd',10,9),(12,1,NULL,'','',0,9),(13,1,NULL,'','',0,0),(14,999,NULL,'','',0,0)");
    $pdo->exec('CREATE TABLE leads (id INTEGER PRIMARY KEY AUTOINCREMENT,customer_id INTEGER,customer_contact_id INTEGER,offer_id INTEGER,responsible_user_id INTEGER,created_by INTEGER,updated_by INTEGER,lead_type_code TEXT,status_code TEXT,subject TEXT,location TEXT,description TEXT,result_text TEXT,start_at TEXT,end_at TEXT,follow_up_at TEXT,completed_at TEXT,source TEXT,source_reference TEXT UNIQUE,metadata_json TEXT,created_at TEXT,updated_at TEXT'.($deletedColumn?',deleted_at TEXT':'').')');
    $pdo->exec('CREATE TABLE lead_entries (id INTEGER PRIMARY KEY AUTOINCREMENT,lead_id INTEGER,user_id INTEGER,entry_text TEXT,result_code TEXT,follow_up_at TEXT,created_at TEXT,updated_at TEXT)');
    $pdo->queries=[];
    App\Core\Audit::$events=[];
    return $pdo;
}
// Existing lead/calendar initialization and status catalog are integration boundaries.
function wenzel_lead_calendar_schema_ensure(PDO $pdo): void {
    $pdo->schemaCalls[]='calendar';
    if ($pdo->calendarSchemaFailure) { throw new RuntimeException('Calendar schema failed'); }
}
function wenzel_lead_status_label(string $code): string { return ['open'=>'Offen','closed'=>'Erledigt'][$code] ?? ucfirst(str_replace('_',' ',$code)); }
function current_user_id(): int { return $GLOBALS['commentTestActor'] ?? 0; }
function wenzel_absolute_admin_url(string $path): string { return 'https://example.test'.$path; }
}
