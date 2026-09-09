<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/app/bootstrap.php';

final class CountryCatalogTestPdo extends \Pdo\Sqlite
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $m)) { $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1]; }
        elseif (preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/', $query, $m)) { $query = 'SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'; }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}
$countryDatabaseProperty = new ReflectionProperty(App\Core\Database::class, 'pdo');
$countryTestPdo = $countryDatabaseProperty->getValue() ?? new CountryCatalogTestPdo();
$countryDatabaseProperty->setValue(null, $countryTestPdo);
$countryTestPdo->exec('CREATE TABLE IF NOT EXISTS freight_countries (country_code TEXT PRIMARY KEY, name TEXT, sort_order INTEGER, is_active INTEGER)');
$countryInsert = $countryTestPdo->prepare('INSERT OR IGNORE INTO freight_countries VALUES (?,?,100,1)');
foreach (['AT'=>'Österreich','DE'=>'Deutschland','CH'=>'Schweiz','AX'=>'Åland','PL'=>'Polen'] as $code=>$name) { $countryInsert->execute([$code,$name]); }
if (!function_exists('selected')) {
    function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
}
