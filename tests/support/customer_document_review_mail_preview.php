<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);$loader=require $root.'/vendor/autoload.php';$loader->setPsr4('App\\',$root.'/app');require $root.'/app/Helpers/helpers.php';require __DIR__.'/CustomerDocumentReviewNotificationReference.php';
final class ReviewMailPreviewStatement extends PDOStatement {
 public function execute(?array $params=null):bool{return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [['id'=>1,'name'=>'Synthetic reviewer','email'=>'reviewer@example.invalid']];}
}
final class ReviewMailPreviewPdo extends PDO {
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new ReviewMailPreviewStatement();}
}
$input=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);$kind=$input['kind']??'normal';
$doc=['id'=>21,'document_number'=>'DOC-SYNTHETIC-21','customer_name'=>'Testkunde Süd & Partner GmbH','contact_title'=>'Dr.','contact_first_name'=>'Maria','contact_last_name'=>'Muster','title'=>'Begleitbrief zum Angebot','subject'=>'Dokument zur Abstimmung','offer_number'=>'A-SYN-2026-17','offer_title'=>'Transport und Lagerung','document_date'=>'2026-10-16','approval_mode'=>$input['mode']??'all'];
if($kind==='empty')foreach(['contact_title','contact_first_name','contact_last_name','title','subject','offer_number','offer_title','document_date'] as $key)$doc[$key]='';
if($kind==='long'){$doc['customer_name']=str_repeat('Langer synthetischer Kundenname & Partner ',5);$doc['title']=str_repeat('Ausführlicher Dokumenttitel ',8);$doc['subject']='Sonderzeichen <script>alert("escaped")</script> & Grüße';}
if(!empty($input['baseline'])){(new CustomerDocumentReviewNotificationReference())->notifyInternalUsers(new ReviewMailPreviewPdo(),[1],$doc,'Dokument zur internen Freigabe','Bitte prüfen und entscheiden Sie das Dokument.',true);$html=ReviewNotificationReferenceTransport::$messages[0][2];}
else $html=App\Views\CustomerDocumentReviewMail::html($doc,'http://127.0.0.1:8088/system/documents/show?id=21');
echo '<!doctype html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>'.$html.'</body></html>';
