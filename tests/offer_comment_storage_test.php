<?php
declare(strict_types=1);
require __DIR__.'/support/offer_comment_bootstrap.php';
use App\Services\OfferCommentService as C;
use App\Services\OfferNoteService as N;
use App\Core\Audit;

$pdo=commentFixture(); $other=commentFixture();
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$other);
$GLOBALS['commentTestActor']=99;
$noteId=N::create($pdo,11,'Größe &amp; Süd<br>Straße',7);
$note=$pdo->query('SELECT * FROM offer_notes')->fetch();
commentSame($noteId,(int)$note['id'],'Returned note ID.');
commentSame([11,7,"Größe & Süd\nStraße"],[(int)$note['offer_id'],(int)$note['user_id'],$note['note_text']],'Note stores normalized text and explicit author.');
commentSame(0,(int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn(),'Note creates no lead.');
commentSame(0,(int)$pdo->query('SELECT COUNT(*) FROM lead_entries')->fetchColumn(),'Note creates no lead entry.');
commentSame(false,(bool)$other->query("SELECT name FROM sqlite_master WHERE name='offer_notes'")->fetchColumn(),'Note uses supplied connection.');
commentSame('offer.note.created',Audit::$events[0]['event'],'Note audit event.');
commentSame(7,Audit::$events[0]['userId'],'Note audit author.');
N::create($pdo,11,'Ohne Benutzer',0);
commentSame(null,$pdo->query('SELECT user_id FROM offer_notes ORDER BY id DESC LIMIT 1')->fetchColumn(),'Absent explicit author stays null, despite ambient user.');
$oldNotes=$pdo->query('SELECT * FROM offer_notes ORDER BY id')->fetchAll(); N::ensureSchema($pdo);
commentSame($oldNotes,$pdo->query('SELECT * FROM offer_notes ORDER BY id')->fetchAll(),'Note schema initialization is idempotent.');
foreach ([[0,'Text','Angebot fehlt.'],[999,'Text','Angebot wurde nicht gefunden.'],[11,'{"blocks":[]}','Notiz fehlt.']] as [$id,$text,$error]) {
    commentThrows(static fn()=>N::create($pdo,$id,$text,7),$error);
}
$link='https://example.test/system/offers/show?id=11';
$pdo->calendarSchemaFailure=true;
$id=C::createLead($pdo,11,"Kommentar Größe\n\nSüd",7,$link);
$lead=$pdo->query('SELECT * FROM leads WHERE id='.$id)->fetch();
$entry=$pdo->query('SELECT * FROM lead_entries WHERE lead_id='.$id)->fetch();
commentSame([1,33,11,7,7,7],array_values(array_map('intval',array_intersect_key($lead,array_flip(['customer_id','customer_contact_id','offer_id','responsible_user_id','created_by','updated_by'])))),'Lead links customer, contact, offer and actor.');
commentSame('Kommentar zu Angebot A-Ö-001 · Lieferung Süd',$lead['subject'],'Lead subject.');
commentSame(['comment','open','offer_comment'],[$lead['lead_type_code'],$lead['status_code'],$lead['source']],'Lead type, status and origin.');
$meta=json_decode($lead['metadata_json'],true);
commentSame([$link,11,'Größe & Süd','offer_detail_comment'],[$meta['offer_link'],$meta['offer_id'],$meta['customer_name'],$meta['origin']],'Metadata link and Unicode.');
commentSame(1,preg_match('/^offer-comment:11:[a-f0-9]{32}$/',$lead['source_reference']),'Unique lookup reference format.');
commentSame([$id,7,$lead['description']],[(int)$entry['lead_id'],(int)$entry['user_id'],$entry['entry_text']],'History is written with the same text and actor.');
commentSame(false,$pdo->inTransaction(),'Lead transaction committed.');
commentSame('offer.comment.lead_created',end(Audit::$events)['event'],'Lead audit event.');
foreach ([[11,0,10],[12,0,9],[13,0,2],[11,-1,10]] as [$offerId,$actor,$expected]) {
    $id=C::createLead($pdo,$offerId,'Rückfall',$actor,'https://example.test/offer/'.$offerId);
    commentSame($expected,(int)$pdo->query('SELECT responsible_user_id FROM leads WHERE id='.$id)->fetchColumn(),'Historical responsible-user fallback.');
}
$missingCustomer=commentFixture();
commentThrows(static fn()=>C::createLead($missingCustomer,14,'Text',7,$link),'Angebot wurde nicht gefunden.');
$missingCustomer->exec("INSERT INTO customers VALUES (0,'Kein Kunde','')");
$missingCustomer->exec('UPDATE offers SET customer_id=0 WHERE id=14');
commentThrows(static fn()=>C::createLead($missingCustomer,14,'Text',7,$link),'Angebot ist keinem Kunden zugeordnet.');
$noUser=commentFixture();$noUser->exec('DELETE FROM users');
commentThrows(static fn()=>C::createLead($noUser,13,'Text',0,$link),'Kein verantwortlicher Benutzer für den Lead ermittelbar.');
foreach ([[0,'Text','Angebot fehlt.'],[999,'Text','Angebot wurde nicht gefunden.'],[11,'{"blocks":[]}','Kommentar fehlt.']] as [$offerId,$text,$error]) {
    commentThrows(static fn()=>C::createLead($pdo,$offerId,$text,7,$link),$error);
}
foreach (['INSERT INTO leads','SELECT id, offer_id, metadata_json','INSERT INTO lead_entries'] as $failure) {
    $failed=commentFixture();$failed->failure=$failure;
    commentThrows(static fn()=>C::createLead($failed,11,'Rollback',7,$link),'Test database failure');
    commentSame(0,(int)$failed->query('SELECT COUNT(*) FROM leads')->fetchColumn(),'Failure rolls back lead.');
    commentSame(0,(int)$failed->query('SELECT COUNT(*) FROM lead_entries')->fetchColumn(),'Failure rolls back entry.');
    commentSame(false,$failed->inTransaction(),'Failed lead transaction closed.');
    commentSame([],Audit::$events,'Failed creation emits no success audit.');
}
$failed=commentFixture();$failed->exec("CREATE TRIGGER break_link AFTER INSERT ON leads BEGIN UPDATE leads SET metadata_json='{}' WHERE id=NEW.id; END");
commentThrows(static fn()=>C::createLead($failed,11,'Text',7,$link),'Der Link zum Angebot konnte im Lead nicht verifiziert werden.');
commentSame(0,(int)$failed->query('SELECT COUNT(*) FROM leads')->fetchColumn(),'Failed link verification rolls back.');
$failed=commentFixture();$failed->exec('CREATE TRIGGER hide_insert AFTER INSERT ON leads BEGIN DELETE FROM leads WHERE id=NEW.id; END');
commentThrows(static fn()=>C::createLead($failed,11,'Text',7,$link),'Lead konnte nicht ermittelt werden.');
commentSame(false,$failed->inTransaction(),'Missing lookup result rolls back.');
$failed=commentFixture();$failed->failure='INSERT INTO offer_notes';
commentThrows(static fn()=>N::create($failed,11,'Text',7),'Test database failure');
commentSame(0,(int)$failed->query('SELECT COUNT(*) FROM offer_notes')->fetchColumn(),'Failed note insert stores nothing.');
commentSame([],Audit::$events,'Failed note insert emits no success audit.');
echo "offer comment storage test passed\n";

$missingNumber=commentFixture();$missingNumber->exec("UPDATE offers SET offer_number='' WHERE id=11");
$missingNumberId=C::createLead($missingNumber,11,'Ohne Nummer',7,$link);
commentSame('Kommentar zu Angebot ohne Angebotsnummer · Lieferung Süd',$missingNumber->query('SELECT subject FROM leads WHERE id='.$missingNumberId)->fetchColumn(),'No internal ID in new comment subject.');
