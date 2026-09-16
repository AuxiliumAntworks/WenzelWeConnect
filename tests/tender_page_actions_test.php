<?php
declare(strict_types=1);
namespace App\Services {
    final class TenderRepository {
        public static bool $fail=false;
        public static function activity(\PDO $pdo,int $id,string $event,string $description,array $data):void {
            if(self::$fail)throw new \RuntimeException('activity failed');
            $pdo->prepare('INSERT INTO activity(tender_id,event) VALUES(?,?)')->execute([$id,$event]);
        }
    }
    final class TenderDocumentService {
        public static function fileUploadHasFiles(?array $files):bool{return !empty($files['name']);}
        public static function storeMessageAttachments(\PDO $pdo,int $tid,int $rid,int $mid,?array $files):array{return ['count'=>empty($files['name'])?0:1];}
    }
}
namespace {
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\TenderPublicRequestActionService as Actions;
use App\Services\TenderPageService as Pages;
function tenderPageAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new Pdo\Sqlite('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->createFunction('NOW',fn()=>'2026-09-16 10:00:00');
$pdo->exec('CREATE TABLE tender_price_requests(id INTEGER PRIMARY KEY,status_code TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE tender_price_request_messages(id INTEGER PRIMARY KEY,request_id INTEGER,sender_contact_id INTEGER,sender_name TEXT,sender_email TEXT,message_text TEXT,is_result INTEGER,created_at TEXT)');
$pdo->exec('CREATE TABLE activity(tender_id INTEGER,event TEXT)');
$pdo->exec("INSERT INTO tender_price_requests VALUES(5,'open',NULL)");
$record=['id'=>5,'tender_id'=>8,'status_code'=>'open','contact_name'=>'Jörg Müller','contact_email'=>'test@example.test','assigned_contact_id'=>9];
$token='token + unicode ü';
$base='/tender/request?token='.rawurlencode($token);
tenderPageAssert(Actions::apply($pdo,$record,$token,['action'=>'decline','decline_reason'=>'x'],null)===$base.'&error=decline_reason','A short decline reason must not be persisted');
App\Services\TenderRepository::$fail=true;
try{Actions::apply($pdo,$record,$token,['action'=>'decline','decline_reason'=>'Keine Kapazität'],null);throw new RuntimeException('Failure expected');}catch(RuntimeException $e){tenderPageAssert($e->getMessage()==='activity failed','Unexpected decline failure');}
tenderPageAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_price_request_messages')->fetchColumn()===0 && $pdo->query('SELECT status_code FROM tender_price_requests')->fetchColumn()==='open','Decline must roll back message and status together');
App\Services\TenderRepository::$fail=false;
tenderPageAssert(Actions::apply($pdo,$record,$token,['action'=>'decline','decline_reason'=>'Keine Kapazität'],null)===$base.'&declined=1','Valid decline must redirect with the original encoded token');
$message=$pdo->query('SELECT * FROM tender_price_request_messages')->fetch();
tenderPageAssert($message['sender_name']==='Jörg Müller' && str_contains($message['message_text'],'Kapazität'),'Default contact and Unicode reason must survive');
$record['status_code']='declined';
Actions::apply($pdo,$record,$token,['action'=>'decline'],null);
tenderPageAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_price_request_messages')->fetchColumn()===1,'Repeated decline must not append a second message');
tenderPageAssert(Actions::apply($pdo,$record,$token,['message_text'=>'Noch eine Antwort'],null)===$base.'&error=closed','Closed requests must reject answers');
$record['status_code']='accepted';$pdo->exec("UPDATE tender_price_requests SET status_code='accepted'");
Actions::apply($pdo,$record,$token,['message_text'=>'Grüße'],null);
tenderPageAssert($pdo->query('SELECT status_code FROM tender_price_requests')->fetchColumn()==='accepted','Reply must retain an accepted result');
tenderPageAssert(Actions::apply($pdo,$record,$token,[],null)===$base.'&error=empty','Empty replies must not be stored');
tenderPageAssert(Pages::finalDocuments($pdo,0,0,'')===null,'Invalid public download scope must be rejected before querying');
echo "tender page/action tests passed\n";
}
