<?php
declare(strict_types=1);
require_once __DIR__.'/offer_trash_bootstrap.php';

/** Real SQLite data operations with narrow adaptations for the retained MySQL SQL. */
final class OfferStatusTestPdo extends \Pdo\Sqlite
{
    public array $queries = [];
    public string $failure = '';
    public string $now = '2026-09-06 12:34:56';
    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createFunction('NOW', fn(): string => $this->now);
    }
    private function record(string $sql): void {
        $this->queries[] = $sql;
        if ($this->failure !== '' && str_starts_with($sql, $this->failure)) { throw new PDOException('Test database failure'); }
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->record($query);
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $m)) {
            $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1];
        } elseif (preg_match('/^SHOW COLUMNS FROM (\w+) LIKE (.+)$/', $query, $m)) {
            $query = 'SELECT name FROM pragma_table_info('.$this->quote($m[1]).') WHERE name LIKE '.$m[2];
        }
        if(preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/',$query,$m)){$query='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')';}
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->record($query);
        preg_match_all('/:[a-zA-Z_]\w*/', $query, $matches);
        trashSame(count($matches[0]), count(array_unique($matches[0])), 'Unique native PDO placeholders');
        if (str_contains($query, 'ON DUPLICATE KEY UPDATE')) {
            $query = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT('.(str_starts_with($query, 'INSERT INTO offer_settings') ? 'setting_key' : 'status_key').') DO UPDATE SET', $query);
            $query = preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $query);
        }
        $query=preg_replace('/ FOR UPDATE\b/','',$query);
        return parent::prepare($query, $options);
    }
    public function exec(string $statement): int|false {
        $this->record($statement);
        if (str_starts_with($statement, 'CREATE TABLE IF NOT EXISTS offer_rejection_reasons')) {
            $statement = str_replace('INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $statement);
            $statement = preg_replace('/,\s*KEY idx_offer_rejection_reasons_active_sort \(is_active, sort_order\)/', '', $statement);
            $statement = preg_replace('/\) ENGINE=InnoDB.*$/s', ')', $statement);
        }
        if (str_starts_with($statement, 'ALTER TABLE offers ADD COLUMN')) { $statement = preg_replace('/ AFTER \w+$/', '', $statement); }
        return parent::exec($statement);
    }
}
function statusFixture(bool $catalog = true, bool $editColumns = true): OfferStatusTestPdo {
    $pdo = new OfferStatusTestPdo();
    $pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, status TEXT, updated_at TEXT, sent_at TEXT, delivered_at TEXT, downloaded_at TEXT, customer_response_at TEXT'.($editColumns?',sent_edit_unlocked_at TEXT,sent_edit_unlocked_by INTEGER':'').')');
    $pdo->exec("INSERT INTO offers (id,status,updated_at,sent_at) VALUES (11,'draft','2026-01-01 10:00:00',NULL),(12,'accepted','2026-01-01 10:00:00','2026-01-01 10:00:00')");
    if ($catalog) { $pdo->exec('CREATE TABLE offer_statuses (status_key TEXT PRIMARY KEY,label TEXT,sort_order INTEGER,is_active INTEGER,is_final INTEGER,reminder_customer_enabled INTEGER,reminder_sales_enabled INTEGER,created_at TEXT,updated_at TEXT)'); }
    $pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
    $pdo->queries = []; App\Core\Audit::$events = [];
    return $pdo;
}
