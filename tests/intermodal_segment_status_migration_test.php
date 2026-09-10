<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\IntermodalConnectionService;
use App\Services\IntermodalSegmentStatus;

function statusAssert(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$pdo=new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,is_verified INTEGER)');
$pdo->exec('CREATE TABLE offer_intermodal_connections (id INTEGER PRIMARY KEY)');
statusAssert(!(new IntermodalConnectionService())->ready($pdo),'Missing status migration detected');
$pdo->exec('INSERT INTO offer_intermodal_rail_segments VALUES (1,0),(2,1),(3,0)');
$pdo->exec('ALTER TABLE offer_intermodal_rail_segments ADD COLUMN status VARCHAR(20) NULL');
$sql=file_get_contents(__DIR__.'/../_database/migrations/316_intermodal_segment_status.sql');
preg_match('/UPDATE offer_intermodal_rail_segments\s+SET status.*?;/s',$sql,$match);
statusAssert(isset($match[0]),'Data migration found');
$pdo->exec($match[0]);
statusAssert($pdo->query('SELECT status FROM offer_intermodal_rail_segments ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===['unreviewed','verified','unreviewed'],'Existing review decisions migrated');
$pdo->exec("UPDATE offer_intermodal_rail_segments SET status='functional' WHERE id=3");
$pdo->exec($match[0]);
statusAssert($pdo->query('SELECT status FROM offer_intermodal_rail_segments WHERE id=3')->fetchColumn()==='functional','Migration rerun retains functional decision');
statusAssert((new IntermodalConnectionService())->ready($pdo),'Migrated schema accepted');
statusAssert(IntermodalSegmentStatus::fromRow(['is_verified'=>1])==='verified','Historical row label retained');
statusAssert(!IntermodalSegmentStatus::usable(['status'=>'unreviewed','is_verified'=>1,'is_active'=>1]),'Explicit status is authoritative');
statusAssert(IntermodalSegmentStatus::fromRow(['status'=>['invalid']])==='unreviewed','Validation error can render safely');
echo "intermodal segment status migration tests passed\n";
