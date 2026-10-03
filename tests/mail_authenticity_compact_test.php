<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{MailAuthenticityVariableService,MailFooterService,MailEditorService};
$proof=['tenant_name'=>'Firma & <Test>', 'code'=>'F24C-5C96-51BD-FCDA-E5E2-8357-1B9A-64E2', 'url'=>'https://example.test/check','primary'=>'#82BC21'];
$json=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{mail.pruefhinweis}']]]]);
$footer=MailFooterService::render($json,[]);
foreach ([false,true] as $html) {
 foreach (['{mail.pruefhinweis}','{{mail.pruefhinweis}}',$footer[$html?'html':'plain']] as $body) {
  mailCheck(str_contains($body,'{mail.pruefhinweis}'),'Template retains token');
  $result=MailAuthenticityVariableService::replace($body,$proof,$html);
  mailCheck(!str_contains($result,'{mail.'),'No unresolved token');
  mailSame(1,substr_count($result,$proof['code']),'One proof code');
  mailCheck(str_contains($result,'Versanddatum, Betreff und Absender vergleichen.'),'Comparison retained');
  mailCheck(str_contains($result,'keinen unveränderten Mailinhalt'),'Content limit retained');
  if ($html) {
   $doc=\Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$result.'</body></html>',LIBXML_NOERROR,'UTF-8');
   $a=$doc->getElementsByTagName('a');mailSame(1,$a->length,'Exactly one button');
   mailSame($proof['url'],$a->item(0)->getAttribute('href'),'URL has no code');
   mailSame('E-Mail prüfen',$a->item(0)->textContent,'Button label');
   mailCheck(str_contains($a->item(0)->getAttribute('style'),'padding:10px 16px'),'Shared button');
   mailCheck(str_contains($result,'Firma &amp; &lt;Test&gt;'),'Escaped company');
   mailSame(0,$doc->getElementsByTagName('test')->length,'No markup injection');
  } else { mailCheck(!str_contains($result,'<a'),'Readable text alternative'); }
 }
 mailSame('Vorher  /  nachher',MailAuthenticityVariableService::replace('Vorher {mail.pruefhinweis} / {{mail.pruefhinweis}} nachher',null,$html),'Unavailable proof clears both forms');
}
mailSame('Unverändert {andere.variable}',MailAuthenticityVariableService::replace('Unverändert {andere.variable}',$proof,true),'Other content untouched');
echo "Compact proof: editor footer, HTML/text, both braces, unavailable proof, escaping and button passed.\n";

$pdo=mailFixture();
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER);
INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel Test','wenzel.example.test',1),(22,'other','Andere Firma','other.example.test',1),(33,'blocked','Gesperrt','blocked.example.test',0)");
$service=new App\Services\AuthenticityService($pdo,new App\Services\AuthenticityRegistry(realpath(dirname($mailLogTestDirectory)).'/'.basename($mailLogTestDirectory).'/proofs'));
$rows=[];
$log=new App\Services\MailLogService(indexWriter:static function(array $row)use(&$rows):void{$rows[]=$row;},authenticity:$service);
$codes=[];
foreach ([false,true] as $html) {
 foreach (['{mail.pruefhinweis}','{{mail.pruefhinweis}}',$footer[$html?'html':'plain']] as $body) {
  foreach (['mail','graph'] as $transport) {
   $subject='Betreff {mail.pruefhinweis}';
   if($transport==='mail') {
    $mail=new App\Services\MailMessage('to@example.test',$subject,$body,'sender@example.test','Sender','reply@example.test','cc@example.test','bcc@example.test',$html,[['name'=>'test.bin','content'=>"binary\0\xff"]],'attachments',22);
    $sent=null;
    $log->send($mail,'fixture',static function($prepared)use(&$sent):bool{$sent=$prepared;return true;});
    $result=$sent->body;
    foreach(['to','subject','fromEmail','fromName','replyTo','cc','bcc','html','attachments','format','tenantId'] as $field)mailSame($mail->$field,$sent->$field,'Preserves '.$field);
   } else {
    $mail=['subject'=>$subject,'body'=>['contentType'=>$html?'HTML':'Text','content'=>$body],'toRecipients'=>[['emailAddress'=>['address'=>'to@example.test']]],'attachments'=>[['name'=>'test.bin','contentBytes'=>base64_encode("binary\0\xff")]]];
    $sent=null;
    $log->sendGraph($mail,'sender@example.test',static function($prepared)use(&$sent):bool{$sent=$prepared;return true;},22);
    $result=$sent['body']['content'];
    foreach(['subject','toRecipients','attachments'] as $field)mailSame($mail[$field],$sent[$field],'Graph preserves '.$field);
   }
   preg_match('/[A-F0-9]{4}(?:-[A-F0-9]{4}){7}/',$result,$match);$code=$match[0]??'';
   mailCheck($code!=='','Real reserved code');$codes[]=$code;
   mailSame(1,substr_count($result,$code),'Compact variable replaces automatic block');
   mailSame(1,substr_count($result,'E-Mail prüfen'),'Single action');
   mailCheck(!str_contains($result,'{mail.')&&!str_contains($result,'Ein gültiger Code allein'),'No token or legacy appendix');
   mailSame($result,end($rows)['message']['body'],'Archive matches actual send');
   mailCheck($service->checkMail($code,'other.example.test',$log)!==null,'Actual proof published for sender tenant');
   mailSame(null,$service->checkMail($code,'wenzel.example.test',$log),'Tenant boundary preserved');
  }
 }
 foreach(['mail','graph'] as $transport) {
  $body='Vorher {mail.pruefhinweis} / {{mail.pruefhinweis}} nachher';
  if($transport==='mail')$log->send(new App\Services\MailMessage('to@example.test','Betreff',$body,'sender@example.test','','',html:$html,tenantId:33),'fixture',static function($prepared):bool{mailSame('Vorher  /  nachher',$prepared->body,'Unavailable proof clears compact token');return true;});
  else $log->sendGraph(['body'=>['contentType'=>$html?'HTML':'Text','content'=>$body]],'sender@example.test',static function($prepared):bool{mailSame('Vorher  /  nachher',$prepared['body']['content'],'Unavailable Graph proof clears compact token');return true;},33);
 }
}
mailSame(count($codes),count(array_unique($codes)),'Every send gets a new code');
echo "Compact transport: no duplicate appendix, HTML/text, both braces, global footer, Graph, archive, proof, tenant boundary and unavailable proof passed.\n";

foreach ([false,true] as $html) {
 $body=$html?'<p>Original &amp; unverändert</p>':'Original unverändert';
 $log->send(new App\Services\MailMessage('to@example.test','Betreff',$body,'sender@example.test','','',html:$html,tenantId:22),'fixture',static function($prepared)use($body):bool{mailSame($body,$prepared->body,'No variable means no appended block');return true;});
 $log->sendGraph(['body'=>['contentType'=>$html?'HTML':'Text','content'=>$body]],'sender@example.test',static function($prepared)use($body):bool{mailSame($body,$prepared['body']['content'],'Graph without variable remains unchanged');return true;},22);
}
echo "No variable: original HTML/text remains unchanged in standard and Graph transport.\n";
