<?php
declare(strict_types=1);
$pdo=class_exists(Pdo\Sqlite::class)?new Pdo\Sqlite('sqlite::memory:'):new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
if ($pdo instanceof Pdo\Sqlite) { $pdo->createFunction('NOW',static fn()=>date('Y-m-d H:i:s')); }
else { $pdo->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s')); }
$pdo->exec('CREATE TABLE offer_intermodal_terminals(id INTEGER,code TEXT,country_code TEXT,latitude REAL,longitude REAL,updated_at TEXT)');
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments(id INTEGER,from_terminal_id INTEGER,to_terminal_id INTEGER,is_verified INTEGER,revision INTEGER,updated_at TEXT)');
$pdo->exec("INSERT INTO offer_intermodal_terminals VALUES(2,'aut_wiencont','AT',48.1331812,16.3681598,NULL),(3,'another','AT',48.1331812,16.3681598,NULL)");
$pdo->exec('INSERT INTO offer_intermodal_rail_segments VALUES(1,10,2,1,4,NULL),(2,2,10,1,5,NULL),(3,10,3,1,8,NULL)');
$sql=str_replace('START TRANSACTION;','BEGIN TRANSACTION;',file_get_contents(__DIR__.'/../_database/migrations/315_intermodal_wiencont_position.sql'));
$pdo->exec($sql);
function migrationAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$row=$pdo->query('SELECT latitude,longitude FROM offer_intermodal_terminals WHERE id=2')->fetch(PDO::FETCH_ASSOC);
migrationAssert(abs($row['latitude']-48.181337)<1e-7 && abs($row['longitude']-16.467182)<1e-7,'Confirmed Wiencont position corrected');
$legs=$pdo->query('SELECT is_verified,revision FROM offer_intermodal_rail_segments ORDER BY id')->fetchAll(PDO::FETCH_NUM);
migrationAssert($legs===[[0,5],[0,6],[1,8]],'Both affected directions require review; other terminals unchanged');
$pdo->exec($sql);
migrationAssert($pdo->query('SELECT is_verified,revision FROM offer_intermodal_rail_segments ORDER BY id')->fetchAll(PDO::FETCH_NUM)===$legs,'Rerun must be idempotent');
$pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48.18,longitude=16.47 WHERE id=2');$pdo->exec($sql);
migrationAssert((float)$pdo->query('SELECT latitude FROM offer_intermodal_terminals WHERE id=2')->fetchColumn()===48.18,'Later manual position retained');
echo "intermodal Wiencont migration tests passed\n";
