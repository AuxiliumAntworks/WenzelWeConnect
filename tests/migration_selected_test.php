<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
use App\Database\MigrationRunner;
function selectedCheck(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
function selectedFails(callable $call):void {
    try{$call();}catch(RuntimeException $e){return;}
    throw new RuntimeException('Expected rejected migration selection');
}
$dir=sys_get_temp_dir().'/weconnect-selected-migration-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
    file_put_contents($dir.'/001_unrelated.sql','CREATE TABLE forbidden(id INTEGER);');
    file_put_contents($dir.'/386_selected.sql','CREATE TABLE selected_data(id INTEGER PRIMARY KEY,label TEXT);');
    file_put_contents($dir.'/387_selected.sql',"INSERT INTO selected_data VALUES(1,'preserved');");
    $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $runner=new MigrationRunner($pdo,$dir);$names=['387_selected.sql','386_selected.sql'];
    foreach([[],['missing.sql'],['../386_selected.sql'],['386_selected.sql','386_selected.sql']] as $bad)selectedFails(fn()=>$runner->migrateSelected($bad,true));
    selectedCheck(count($runner->migrateSelected($names,true))===2,'Preview must select exact files');
    selectedCheck((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table'")->fetchColumn()===0,'Preview or invalid selection wrote schema');
    $runner->ensureTable();
    $pdo->exec("INSERT INTO schema_migrations VALUES('legacy-outside-package.sql','historical',7,11,'2000-01-01')");
    $history=$pdo->query('SELECT * FROM schema_migrations')->fetchAll();
    selectedCheck(array_column($runner->migrateSelected($names),'migration')===['386_selected.sql','387_selected.sql'],'Selected migrations must execute in order');
    selectedCheck($pdo->query("SELECT * FROM schema_migrations WHERE migration='legacy-outside-package.sql'")->fetchAll()===$history,'Legacy history was rewritten');
    selectedCheck((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name='forbidden'")->fetchColumn()===0,'Unrelated pending SQL ran');
    selectedCheck($runner->migrateSelected($names)===[],'Repeat must be a no-op');
    selectedCheck((int)$pdo->query('SELECT COUNT(*) FROM schema_migrations WHERE batch=8')->fetchColumn()===2,'Selected migration journal/batch missing');
    file_put_contents($dir.'/386_selected.sql','SELECT 1;');
    selectedFails(fn()=>$runner->migrateSelected($names,true));
    selectedFails(fn()=>$runner->migrateSelected($names));
    file_put_contents($dir.'/388_failing.sql','INSERT INTO absent_table VALUES(1);');
    file_put_contents($dir.'/389_after_failure.sql',"INSERT INTO selected_data VALUES(2,'must not run');");
    selectedFails(fn()=>$runner->migrateSelected(['388_failing.sql','389_after_failure.sql']));
    selectedCheck((int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE migration IN ('388_failing.sql','389_after_failure.sql')")->fetchColumn()===0,'Failure recorded incomplete migration');
    selectedCheck((int)$pdo->query('SELECT COUNT(*) FROM selected_data')->fetchColumn()===1,'Execution continued after failure');
    echo "Selected migrations: read-only preview, exact scope, legacy history, repeat, checksum and stop-on-failure passed.\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
