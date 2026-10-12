<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_sector_bootstrap.php';
use App\Services\OfferBlockSectorSchemaService as Schema;
use App\Services\OfferBlockSectorService as S;

$pdo = new SectorTestPdo();
sectorSame(false, Schema::hasLegacyColumn($pdo), 'Missing block schema.');
Schema::ensure($pdo);
sectorSame(7, count(S::options($pdo)), 'Seven default sectors including Basis seeded.');
sectorSame('Schiff / Seefracht', S::name($pdo, 'sea'), 'Seed name differs intentionally from fallback.');
sectorSame('Luft', S::name($pdo, 'air'), 'Historical air seed.');
sectorSame(false, Schema::tableExists($pdo, 'offer_block_sector_map'), 'Ensure does not create mapping schema.');
$pdo->exec("UPDATE offer_block_sectors SET name='Straße geändert',is_active=0,sort_order=999,updated_at='custom' WHERE code='road'");
$state = $pdo->query('SELECT * FROM offer_block_sectors ORDER BY code')->fetchAll();
Schema::ensure($pdo);
sectorSame($state, $pdo->query('SELECT * FROM offer_block_sectors ORDER BY code')->fetchAll(), 'Existing names, activation, order and timestamps survive repeated seeding.');
$pdo->exec("DELETE FROM offer_block_sectors WHERE code='rail'"); Schema::ensure($pdo);
sectorSame(7, (int)$pdo->query('SELECT COUNT(*) FROM offer_block_sectors')->fetchColumn(), 'Missing default restored.');
$other = new SectorTestPdo();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
Schema::ensure($other);
sectorSame('Straße', S::name($other, 'road'), 'Seed uses passed PDO, not ambient connection.');
$pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY)');
sectorSame(false, Schema::hasLegacyColumn($pdo), 'Missing legacy column.');
$pdo->exec('ALTER TABLE offer_blocks ADD COLUMN sector_code TEXT');
sectorSame(true, Schema::hasLegacyColumn($pdo), 'No stale negative metadata cache after migration.');
sectorSame(false, Schema::hasLegacyColumn($other), 'No cross-connection positive metadata cache.');
$pdo->exec('DROP TABLE offer_block_sectors');
sectorSame(false, Schema::tableExists($pdo, 'offer_block_sectors'), 'No stale positive table cache.');
Schema::ensure($pdo);
sectorSame(true, Schema::tableExists($pdo, 'offer_block_sectors'), 'Can recreate a removed catalog.');
$log = tempnam(sys_get_temp_dir(), 'sector-error-'); $oldLog = ini_set('error_log', $log);
try {
    $failed = new SectorTestPdo(); $failed->failure = 'CREATE TABLE'; Schema::ensure($failed);
    sectorSame(true, str_contains((string)file_get_contents($log), 'offer block sectors schema ensure failed: Sector test failure'), 'Schema errors retain diagnostic and do not escape.');
    $failed->failure = ''; Schema::ensure($failed);
    sectorSame(7, count(S::options($failed)), 'Initialization can retry after failure.');
} finally { ini_set('error_log', $oldLog); unlink($log); }
echo "offer block sector schema test passed\n";
