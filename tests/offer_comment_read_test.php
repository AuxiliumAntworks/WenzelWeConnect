<?php
declare(strict_types=1);
require __DIR__.'/support/offer_comment_bootstrap.php';
use App\Services\OfferCommentService as C;
use App\Services\OfferNoteService as N;
use App\Services\OfferShowDataService;

$pdo=commentFixture(); $other=commentFixture(false);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$other);
N::ensureSchema($pdo);
$insert=$pdo->prepare('INSERT INTO offer_notes (offer_id,user_id,note_text,created_at,updated_at) VALUES (11,7,?,"2026-09-06 10:00:00","2026-09-06 10:00:00")');
for($i=1;$i<=55;$i++){$insert->execute(['Notiz '.$i]);}
N::create($pdo,12,'Anderes Angebot',7);
$pdo->exec('INSERT INTO offer_notes (offer_id,user_id,note_text,created_at,updated_at) VALUES (11,999,"Ohne Benutzer","2026-09-07 10:00:00","2026-09-07 10:00:00")');
$notes=N::forOffer($pdo,11);
commentSame(12,count($notes),'Default note limit.');
commentSame(null,$notes[0]['user_name'],'Missing user remains visible via left join.');
commentSame('Notiz 55',$notes[1]['note_text'],'Ties ordered by descending ID.');
commentSame('Müller & Söhne',$notes[1]['user_name'],'Explicit connection and Unicode user label.');
commentSame(1,count(N::forOffer($pdo,11,0)),'Lower note limit clamp.');
commentSame(50,count(N::forOffer($pdo,11,100)),'Upper note limit clamp.');
commentSame([],N::forOffer($pdo,999),'Missing offer yields empty history.');
$insert=$pdo->prepare('INSERT INTO leads (offer_id,created_by,source,description,status_code,created_at,deleted_at) VALUES (11,7,"offer_comment",?,"open","2026-09-06 10:00:00",NULL)');
for($i=1;$i<=15;$i++){$insert->execute(['Lead '.$i]);}
$pdo->exec('INSERT INTO leads (offer_id,created_by,source,description,status_code,created_at,deleted_at) VALUES (11,7,"offer_comment","Gelöscht","open","2026-09-07 10:00:00","deleted"),(12,7,"offer_comment","Andere Zuordnung","open","2026-09-07 10:00:00",NULL),(11,7,"manual","Andere Quelle","open","2026-09-07 10:00:00",NULL)');
$leads=C::forOffer($pdo,11);
commentSame(12,count($leads),'Lead history stays limited to twelve.');
commentSame('Lead 15',$leads[0]['description'],'Lead source, offer and deletion filter, using supplied connection.');
$data=(new OfferShowDataService())->comments($pdo,11);
commentSame(24,$data['count'],'Counter combines both displayed histories.');
commentSame('Offen',$data['leads'][0]['status_label'],'Status catalog resolved before rendering.');
$other->exec('INSERT INTO leads (offer_id,created_by,source,description,created_at) VALUES (11,7,"offer_comment","Altschema","2026-09-06")');
commentSame('Altschema',C::forOffer($other,11)[0]['description'],'Missing deleted_at column remains supported.');
$other->exec('ALTER TABLE leads ADD COLUMN deleted_at TEXT');$other->exec('UPDATE leads SET deleted_at="deleted"');
commentSame([],C::forOffer($other,11),'New column recognized without stale metadata.');
$pdo->failure='SHOW COLUMNS';
commentSame('Gelöscht',C::forOffer($pdo,11)[0]['description'],'Historical metadata failure skips only the deletion predicate.');
$pdo->failure='';
$log=tempnam(sys_get_temp_dir(),'offer-comments-log-');$oldLog=ini_set('error_log',$log);
try {
    $pdo->failure='SELECT l.*'; commentSame([],C::forOffer($pdo,11),'Failed lead read falls back to empty.');
    $pdo->failure='SELECT n.*'; commentSame([],N::forOffer($pdo,11),'Failed note read falls back to empty.');
    $pdo->failure='CREATE TABLE IF NOT EXISTS offer_notes';
    commentSame(12,count(N::forOffer($pdo,11)),'Existing note table remains readable when ensure fails.');
    $pdo->failure='';$pdo->leadSchemaFailure=true;
    commentSame([],C::forOffer($pdo,11),'Failed lead initialization falls back to empty.');
    $data=(new OfferShowDataService())->comments($pdo,11);
    commentSame(12,$data['count'],'Failed optional lead history does not hide notes.');
    $text=(string)file_get_contents($log);
    foreach(['Offer comment leads could not be loaded:','Offer notes could not be loaded:','Offer notes schema ensure failed:'] as $prefix) {
        commentSame(true,str_contains($text,$prefix),'Diagnostic retained: '.$prefix);
    }
} finally {ini_set('error_log',$oldLog);unlink($log);}
echo "offer comment read test passed\n";
