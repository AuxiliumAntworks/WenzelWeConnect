<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static array $allowed = ['offers.view','offers.analytics','tenders.view','tenders.analytics','customers.view'];
        public static function can(string $permission): bool { return in_array($permission, self::$allowed, true); }
        public static function requirePermission(string $permission): void { if (!self::can($permission)) { throw new \RuntimeException('Forbidden',403); } }
    }
}
namespace {
    require_once __DIR__.'/../../app/bootstrap.php';
    function require_login(): void {}
    function page_start(string $title, string $subtitle = ''): void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container uk-margin-top">';
        echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions">'.($GLOBALS['wenzel_page_header_aside_html'] ?? '').'</div></header>';
        unset($GLOBALS['wenzel_page_header_aside_html']);
    }
    function page_end(): void { echo '</main></body></html>'; }
    function db_table_exists(\PDO $pdo, string $table): bool { $q=$pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");$q->execute([$table]);return (bool)$q->fetchColumn(); }
    function db_column_exists(string $table, string $column): bool { return (bool)\App\Core\Database::pdo()->query("SELECT name FROM pragma_table_info('$table') WHERE name='$column'")->fetchColumn(); }
    final class AnalysisTestPdo extends \PDO {
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false {
            if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $m)) { $query="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1]; }
            elseif (preg_match('/^SHOW COLUMNS FROM `([^`]+)`$/', $query, $m)) { $query='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'; }
            return $fetchMode === null ? parent::query($query) : parent::query($query,$fetchMode,...$args);
        }
    }
    $pdo = new AnalysisTestPdo('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
    (new \ReflectionProperty(\App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT);
        INSERT INTO customers VALUES(1,'Müller & Söhne <Test>'),(2,'Adler Logistik');
        CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_id INTEGER,status TEXT,offer_date TEXT,created_at TEXT,accepted_at TEXT,hidden_at TEXT);
        INSERT INTO offers VALUES
        (1,1,'accepted','2026-09-01','2026-01-01','2026-10-01',NULL),
        (2,1,'rejected','2026-09-30','2026-01-01',NULL,NULL),
        (3,2,'sent','2026-08-31','2026-09-01',NULL,NULL),
        (4,2,'accepted','2026-10-01','2026-09-01',NULL,NULL),
        (5,1,'accepted','2026-09-15',NULL,NULL,'2026-09-16'),
        (6,2,'accepted',NULL,'2026-09-01',NULL,NULL),
        (7,2,'review','2026-09-03',NULL,NULL,NULL),
        (8,2,'Sonderstatus','2026-09-15',NULL,NULL,NULL),
        (9,999,'angenommen','2026-09-04',NULL,NULL,NULL);
        CREATE TABLE offer_statuses(status_key TEXT,label TEXT,sort_order INTEGER,is_active INTEGER);
        INSERT INTO offer_statuses VALUES('sonderstatus','Sonderprüfung',1,0),('review','review',2,1);
        CREATE TABLE tenders(id INTEGER PRIMARY KEY,customer_id INTEGER,status_code TEXT,created_at TEXT,submission_deadline TEXT);
        INSERT INTO tenders VALUES
        (1,1,'won','2026-09-01 00:00:00','2026-10-01 00:00:00'),
        (2,1,'lost','2026-09-30 23:59:59','2026-09-30 23:59:59'),
        (3,2,'submitted','2026-10-01 00:00:00','2026-09-01 00:00:00'),
        (4,2,'draft','2026-09-05 12:00:00',NULL);");
    $pdo->exec("ALTER TABLE customers ADD COLUMN default_sales_contact_id INTEGER;
        UPDATE customers SET default_sales_contact_id=11 WHERE id=1;
        UPDATE customers SET default_sales_contact_id=12 WHERE id=2;
        CREATE TABLE wenzel_contacts(id INTEGER PRIMARY KEY,name TEXT,first_name TEXT,last_name TEXT,is_active INTEGER,is_sales INTEGER);
        INSERT INTO wenzel_contacts VALUES(11,'Jörg Müller','Jörg','Müller',1,1),(12,'Özlem Adler','Özlem','Adler',0,1),(13,'Eva Berger','Eva','Berger',1,1);");
    $pdo->exec("ALTER TABLE tenders ADD COLUMN category_code TEXT; ALTER TABLE customers ADD COLUMN zip TEXT; ALTER TABLE customers ADD COLUMN city TEXT;");
    $pdo->exec('PRAGMA query_only=ON');
}
