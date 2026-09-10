<?php
declare(strict_types=1);

$pdo = class_exists(Pdo\Sqlite::class) ? new Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if ($pdo instanceof Pdo\Sqlite) { $pdo->createFunction('NOW', static fn() => '2026-09-10 16:00:00'); }
else { $pdo->sqliteCreateFunction('NOW', static fn() => '2026-09-10 16:00:00'); }
$pdo->exec('CREATE TABLE offer_intermodal_terminals(id INTEGER,code TEXT,country_code TEXT,street TEXT,latitude REAL,longitude REAL,updated_at TEXT)');
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments(id INTEGER,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_verified INTEGER,revision INTEGER,updated_at TEXT)');
$pdo->exec("INSERT INTO offer_intermodal_terminals VALUES
 (2,'aut_wiencont','AT','Hafenstraße 8/10',48.1369980,16.3687256,NULL),
 (3,'other','AT','Hafenstraße 8/10',48.1369980,16.3687256,NULL),
 (4,'aut_wiencont','AT','Wien Süd',48.1369980,16.3687256,NULL),
 (5,'aut_wiencont','AT','Hafenstraße 8/10',48.18,16.47,NULL)");
$pdo->exec("INSERT INTO offer_intermodal_rail_segments VALUES
 (1,10,2,'functional',0,4,NULL),(2,2,12,'verified',1,5,NULL),
 (3,10,3,'verified',1,8,NULL),(4,4,12,'functional',0,2,NULL)");
$sql = str_replace('START TRANSACTION;', 'BEGIN TRANSACTION;', file_get_contents(__DIR__.'/../_database/migrations/317_intermodal_wiencont_current_position.sql'));
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
$before = $pdo->query('SELECT * FROM offer_intermodal_terminals WHERE id<>2 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec($sql);
$position = $pdo->query('SELECT latitude,longitude FROM offer_intermodal_terminals WHERE id=2')->fetch(PDO::FETCH_NUM);
check($position === [48.181337,16.467182], 'Observed Hafenstrasse record moves to the confirmed Wiencont position');
$rows = $pdo->query('SELECT status,is_verified,revision FROM offer_intermodal_rail_segments ORDER BY id')->fetchAll(PDO::FETCH_NUM);
check($rows === [['unreviewed',0,5],['unreviewed',0,6],['verified',1,8],['functional',0,2]], 'Both affected directions need review; other terminals retain decisions');
check($pdo->query('SELECT * FROM offer_intermodal_terminals WHERE id<>2 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $before, 'Different code/address and later manual positions are preserved');
$pdo->exec($sql);
check($pdo->query('SELECT status,is_verified,revision FROM offer_intermodal_rail_segments ORDER BY id')->fetchAll(PDO::FETCH_NUM) === $rows, 'Repeated migration leaves revisions unchanged');
echo "intermodal current Wiencont migration tests passed\n";
