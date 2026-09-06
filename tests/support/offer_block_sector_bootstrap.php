<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/app/bootstrap.php';

final class SectorTestPdo extends \Pdo\Sqlite
{
    public string $failure = '';
    public array $queries = [];

    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createFunction('NOW', static fn(): string => '2026-09-06 12:00:00');
    }

    private function record(string $query): void {
        $this->queries[] = $query;
        if ($this->failure !== '' && str_starts_with($query, $this->failure)) {
            throw new PDOException('Sector test failure');
        }
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->record($query);
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $m)) {
            $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1];
        } elseif (preg_match('/^SHOW COLUMNS FROM (\w+) LIKE (.+)$/', $query, $m)) {
            $query = 'SELECT name FROM pragma_table_info('.$this->quote($m[1]).') WHERE name LIKE '.$m[2];
        }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->record($query);
        return parent::prepare($query, $options);
    }

    public function exec(string $statement): int|false {
        $this->record($statement);
        return parent::exec((string)preg_replace('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci$/', ')', $statement));
    }
}

function sectorSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) { throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual)); }
}

function sectorTestCatalog(PDO $pdo): void {
    $pdo->exec('CREATE TABLE offer_block_sectors (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
    $pdo->exec("INSERT INTO offer_block_sectors VALUES ('general','Allgemein','',10,1,'old','old'),('road','Straße & Süd','',20,1,'old','old'),('rail','Schiene','',30,1,'old','old'),('inactive','Stillgelegt','',40,0,'old','old'),('same','Schiene','',50,1,'old','old')");
}

function sectorTestAssignments(PDO $pdo, bool $legacy = true, bool $mapping = true): void {
    $pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY,name TEXT'.($legacy ? ',sector_code TEXT' : '').')');
    $pdo->exec('INSERT INTO offer_blocks VALUES (1,\'Größe\''.($legacy ? ",'inactive'" : '').'),(2,\'Unberührt\''.($legacy ? ",'rail'" : '').')');
    if ($mapping) {
        $pdo->exec('CREATE TABLE offer_block_sector_map (block_id INTEGER,sector_code TEXT,sort_order INTEGER,created_at TEXT,updated_at TEXT)');
        $pdo->exec("INSERT INTO offer_block_sector_map VALUES (1,' rail ',10,'old','old'),(1,'road',20,'old','old'),(1,'road',30,'old','old'),(1,'',40,'old','old'),(2,'rail',10,'old','old')");
    }
}
