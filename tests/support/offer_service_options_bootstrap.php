<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/bootstrap.php';
require_once __DIR__.'/settings_reader_stub.php';

// Exercise catalog reads against an isolated database. MySQL-only schema
// compatibility DDL is outside this test; all data queries use real PDO.
final class ServiceOptionsTestPdo extends \Pdo\Sqlite
{
    public int $catalogReads = 0;
    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createFunction('NOW', static fn() => '2026-09-05 12:00:00');
    }
    public function exec(string $statement): int|false {
        if (str_starts_with($statement, 'ALTER TABLE')) { return 0; }
        return parent::exec($statement);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        // Preserve MySQL metadata predicates while exercising real SQLite schema.
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $match)) {
            $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$match[1];
        } elseif (preg_match('/^SHOW COLUMNS FROM (\w+) LIKE (.+)$/', $query, $match)) {
            $query = 'SELECT name FROM pragma_table_info('.$this->quote($match[1]).') WHERE name LIKE '.$match[2];
        }
        if (str_contains($query, 'FROM offer_service_options')) { $this->catalogReads++; }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        // Equivalent SQLite upsert for the structure service's default rules.
        $query = str_replace('ON DUPLICATE KEY UPDATE area_key=area_key', 'ON CONFLICT(area_key) DO NOTHING', $query);
        // SQLite lacks UPDATE ... LIMIT. The template fixture has a unique ID,
        // so the unchanged id/offer_id predicate already limits this to one row.
        if (str_starts_with($query, 'UPDATE offer_block_instances SET ')
            && str_ends_with($query, ' WHERE id=:id AND offer_id=:offer_id LIMIT 1')) {
            $query = substr($query, 0, -strlen(' LIMIT 1'));
        }
        return parent::prepare($query, $options);
    }
}
$serviceOptionsPdo = new ServiceOptionsTestPdo();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $serviceOptionsPdo);
$serviceOptionsPdo->exec('CREATE TABLE offer_service_categories (code TEXT PRIMARY KEY, name TEXT, description TEXT, sort_order INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)');
$serviceOptionsPdo->exec('CREATE TABLE offer_service_options (id INTEGER PRIMARY KEY, title TEXT, description TEXT, transit_time TEXT, service_type TEXT, category_code TEXT, category_codes_json TEXT, piece_goods_scope TEXT DEFAULT \'standard\', price_mode TEXT, price_value TEXT, minimum_value TEXT, linked_service_option_id INTEGER, price_note TEXT, scale_json TEXT, countries_json TEXT, sector_codes_json TEXT, is_active INTEGER, sort_order INTEGER)');
$serviceOptionsPdo->exec('CREATE TABLE offer_block_instances (offer_id INTEGER, is_enabled INTEGER, block_code TEXT, document_sort_order INTEGER, sort_order INTEGER, id INTEGER, data_json TEXT)');
function db_table_exists(PDO $pdo, string $name): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
    $stmt->execute([$name]); return (bool)$stmt->fetchColumn();
}
function db_column_exists(string $table, string $column): bool {
    foreach (App\Core\Database::pdo()->query('PRAGMA table_info('.$table.')') as $row) {
        if ($row['name'] === $column) { return true; }
    }
    return false;
}
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function offer_country_options_for_checkboxes(): array { return ['AT'=>'Österreich', 'DE'=>'Deutschland']; }
// Settings and assets are external boundaries; PDF normalization uses the real service.
function offer_setting_value(string $key, string $default = ''): string { return $GLOBALS['blockDataTestSettings'][$key] ?? $default; }
function branding_asset_path(string $key): ?string { return $GLOBALS['pdfTestAssets'][$key] ?? null; }
