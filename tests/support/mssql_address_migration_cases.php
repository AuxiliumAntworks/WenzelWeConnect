<?php
// Only included inside the guarded, disposable MariaDB concurrency fixture.
require_once dirname(__DIR__,2).'/app/Database/MigrationRunner.php';
$sql=file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-mssql-address-links.sql');
$initialMode=$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
$pdo->exec('INSERT INTO customer_addresses VALUES(4294967295,1)');
try{
 foreach(['','STRICT_ALL_TABLES'] as $sqlMode){
  $pdo->exec('DROP TABLE IF EXISTS mssql_address_number_errors');
  $pdo->exec('CREATE TABLE mssql_address_number_errors(id INT PRIMARY KEY,customer_address_id BIGINT UNSIGNED NULL,message TEXT) ENGINE=InnoDB STATS_PERSISTENT=1 STATS_AUTO_RECALC=0');
  foreach(['0','99999','4294967296','18446744073709551615'] as $invalid){
   $pdo->exec('SET SESSION sql_mode='.$pdo->quote($sqlMode));
   $pdo->exec("INSERT INTO mssql_address_number_errors VALUES(99,$invalid,'synthetic-diagnostic')");
   try{
    foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
    throw new RuntimeException('Invalid diagnostic address migrated: '.$invalid);
   }catch(PDOException $error){check(in_array($error->errorInfo[1]??0,[1264,1452],true),'Unexpected migration error: '.$error->getMessage());}
   $row=$pdo->query('SELECT customer_address_id,message FROM mssql_address_number_errors WHERE id=99')->fetch();
   check((string)$row['customer_address_id']===$invalid&&$row['message']==='synthetic-diagnostic','Failed migration altered diagnostic data');
   $type=$pdo->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mssql_address_number_errors' AND COLUMN_NAME='customer_address_id'")->fetchColumn();
   check($type==='bigint','Failed ALTER partially narrowed the column');
   $pdo->exec('DELETE FROM mssql_address_number_errors');
  }
  $pdo->exec('SET SESSION sql_mode='.$pdo->quote($sqlMode));
  $pdo->exec("INSERT INTO mssql_address_number_errors VALUES(99,4294967295,'boundary'),(100,NULL,'main-address')");
  foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
  check($pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn()===$sqlMode,'Successful migration did not restore SQL mode');
  $rows=$pdo->query('SELECT * FROM mssql_address_number_errors ORDER BY id')->fetchAll();
  check((string)$rows[0]['customer_address_id']==='4294967295'&&$rows[0]['message']==='boundary'&&$rows[1]['customer_address_id']===null&&$rows[1]['message']==='main-address','Successful migration changed valid data');
  try{$pdo->exec('UPDATE mssql_address_number_errors SET customer_address_id=99999 WHERE id=100');throw new RuntimeException('Orphan update accepted');}catch(PDOException $error){check(($error->errorInfo[1]??0)===1452,'Wrong update rejection');}
  try{$pdo->exec('DELETE FROM customer_addresses WHERE id=4294967295');throw new RuntimeException('Referenced address deleted');}catch(PDOException $error){check(($error->errorInfo[1]??0)===1451,'Wrong deletion rejection');}
  $pdo->exec('DELETE FROM mssql_address_number_errors');
 }
}finally{$pdo->exec('SET SESSION sql_mode='.$pdo->quote($initialMode));}
$pdo->exec('DELETE FROM customer_addresses WHERE id=4294967295');
echo "MSSQL address migration: strict/relaxed modes, overflow and orphan rejection, atomic failure, UINT boundary, NULL and diagnostics preserved.\n";
