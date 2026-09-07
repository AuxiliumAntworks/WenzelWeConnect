<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';

use App\Services\OfferVisibilitySchemaService as Schema;
use App\Services\OfferTrashService as Trash;

$pdo = trashFixture(false);
Schema::ensure($pdo);
$ddl = array_values(array_filter($pdo->queries, fn($sql) => str_starts_with($sql, 'ALTER ')));
trashSame([
    'ALTER TABLE offers ADD COLUMN hidden_at DATETIME NULL AFTER updated_at',
    'ALTER TABLE offers ADD COLUMN hidden_by INT UNSIGNED NULL AFTER hidden_at',
    'ALTER TABLE offers ADD COLUMN hidden_reason VARCHAR(255) NULL AFTER hidden_by',
    'ALTER TABLE offers ADD COLUMN restored_at DATETIME NULL AFTER hidden_reason',
    'ALTER TABLE offers ADD COLUMN restored_by INT UNSIGNED NULL AFTER restored_at',
    'ALTER TABLE offers ADD INDEX idx_offers_hidden_at (hidden_at)',
], $ddl, 'Existing MySQL DDL retained exactly');
trashSame(true, Schema::ready($pdo), 'Freshly initialized schema is usable');
$pdo->queries = []; Schema::ensure($pdo);
trashSame([], array_values(array_filter($pdo->queries, fn($sql) => str_starts_with($sql, 'ALTER '))), 'Existing columns/index never altered');

$missing = new OfferTrashTestPdo();
trashSame(false, Schema::ready($missing), 'Missing offers table');
trashThrows(fn() => Trash::hide($missing, 11, 7), 'Papierkorb-Spalten konnten nicht vorbereitet werden.');
trashSame([], array_values(array_filter($missing->queries, fn($sql) => str_starts_with($sql, 'ALTER '))), 'Missing table not created');

$partial = trashFixture(false); $partial->failure = 'ALTER TABLE offers ADD COLUMN hidden_by';
trashSame(false, Schema::ready($partial), 'Missing required column after failed DDL');
trashThrows(fn() => Trash::restore($partial, 11, 7), 'Papierkorb-Spalten konnten nicht vorbereitet werden.');
$partial->failure = '';
trashSame(true, (bool)$partial->query("SELECT name FROM pragma_table_info('offers') WHERE name='restored_by'")->fetchColumn(), 'Later columns still initialized after one fails');
trashSame(true, Schema::ready($partial), 'Retry repairs previously failed column');

$index = trashFixture(false); $index->failure = 'ALTER TABLE offers ADD INDEX';
trashSame(true, Schema::ready($index), 'Index failure remains nonfatal');
$metadata = trashFixture(); $metadata->failure = 'SHOW COLUMNS';
trashSame(false, Schema::ready($metadata), 'Unavailable column metadata returns false');
$tableMetadata = trashFixture(); $tableMetadata->failure = 'SHOW TABLES';
Schema::ensure($tableMetadata);
trashSame(1, count($tableMetadata->queries), 'Unavailable table metadata skips initialization');

$restoration = trashFixture(false); $restoration->failure = 'ALTER TABLE offers ADD COLUMN restored_at';
trashSame(true, Schema::ready($restoration), 'Readiness keeps existing three hiding-column contract');
Trash::hide($restoration, 11, 7);
trashThrows(fn() => Trash::restore($restoration, 11, 7), 'SQLSTATE[HY000]: General error: 1 no such column: restored_at');

// Separate connections must not share the old global table cache.
trashSame(true, Schema::ready($pdo), 'Complete connection');
trashSame(false, Schema::ready($missing), 'Missing table on second connection is not cached as present');
echo "offer visibility schema test passed\n";
