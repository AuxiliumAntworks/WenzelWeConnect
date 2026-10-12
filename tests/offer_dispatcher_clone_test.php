<?php
declare(strict_types=1);
namespace App\Services {
    final class CustomerActivityNotificationService { public static function notify(\PDO $pdo, string $event, int $id, ?int $actor): void {} }
}
namespace {
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\OfferCloneService;
$p=foundationFixture();
$p->exec('ALTER TABLE offers ADD tenant_id INTEGER');
$p->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT UNIQUE)');
$p->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other')");
$p->exec('UPDATE offers SET tenant_id=1');
$p->exec('ALTER TABLE customers ADD default_sales_contact_id INTEGER');
$p->exec('UPDATE customers SET default_sales_contact_id=41');
$p->exec('CREATE TABLE wenzel_contacts(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER,is_sales INTEGER)');
$p->exec("INSERT INTO wenzel_contacts VALUES(41,'Customer sales',1,1),(42,'Source sales',1,1),(51,'Dispatcher A',1,0),(52,'Dispatcher B',0,0)");
$p->exec('CREATE TABLE offer_contact_assignments(id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,contact_id INTEGER,assignment_role TEXT,show_on_offer INTEGER DEFAULT 1,show_on_pdf INTEGER DEFAULT 1,sort_order INTEGER DEFAULT 100,department_id INTEGER,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(offer_id,contact_id,assignment_role))');
$p->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_offer,show_on_pdf,sort_order,department_id,created_at) VALUES
 (11,51,'dispatcher',1,1,20,70,'2026-01-01'),(11,52,'dispatcher',0,0,10,0,'2026-01-02'),
 (11,42,'sales',1,1,100,NULL,'2026-01-01'),(11,51,'processor',1,1,30,71,'2026-01-01'),
 (999,51,'dispatcher',1,1,1,999,'2026-01-01')");
$assignments=static fn(int $id): array=>$p->query("SELECT contact_id,assignment_role,show_on_offer,show_on_pdf,sort_order,department_id FROM offer_contact_assignments WHERE offer_id=$id AND assignment_role='dispatcher' ORDER BY sort_order,contact_id")->fetchAll();
$original=$p->query('SELECT * FROM offer_contact_assignments WHERE offer_id=11 ORDER BY id')->fetchAll();
$expected=$assignments(11);
$id=OfferCloneService::create($p,11,7,'version');
trashSame($expected,$assignments($id),'New version preserves all selected dispatchers, order, department and visibility');
trashSame([41],App\Services\SalesAssignmentService::offerSalesIds($p,$id),'Existing customer-sales inheritance remains unchanged');
trashSame(0,(int)$p->query("SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=$id AND assignment_role='processor'")->fetchColumn(),'Other contact roles are not changed incidentally');
trashSame(['2026-09-06 12:34:56'],array_values(array_unique($p->query("SELECT created_at FROM offer_contact_assignments WHERE offer_id=$id AND assignment_role='dispatcher'")->fetchAll(PDO::FETCH_COLUMN))),'New assignments receive creation time');
trashSame($original,$p->query('SELECT * FROM offer_contact_assignments WHERE offer_id=11 ORDER BY id')->fetchAll(),'Original is unchanged');
// Subsequent versions use their direct source, including intervening manual corrections.
$p->exec("UPDATE offer_contact_assignments SET department_id=72,show_on_pdf=0 WHERE offer_id=$id AND contact_id=51 AND assignment_role='dispatcher'");
$next=OfferCloneService::create($p,$id,8,'version');
trashSame($assignments($id),$assignments($next),'Next version retains manual corrections in its direct source');
trashSame($original,$p->query('SELECT * FROM offer_contact_assignments WHERE offer_id=11 ORDER BY id')->fetchAll(),'Root assignments remain unchanged after another version');
$duplicate=OfferCloneService::create($p,$id,8,'duplicate');
trashSame([],$assignments($duplicate),'Unrequested duplicate behavior remains unchanged');
foreach([false,true] as $outer){
 $beforeOffers=$p->query('SELECT * FROM offers ORDER BY id')->fetchAll();
 $beforeAssignments=$p->query('SELECT * FROM offer_contact_assignments ORDER BY id')->fetchAll();
 if($outer)$p->beginTransaction();
 $p->failure='INSERT INTO offer_contact_assignments (`offer_id`';
 trashThrows(fn()=>OfferCloneService::create($p,11,7),'Test database failure');$p->failure='';
 trashSame($outer,$p->inTransaction(),'Caller-owned transaction preserved');
 if($outer)$p->rollBack();
 trashSame($beforeOffers,$p->query('SELECT * FROM offers ORDER BY id')->fetchAll(),'Failed dispatcher copy rolls back new version');
 trashSame($beforeAssignments,$p->query('SELECT * FROM offer_contact_assignments ORDER BY id')->fetchAll(),'Failed copy leaves contacts untouched');
}
$p->exec("DELETE FROM offer_contact_assignments WHERE offer_id=$next AND assignment_role='dispatcher'");
$empty=OfferCloneService::create($p,$next,7,'version');
trashSame([],$assignments($empty),'Explicit empty selection does not refill from root');
echo "PASS: version dispatcher copy, departments, visibility, order, direct source/manual changes, unchanged sales/duplicates and rollback.\n";

}
