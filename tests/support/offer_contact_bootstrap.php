<?php
declare(strict_types=1);
require_once __DIR__.'/offer_block_ordering_bootstrap.php';

// Real queries and writes against an isolated database. Adapt only MySQL DDL,
// FIELD(), joined UPDATEs and upsert syntax; keep all selection predicates intact.
final class ContactTestPdo extends \Pdo\Sqlite
{
    public int $queryCount = 0;
    public string $assignmentRoleType = 'varchar(40)';
    public bool $schemaDdlEnabled = true;
    public array $freightSchemaStatements = [];
    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createFunction('NOW', static fn() => '2026-09-05 12:00:00');
        $this->createFunction('FIELD', static function($value, ...$choices): int {
            $index = array_search($value, $choices, true); return $index === false ? 0 : $index + 1;
        });
    }
    public function exec(string $statement): int|false {
        if (preg_match('/^CREATE TABLE IF NOT EXISTS offer_freight_(matrices|matrix_rows|matrix_cells|price_adjustments) /', $statement)) {
            $this->freightSchemaStatements[] = $statement;
            $statement = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $statement);
            $statement = preg_replace('/\n\s+KEY [^\n]+/', '', $statement);
            $statement = preg_replace('/,\s*\)/', ')', $statement);
            $statement = preg_replace('/ ENGINE=InnoDB.*$/s', '', $statement);
        }
        if (str_starts_with($statement, 'ALTER TABLE offer_freight_price_adjustments ADD COLUMN amount_value ')) {
            $this->freightSchemaStatements[] = $statement;
            return parent::exec(preg_replace('/ AFTER \w+$/', '', $statement));
        }
        if (str_contains($statement, 'CREATE TABLE IF NOT EXISTS customer_payment_discount_tiers')) {
            $statement = 'CREATE TABLE IF NOT EXISTS customer_payment_discount_tiers (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, sort_order INTEGER NOT NULL DEFAULT 10, days INTEGER NOT NULL, discount_percent REAL NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(customer_id,sort_order))';
        }
        if (str_contains($statement, 'CREATE TABLE IF NOT EXISTS offer_customer_contacts')) {
            $statement = 'CREATE TABLE IF NOT EXISTS offer_customer_contacts (id INTEGER PRIMARY KEY, offer_id INTEGER, customer_contact_id INTEGER, is_primary INTEGER DEFAULT 0, receive_email INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 100, created_at TEXT, updated_at TEXT, UNIQUE(offer_id,customer_contact_id))';
        }
        if (preg_match('/^ALTER TABLE offer_contact_assignments ADD COLUMN (show_on_pdf|sort_order) (.+) AFTER \w+$/', $statement, $match)) {
            return parent::exec('ALTER TABLE offer_contact_assignments ADD COLUMN '.$match[1].' '.$match[2]);
        }
        if ($statement === 'ALTER TABLE offers ADD COLUMN contact_pdf_roles_json LONGTEXT NULL' || $statement === 'ALTER TABLE offers ADD COLUMN booking_fallback_text TEXT NULL') { return parent::exec($statement); }
        if (str_starts_with($statement, 'ALTER TABLE')) { return 0; }
        if (str_contains($statement, 'CREATE TABLE IF NOT EXISTS wenzel_contact_area_roles')) {
            if (!$this->schemaDdlEnabled) { return 0; }
            $statement = 'CREATE TABLE IF NOT EXISTS wenzel_contact_area_roles (id INTEGER PRIMARY KEY, area_id INTEGER, contact_id INTEGER, role_code TEXT, source TEXT, sort_order INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(area_id,contact_id,role_code))';
        }
        return parent::exec(str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $statement));
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queryCount++;
        if (preg_match('/^SHOW TABLES LIKE (.+)$/', $query, $match)) {
            $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$match[1];
        } elseif (str_starts_with($query, 'SHOW COLUMNS FROM offer_contact_assignments')) {
            $query = 'SELECT '.$this->quote($this->assignmentRoleType).' AS Type';
        } elseif (preg_match('/^SHOW COLUMNS FROM `?(\w+)`? LIKE (.+)$/', $query, $match)) {
            $query = 'SELECT name FROM pragma_table_info('.$this->quote($match[1]).') WHERE name LIKE '.$match[2];
        } elseif (preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/', $query, $match)) {
            $query = 'SELECT name AS Field FROM pragma_table_info('.$this->quote($match[1]).')';
        } elseif (str_starts_with($query, 'SHOW INDEX ')) {
            $query = 'SELECT 1 WHERE 0';
        }
        $query = str_replace('GROUP_CONCAT(ca_rel.name ORDER BY ca_rel.sort_order, ca_rel.name SEPARATOR ", ")', 'GROUP_CONCAT(ca_rel.name, ", " ORDER BY ca_rel.sort_order, ca_rel.name)', $query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->queryCount++;
        $query=preg_replace('/ FOR UPDATE\b/', '', $query);
        // Unique fixture IDs keep the MySQL reload UPDATE limited to one row.
        if (str_starts_with($query, 'UPDATE offer_block_instances SET ')
            && str_ends_with($query, ' WHERE id=:id AND offer_id=:offer_id LIMIT 1')) {
            $query = substr($query, 0, -strlen(' LIMIT 1'));
        }
        // SQLite expresses MySQL's joined UPDATE as an ID subquery. Preserve the
        // original LEFT JOIN and every offer/enabled/status/classification filter.
        if (preg_match('/^UPDATE offer_block_instances obi\s+LEFT JOIN offer_blocks ob ON ob.id=obi.block_id\s+SET (.*?)\s+WHERE (.*)$/s', $query, $match)) {
            $query = 'UPDATE offer_block_instances SET '.str_replace('obi.', '', $match[1])
                .' WHERE id IN (SELECT obi.id FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE '.$match[2].')';
        }
        $query = str_replace('ON DUPLICATE KEY UPDATE area_key=area_key', 'ON CONFLICT(area_key) DO NOTHING', $query);
        if (str_contains($query, 'INSERT INTO offer_settings')) {
            $query = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(setting_key) DO UPDATE SET', $query);
            $query = preg_replace('/VALUES\((`?\w+`?)\)/', 'excluded.$1', $query);
        }
        if (str_contains($query, 'INSERT INTO wenzel_contact_area_roles')) {
            $query = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(area_id,contact_id,role_code) DO UPDATE SET', $query);
            $query = preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $query);
        }
        return parent::prepare(str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $query), $options);
    }
    public function lastInsertIdForTable(string $table): string|false {
        return $this->lastInsertId();
    }
}
$contactPdo = new ContactTestPdo();
foreach ($serviceOptionsPdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND sql IS NOT NULL") as $row) {
    $contactPdo->exec($row['sql']);
}
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $contactPdo);
foreach (['content TEXT','display_number TEXT','group_code TEXT','updated_at TEXT'] as $column) {
    $contactPdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column);
}
foreach (['group_code TEXT','default_display_number TEXT'] as $column) {
    $contactPdo->query('ALTER TABLE offer_blocks ADD COLUMN '.$column);
}
$contactPdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_type TEXT, label TEXT, description TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
$contactPdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY, name TEXT, sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE wenzel_contact_areas (id INTEGER PRIMARY KEY, name TEXT, sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE wenzel_contact_roles (id INTEGER PRIMARY KEY, name TEXT, code TEXT, sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT, first_name TEXT, last_name TEXT, email TEXT, phone TEXT, mobile TEXT, function_title TEXT, role_title TEXT, department_id INTEGER, area_id INTEGER, role_id INTEGER, is_active INTEGER, show_on_pdf_default INTEGER, sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE offer_contact_assignments (offer_id INTEGER, contact_id INTEGER, assignment_role TEXT, show_on_pdf INTEGER, show_on_offer INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 100, created_at TEXT)');
$contactPdo->exec("INSERT INTO wenzel_contact_departments VALUES (10,'Transport',10)");
$contactPdo->exec("INSERT INTO wenzel_contact_areas VALUES (1,'Straße',10),(2,'Lagerlogistik',20)");
$contactPdo->exec("INSERT INTO wenzel_contact_roles VALUES (1,'Innendienst','processor',20),(2,'Kundenbetreuer','sales',10),(3,'Disposition','dispatcher',40),(4,'Bereichsleitung','area_lead',30),(5,'Auftragsmail','mailbox',50)");
$insert = $contactPdo->prepare('INSERT INTO wenzel_contacts (id,name,email,role_id,department_id,area_id,is_active,show_on_pdf_default,sort_order,role_title) VALUES (?,?,?,?,10,1,?,?,10,?)');
foreach ([[1,'Processor <One>',1,1,1],[2,'Sales Two',2,1,1],[3,'Dispatcher Three',3,1,0],[4,'Lead Four',4,1,0],[5,'Legacy Mail',5,1,0],[6,'Department Mail',5,1,0],[7,'Inactive',1,0,1],[8,'Unassigned',1,1,0],[9,'Other Offer',1,1,0]] as [$id,$name,$role,$active,$default]) {
    $insert->execute([$id,$name,'contact'.$id.'@example.test',$role,$active,$default,'Role '.$role]);
}
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (1,1,'processor',1),(1,2,'sales',0),(1,3,'dispatcher',0),(1,4,'area_lead',1),(1,7,'processor',1),(1,5,'mailbox',1),(2,9,'processor',1)");
$contactPdo->exec('UPDATE offer_contact_assignments SET show_on_offer=show_on_pdf');

foreach (['wenzel_contact_departments'=>['is_active INTEGER DEFAULT 1','order_mail_contact_id INTEGER'], 'wenzel_contact_areas'=>['is_active INTEGER DEFAULT 1'], 'wenzel_contact_roles'=>['is_active INTEGER DEFAULT 1'], 'wenzel_contacts'=>['is_processor INTEGER DEFAULT 0','is_sales INTEGER DEFAULT 0']] as $table=>$columns) {
    foreach ($columns as $column) { $contactPdo->query('ALTER TABLE '.$table.' ADD COLUMN '.$column); }
}
$contactPdo->exec('UPDATE wenzel_contacts SET is_processor=1 WHERE role_id=1');
$contactPdo->exec('UPDATE wenzel_contacts SET is_sales=1 WHERE role_id=2');

// Role policy, area expansion and assignment visibility now use real services.
function db_table_columns(PDO $pdo, string $table, bool $refresh = false): array {
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info('.$table.')') as $row) { $columns[$row['name']] = true; }
    return $columns;
}

function contactTestSettings(array $settings): void {
    $GLOBALS['blockDataTestSettings'] = $settings;
    $pdo = App\Core\Database::pdo();
    $pdo->exec('DELETE FROM offer_settings');
    $stmt = $pdo->prepare('INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES(?,?,1)');
    foreach ($settings as $key=>$value) { $stmt->execute([$key,$value]); }
}
function contactTestRefreshSettings(): void { contactTestSettings(App\Core\Database::pdo()->query('SELECT setting_key,setting_value FROM offer_settings')->fetchAll(PDO::FETCH_KEY_PAIR)); }
