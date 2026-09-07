<?php
declare(strict_types=1);

namespace App\Core {
    final class Audit {
        public static array $events = [];
        public static function log(string $event, ?int $userId = null, ?string $entity = null, ?string $id = null, ?array $data = null): void {
            self::$events[] = compact('event', 'userId', 'entity', 'id', 'data');
        }
    }
}
namespace {
require_once dirname(__DIR__, 2).'/app/bootstrap.php';
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }

/** Execute data SQL on SQLite; adapt only MySQL metadata/DDL and UPDATE LIMIT. */
final class OfferTrashTestPdo extends \Pdo\Sqlite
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
    private function record(string $query): void {
        $this->queries[] = $query;
        if ($this->failure !== '' && str_starts_with($query, $this->failure)) {
            throw new PDOException('Test database failure');
        }
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->record($query);
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $m)) {
            $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1];
        } elseif (preg_match('/^SHOW COLUMNS FROM offers LIKE (.+)$/', $query, $m)) {
            $query = "SELECT name FROM pragma_table_info('offers') WHERE name LIKE ".$m[1];
        } elseif ($query === "SHOW INDEX FROM offers WHERE Key_name='idx_offers_hidden_at'") {
            $query = "SELECT name FROM sqlite_master WHERE type='index' AND name='idx_offers_hidden_at'";
        }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->record($query);
        // SQLite accepts repeated named placeholders; native MySQL prepares do not.
        preg_match_all('/:[a-zA-Z_]\w*/', $query, $matches);
        trashSame(count($matches[0]), count(array_unique($matches[0])), 'Unique native PDO placeholders');
        if (str_starts_with($query, 'UPDATE offers ')) { $query = preg_replace('/ LIMIT 1$/', '', $query); }
        return parent::prepare($query, $options);
    }
    public function exec(string $statement): int|false {
        $this->record($statement);
        if (str_starts_with($statement, 'ALTER TABLE offers ADD COLUMN ')) {
            $statement = preg_replace('/ AFTER \w+$/', '', $statement);
        } elseif ($statement === 'ALTER TABLE offers ADD INDEX idx_offers_hidden_at (hidden_at)') {
            $statement = 'CREATE INDEX idx_offers_hidden_at ON offers (hidden_at)';
        }
        return parent::exec($statement);
    }
}
function trashSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) { throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual)); }
}
function trashThrows(callable $call, string $message): void {
    try { $call(); } catch (Throwable $e) { trashSame($message, $e->getMessage(), 'Expected exception'); return; }
    throw new RuntimeException('Expected exception: '.$message);
}
function trashFixture(bool $visibility = true): OfferTrashTestPdo {
    $pdo = new OfferTrashTestPdo();
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
    $pdo->exec("INSERT INTO users VALUES (7,'Müller & Söhne'),(9,'Österreich')");
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, main_customer_number TEXT)');
    $pdo->exec("INSERT INTO customers VALUES (1,'Größe & Süd','00123'),(2,'Zweiter Kunde','00456')");
    $pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, customer_id INTEGER, offer_number TEXT, title TEXT, project_name TEXT, status TEXT, updated_by INTEGER, updated_at TEXT'.($visibility ? ', hidden_at TEXT, hidden_by INTEGER, hidden_reason TEXT, restored_at TEXT, restored_by INTEGER' : '').')');
    $pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,project_name,status,updated_by,updated_at) VALUES (11,1,'A-Ö-001','Lieferung Süd','Straße','draft',9,'2026-01-01 10:00:00'),(12,2,'A-002','Transport West','Projekt Nord','sent',7,'2026-01-02 10:00:00')");
    foreach (['offer_block_instances','offer_documents','offer_mail_log','leads','offer_notes','spot_price_requests'] as $table) {
        $pdo->exec('CREATE TABLE '.$table.' (id INTEGER PRIMARY KEY, offer_id INTEGER, payload TEXT)');
        $pdo->exec("INSERT INTO ".$table." VALUES (1,11,'Größe & Süd'),(2,12,'Unverändert')");
    }
    if ($visibility) { $pdo->exec('CREATE INDEX idx_offers_hidden_at ON offers (hidden_at)'); }
    $pdo->queries = [];
    App\Core\Audit::$events = [];
    return $pdo;
}
function trashOffer(PDO $pdo, int $id = 11): array {
    $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id'); $stmt->execute([':id'=>$id]); return $stmt->fetch();
}
function trashRelated(PDO $pdo): array {
    $rows = [];
    foreach (['offer_block_instances','offer_documents','offer_mail_log','leads','offer_notes','spot_price_requests'] as $table) {
        $rows[$table] = $pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();
    }
    return $rows;
}
}
