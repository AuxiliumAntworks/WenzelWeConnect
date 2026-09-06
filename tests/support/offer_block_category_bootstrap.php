<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/bootstrap.php';

final class CategoryTestPdo extends \Pdo\Sqlite
{
    public string $metadataFailure = '';
    public array $queries = [];

    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createFunction('NOW', static fn() => '2026-09-06 12:00:00');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queries[] = $query;
        if ($this->metadataFailure !== '' && str_starts_with($query, $this->metadataFailure)) {
            throw new PDOException('Metadata unavailable');
        }
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $match)) {
            $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$match[1];
        } elseif (preg_match('/^SHOW COLUMNS FROM (\w+) LIKE (.+)$/', $query, $match)) {
            $query = 'SELECT name FROM pragma_table_info('.$this->quote($match[1]).') WHERE name LIKE '.$match[2];
        }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false {
        $query = str_replace('ON DUPLICATE KEY UPDATE area_key=area_key', 'ON CONFLICT(area_key) DO NOTHING', $query);
        return parent::prepare($query, $options);
    }
}

function categoryTestSchema(PDO $pdo): void {
    $pdo->exec('CREATE TABLE offer_block_groups (id INTEGER PRIMARY KEY,code TEXT COLLATE NOCASE,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER)');
    $pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY,group_code TEXT,code TEXT,block_type TEXT,config_json TEXT,updated_at TEXT,is_active INTEGER,deleted_at TEXT,structure_area_key TEXT,default_data_json TEXT)');
}

function categoryTestBlock(PDO $pdo, array $data): void {
    $data += ['group_code'=>'general','block_type'=>'wrong','config_json'=>'{}','updated_at'=>'old timestamp','is_active'=>1,'deleted_at'=>null,'structure_area_key'=>'general','default_data_json'=>'{"kept":"Größe & Süd"}'];
    $pdo->prepare('INSERT INTO offer_blocks ('.implode(',', array_keys($data)).') VALUES ('.implode(',', array_fill(0,count($data),'?')).')')->execute(array_values($data));
}

function categorySame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) { throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual)); }
}
