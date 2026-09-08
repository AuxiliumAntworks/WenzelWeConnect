<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\OfferStaleDailyPriceService as Stale;
$pdo=domainFixture();
$pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY,name TEXT,code TEXT,block_type TEXT,config_json TEXT,group_code TEXT)');
$pdo->exec('CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,block_id INTEGER,is_enabled INTEGER)');
$pdo->exec("INSERT INTO offer_blocks VALUES (45,'Tagespreis','daily','text','{}','')");
$pdo->exec("UPDATE offers SET status='sent',sent_at='2026-09-01 12:00:00' WHERE id IN (21,22)");
$pdo->exec('INSERT INTO offer_block_instances (offer_id,block_id,is_enabled) VALUES (21,45,1),(22,45,1)');
$result=Stale::process($pdo,1);
mailSame(1,$result['rejected'],'Respects successful-rejection limit');
mailSame('Keine Rückmeldung',$pdo->query('SELECT rejection_reason_label FROM offers WHERE id=21')->fetchColumn(),'Unicode rejection reason preserved');
mailSame('sent',$pdo->query('SELECT status FROM offers WHERE id=22')->fetchColumn(),'Second offer remains for next batch');
$result=Stale::process($pdo,10);mailSame(1,$result['rejected'],'Next batch ignores final offers');
mailSame(0,Stale::process($pdo,10)['rejected'],'Repeated run has no duplicate rejection');
// A full page of ineligible offers must not starve a later daily-price offer.
for($id=100;$id<205;$id++){$pdo->exec("INSERT INTO offers (id,status,customer_id,sent_at,created_at,updated_at) VALUES ($id,'accepted',1,'2026-08-01 12:00:00',NOW(),NOW())");}
$pdo->exec("UPDATE offers SET status='sent',sent_at='2026-09-01 12:00:00' WHERE id=22");
$result=Stale::process($pdo,1);mailSame(1,$result['rejected'],'Pagination scans past ineligible page');mailCheck($result['checked']>100,'More than first candidate page inspected');
// Simulate another writer changing status immediately before the conditional update.
$pdo->exec("UPDATE offers SET status='sent' WHERE id=22");
$pdo->exec("CREATE TRIGGER concurrent_accept BEFORE UPDATE OF status ON offers WHEN NEW.id=22 AND NEW.status='rejected' BEGIN UPDATE offers SET status='accepted' WHERE id=22; SELECT RAISE(IGNORE); END");
$result=Stale::process($pdo,1);mailSame(1,$result['conflicts'],'Concurrent status update counted as conflict');mailSame('accepted',$pdo->query('SELECT status FROM offers WHERE id=22')->fetchColumn(),'Concurrent acceptance preserved');
echo "offer stale daily price service test passed\n";
