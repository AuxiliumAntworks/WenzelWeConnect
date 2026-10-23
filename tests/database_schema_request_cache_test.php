<?php
declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Core\AuditedPDO;
use App\Core\DatabaseSchema;

function schemaCacheAssert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$file = tempnam(sys_get_temp_dir(), 'wc-schema-cache-');
try {
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
    $audited = new AuditedPDO('sqlite:'.$file, null, null, $options);
    $other = new PDO('sqlite:'.$file, null, null, $options);
    $audited->exec('CREATE TABLE items (id INTEGER PRIMARY KEY)');

    // Results are reused within the request: DDL from a foreign connection stays invisible.
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'label'), 'label must be missing initially');
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'notes'), 'notes must be missing initially');
    $other->exec('ALTER TABLE items ADD COLUMN label TEXT');
    $other->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY)');
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'label'), 'column result must be cached for AuditedPDO');
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'notes'), 'table result must be cached for AuditedPDO');

    // Plain PDO connections cannot report DDL and therefore always read fresh metadata.
    schemaCacheAssert(DatabaseSchema::hasColumn($other, 'items', 'label'), 'plain PDO must not use the request cache');
    schemaCacheAssert(DatabaseSchema::tableExists($other, 'notes'), 'plain PDO must see new tables');

    // exec() with DDL invalidates the cache: columns added during this request are visible.
    $audited->exec('ALTER TABLE items ADD COLUMN amount INTEGER');
    schemaCacheAssert(DatabaseSchema::hasColumn($audited, 'items', 'amount'), 'exec ALTER must invalidate the cache');
    schemaCacheAssert(DatabaseSchema::hasColumn($audited, 'items', 'label'), 'invalidation must refresh all columns of the table');
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'notes'), 'ALTER on items must not refresh unrelated tables');
    $audited->exec('CREATE TABLE IF NOT EXISTS notes (id INTEGER PRIMARY KEY)');
    schemaCacheAssert(DatabaseSchema::tableExists($audited, 'notes'), 'CREATE on notes must refresh notes');

    // query() with DDL invalidates the cache.
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'tags'), 'tags must be missing');
    $audited->query('CREATE TABLE tags (id INTEGER PRIMARY KEY)');
    schemaCacheAssert(DatabaseSchema::tableExists($audited, 'tags'), 'query CREATE must invalidate the cache');

    // Prepared DDL invalidates the cache.
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'tags', 'name'), 'tags.name must be missing');
    $audited->prepare('ALTER TABLE tags ADD COLUMN name TEXT')->execute();
    schemaCacheAssert(DatabaseSchema::hasColumn($audited, 'tags', 'name'), 'prepared ALTER must invalidate the cache');

    // Failed DDL still invalidates, because the server state may have changed.
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'archive'), 'archive must be missing');
    $other->exec('CREATE TABLE archive (id INTEGER PRIMARY KEY)');
    try { $audited->exec('CREATE TABLE archive (id INTEGER PRIMARY KEY)'); schemaCacheAssert(false, 'CREATE must fail'); } catch (PDOException) {}
    schemaCacheAssert(DatabaseSchema::tableExists($audited, 'archive'), 'failed DDL must invalidate the cache');

    // DROP invalidates and the explicit cached variants follow the same invalidation.
    schemaCacheAssert(DatabaseSchema::cachedTableExists($audited, 'archive'), 'cachedTableExists must see archive');
    schemaCacheAssert(DatabaseSchema::cachedHasColumn($audited, 'tags', 'name'), 'cachedHasColumn must see tags.name');
    $audited->exec('DROP TABLE archive');
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'archive'), 'DROP must invalidate the cache');

    // Ordinary statements do not invalidate; column names like created_at are no DDL.
    schemaCacheAssert(!DatabaseSchema::changesSchema('SELECT created_at, drop_off FROM items'), 'identifiers must not count as DDL');
    schemaCacheAssert(DatabaseSchema::changesSchema("  alter table items add column x text"), 'lowercase DDL must be detected');
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'later'), 'items.later must be missing');
    $other->exec('ALTER TABLE items ADD COLUMN later TEXT');
    $audited->query('SELECT created_at_value FROM (SELECT 1 AS created_at_value)')->fetchAll();
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'later'), 'SELECT must not invalidate the cache');

    // Missing tables return no columns and are not cached as failures.
    schemaCacheAssert(DatabaseSchema::columns($audited, 'not_there') === [], 'missing table must return no columns');

    // forget() clears the connection explicitly.
    DatabaseSchema::forget($audited);
    schemaCacheAssert(DatabaseSchema::hasColumn($audited, 'items', 'later'), 'forget must clear the cache');

    // Single-table DDL only invalidates that table, so routine CREATE TABLE IF NOT EXISTS keeps other results.
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'scoped'), 'items.scoped must be missing');
    $other->exec('ALTER TABLE items ADD COLUMN scoped TEXT');
    $audited->exec('CREATE TABLE IF NOT EXISTS tags (id INTEGER PRIMARY KEY)');
    schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'scoped'), 'DDL on tags must keep the items cache');
    $audited->exec("ALTER TABLE `items` ADD COLUMN own TEXT");
    schemaCacheAssert(DatabaseSchema::hasColumn($audited, 'items', 'scoped') && DatabaseSchema::hasColumn($audited, 'items', 'own'), 'DDL on items must refresh items');
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'single'), 'single must be missing');
    $audited->exec('CREATE TABLE single (id INTEGER PRIMARY KEY)');
    schemaCacheAssert(DatabaseSchema::tableExists($audited, 'single'), 'CREATE TABLE must refresh the created table');
    schemaCacheAssert(DatabaseSchema::cachedTableExists($audited, 'single'), 'cachedTableExists must see single');
    $audited->exec('DROP TABLE IF EXISTS single');
    schemaCacheAssert(!DatabaseSchema::tableExists($audited, 'single') && !DatabaseSchema::cachedTableExists($audited, 'single'), 'DROP TABLE must refresh both caches');

    // Anything not clearly limited to one table drops the whole connection cache.
    $wide = static function (string $sql) use ($audited, $other): bool {
        schemaCacheAssert(!DatabaseSchema::hasColumn($audited, 'items', 'probe'), 'items.probe must be missing before: '.$sql);
        $other->exec('ALTER TABLE items ADD COLUMN probe TEXT');
        try { $audited->exec($sql); } catch (PDOException) {}
        $seen = DatabaseSchema::hasColumn($audited, 'items', 'probe');
        $other->exec('ALTER TABLE items DROP COLUMN probe');
        DatabaseSchema::forget($audited);
        return $seen;
    };
    foreach ([
        'ALTER TABLE tags RENAME TO tags_renamed',
        'DROP TABLE IF EXISTS unknown_a, unknown_b',
        'CREATE TABLE main.qualified (id INTEGER)',
        'CREATE TABLE multi_a (id INTEGER); CREATE TABLE multi_b (id INTEGER)',
        'CREATE INDEX idx_tags_name ON tags_renamed (name)',
        'CREATE VIEW item_view AS SELECT id FROM items',
    ] as $sql) {
        schemaCacheAssert($wide($sql), 'statement must invalidate the whole cache: '.$sql);
    }

    echo "database schema request cache tests passed\n";
} finally {
    $audited = $other = null;
    @unlink($file);
}
