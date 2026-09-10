<?php
declare(strict_types=1);
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\OfferCloneService as Clones;
function db_column_exists(string $table,string $column): bool {return App\Core\DatabaseSchema::hasColumn(App\Core\Database::pdo(),$table,$column);}
$p=foundationFixture();
$p->exec('ALTER TABLE offers ADD COLUMN contact_pdf_roles_json TEXT');
$p->exec('ALTER TABLE offers ADD COLUMN booking_fallback_text TEXT');
$p->prepare('UPDATE offers SET booking_fallback_text=? WHERE id=11')->execute(['Rückmeldung bei Beauftragung']);
$p->prepare('UPDATE offers SET contact_pdf_roles_json=? WHERE id=11')->execute(['{"processor":0,"sales":1}']);
$p->exec('ALTER TABLE customers ADD COLUMN default_sales_contact_id INTEGER');
$p->exec('UPDATE customers SET default_sales_contact_id=41');
$p->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER,is_sales INTEGER)');
$p->exec("INSERT INTO wenzel_contacts VALUES (41,'Außendienst Müller',1,1),(42,'Andere Zuordnung',1,1)");
$p->exec('CREATE TABLE offer_contact_assignments (offer_id INTEGER,contact_id INTEGER,assignment_role TEXT)');
$p->exec("INSERT INTO offer_contact_assignments VALUES (11,42,'sales')");
trashSame('AN26-00001',Clones::baseNumber(' AN26-00001-v002 '),'Version suffix normalization');
trashSame('-V3',Clones::baseNumber('-V3'),'Empty base fallback');
$p->noisyInsertId=true;
$id=Clones::create($p,11,7);$row=trashOffer($p,$id);
trashSame('Rückmeldung bei Beauftragung',$row['booking_fallback_text'],'Version must preserve booking fallback text');
trashSame('{"processor":0,"sales":1}',$row['contact_pdf_roles_json'],'Version must preserve offer PDF controls');
trashSame(['AN26-00001-V2',11,2,11,'draft','not_requested','Größe & Süd',7,7,null,null],array_map(fn($k)=>$row[$k],['offer_number','version_root_id','version_number','source_offer_id','status','approval_status','title','created_by','updated_by','public_token','sent_at']),'Version family and reset fields');
trashSame([41],App\Services\SalesAssignmentService::offerSalesIds($p,$id),'New version inherits customer sales, not an old override');
trashSame([42],App\Services\SalesAssignmentService::offerSalesIds($p,11),'Versioning preserves source sales');
trashSame(1,trashOffer($p,11)['version_number'],'Root marked version one');
$blocks=$p->query('SELECT * FROM offer_block_instances WHERE offer_id='.$id.' ORDER BY sort_order,id')->fetchAll();
trashSame(2,count($blocks),'Disabled blocks also copied as before');trashSame('Österreich',$blocks[0]['title'],'UTF-8 title');trashSame('Preis & Größe',$blocks[0]['content'],'Content unchanged');trashSame($p->query('SELECT data_json FROM offer_block_instances WHERE offer_id=11 ORDER BY id')->fetchColumn(),$blocks[0]['data_json'],'JSON snapshots copied byte for byte');trashSame(7,$blocks[0]['created_by'],'Block actor explicit');
trashSame(1,(int)$p->query('SELECT COUNT(*) FROM offer_customer_contacts WHERE offer_id='.$id)->fetchColumn(),'Multiple contact table seeded and copied');
$p->exec("INSERT INTO offers (offer_number,customer_id) VALUES ('AN26-00001-V3',1)");$next=Clones::create($p,$id,8);trashSame('AN26-00001-V4',trashOffer($p,$next)['offer_number'],'Existing suffix outside family skipped');
$copy=Clones::create($p,$id,8,'duplicate');$dup=trashOffer($p,$copy);trashSame(['AN26-00002',null,1,$id,'Größe & Süd · Kopie'],[$dup['offer_number'],$dup['version_root_id'],$dup['version_number'],$dup['source_offer_id'],$dup['title']],'Duplicate starts a new number and family');
trashSame([41],App\Services\SalesAssignmentService::offerSalesIds($p,$copy),'Duplicate inherits customer sales');
trashSame('offer.duplicated',App\Core\Audit::$events[array_key_last(App\Core\Audit::$events)]['event'],'Audit reports operation');
$p->noisyInsertId=false;
foreach([false,true]as$outer){$before=(int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn();if($outer)$p->beginTransaction();$p->failure='INSERT INTO offer_block_instances';trashThrows(fn()=>Clones::create($p,11,7),'Test database failure');$p->failure='';trashSame($outer,$p->inTransaction(),'Clone failure transaction owner');if($outer)$p->rollBack();trashSame($before,(int)$p->query('SELECT COUNT(*) FROM offers')->fetchColumn(),'Failed clone rolled back header and blocks');}
trashThrows(fn()=>Clones::create($p,999,7),'Ursprungsangebot nicht gefunden.');
$p->exec('ALTER TABLE offers DROP COLUMN version_root_id');trashThrows(fn()=>Clones::create($p,11,7),'Die Migration 177_offer_version_families.sql wurde noch nicht ausgeführt.');
echo "offer clone service test passed\n";
