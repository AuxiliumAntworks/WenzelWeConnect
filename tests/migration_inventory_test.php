<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Database/MigrationInventory.php';
use App\Database\MigrationInventory;
function inventory_assert(bool $value, string $message): void { if (!$value) { throw new RuntimeException($message); } }
$directory = sys_get_temp_dir().'/migration-inventory-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
try {
    $sql = "-- bootstrap\nCREATE TABLE IF NOT EXISTS example (id INT);\nALTER TABLE example ADD COLUMN missing VARCHAR(20);\nUPDATE example SET id=2;\nSET @s='CREATE TABLE invented (id INT)';\nPREPARE stmt FROM @s;\n/*!40101 SET @x=1 */;";
    file_put_contents($directory.'/001_test.sql', $sql);
    $snapshot = ['table'=>[['table'=>'example']], 'column'=>[['table'=>'example','column'=>'id']], 'index'=>[], 'foreign_key'=>[], 'migration'=>[]];
    $report = MigrationInventory::build($directory, $snapshot);
    $row = $report['migrations'][0];
    inventory_assert($row['ledger_status']==='not_recorded' && $row['completion']==='not_determined', 'Presence must not infer completion');
    inventory_assert(count($row['name_observations'])===2, 'Dynamic SQL must not be counted as direct DDL');
    inventory_assert($row['name_observations'][0]['present'] && !$row['name_observations'][1]['present'], 'Present table and absent column distinguished');
    inventory_assert(isset($row['statements']['UNKNOWN']), 'Executable comments require review');
    inventory_assert(in_array('data_effect',$row['manual_checks'],true), 'DML must require separate evidence');
    $snapshot['migration'] = [['migration'=>'001_test.sql','checksum'=>hash('sha256',$sql)],['migration'=>'002_missing.sql','checksum'=>str_repeat('a',64)]];
    $report = MigrationInventory::build($directory,$snapshot);
    inventory_assert($report['migrations'][0]['ledger_status']==='recorded_checksum_matches', 'Recorded checksum matches');
    inventory_assert($report['recorded_files_missing_locally']===['002_missing.sql'], 'Missing recorded file detected');
    file_put_contents($directory.'/001_test.sql', 'SELECT 1;');
    inventory_assert(MigrationInventory::build($directory,$snapshot)['migrations'][0]['ledger_status']==='checksum_mismatch', 'Checksum drift detected');
    unset($snapshot['column']);
    try { MigrationInventory::build($directory,$snapshot); throw new LogicException('Incomplete snapshot accepted'); } catch (InvalidArgumentException) {}
    inventory_assert(str_contains(MigrationInventory::markdown($report),'Keine Ausführungs- oder Baseline-Freigabe'), 'Report must retain evidence limits');
    echo "migration_inventory_test: OK\n";
} finally {
    foreach (glob($directory.'/*') ?: [] as $path) { unlink($path); }
    rmdir($directory);
}
