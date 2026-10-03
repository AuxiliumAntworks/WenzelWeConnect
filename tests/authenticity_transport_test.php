<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\{AuthenticityService,AuthenticityRegistry,GraphClient,GraphMailTransport,MailLogService,MailMessage,PhpMailTransport,SmtpMailTransport,SmtpConnection,WeMailComposeService};
$pdo=packageFixture();
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER); INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel Test','wenzel.example.test',1),(22,'other','Andere Firma','other.example.test',1)");
$_ENV['AUTHENTICITY_CHECK_ENABLED']='1';
$_ENV['AUTHENTICITY_DIRECTORY']=realpath(dirname($mailLogTestDirectory)).'/'.basename($mailLogTestDirectory).'/proofs';
$registry=new AuthenticityRegistry();$service=new AuthenticityService($pdo,$registry);
$log=new MailLogService(indexWriter:static fn()=>null,authenticity:$service);
$mail=new MailMessage('to@example.test','Betreff','Original {mail.pruefhinweis}','sender@example.test','Test','',tenantId:22);
$native=null;
mailCheck((new PhpMailTransport(static function($to,$subject,$body,$headers)use(&$native):bool{$native=$body;return true;},$log))->send($mail),'Native send');
mailCheck(str_contains($native,'Prüfcode: ')&&str_contains($native,'other.example.test/check'),'PHP actual MIME contains code for correct tenant');
$smtp=new class implements SmtpConnection{
    public array $writes=[];public array $responses=['220 hello','250 ehlo','250 from','250 to','354 data','250 accepted','221 quit'];
    public function read():string{return array_shift($this->responses)??'';}
    public function write(string $data):void{$this->writes[]=$data;}
    public function startTls():bool{return true;}
    public function close():void{}
};
$settings=['host'=>'synthetic','port'=>25,'encryption'=>'','username'=>'','password'=>'','helo'=>'test','timeout'=>5];
mailCheck((new SmtpMailTransport(fn()=>$smtp,$settings,$log))->send($mail),'SMTP send');
mailCheck(str_contains(implode('',$smtp->writes),'Prüfcode: ')&&str_contains(implode('',$smtp->writes),'other.example.test/check'),'SMTP actual MIME contains code');
$graph=new MailGraphAdapter();$graph->responses=[['status'=>202,'body'=>'']];
$sender=['id'=>1,'access_token'=>'synthetic','mailbox_address'=>'sender@example.test','mailbox_type'=>'personal','granted_scopes'=>'Mail.Send'];
GraphClient::usingTransport($graph,fn()=>mailCheck((new GraphMailTransport($sender,$log))->send($mail),'Graph send'));
$payload=json_decode($graph->requests[0]['body'],true)['message'];
mailCheck(str_contains($payload['body']['content'],'other.example.test/check'),'Graph provider payload contains proof');

$snapshot=['subject'=>'Reply','body'=>['contentType'=>'HTML','content'=>'<p>Reply {mail.pruefhinweis}</p>'],'toRecipients'=>[['emailAddress'=>['address'=>'to@example.test']]],'attachments'=>[]];
$send=fn()=>WeMailComposeService::send(['pdo'=>$pdo,'user_id'=>7,'selection'=>['mailbox_id'=>12]],['mailbox_type'=>'personal','mailbox_address'=>'sender@example.test'],'original','reply','synthetic','','to@example.test','','','Reply','<p>Reply {mail.pruefhinweis}</p>',[]);
$graph->requests=[];$graph->responses=[['body'=>'{"id":"draft"}'],['body'=>'{}'],['body'=>json_encode($snapshot)],['body'=>'{}'],['status'=>202,'body'=>'']];
GraphClient::usingTransport($graph,fn()=>mailSame('Antwort gesendet.',$send(),'Reply with code'));
mailSame(['POST','PATCH','GET','PATCH','POST'],array_column($graph->requests,'method'),'Final proof added to real draft before send');
$patched=json_decode($graph->requests[3]['body'],true);
mailCheck(str_contains($patched['body']['content'],'Prüfcode: '),'Reply PATCH has code');
$entries=array_map(static fn($file)=>json_decode(file_get_contents($file),true),glob($_ENV['MAIL_LOG_DIRECTORY'].'/*/*.json'));
$replies=array_values(array_filter($entries,static fn($row)=>$row['message']['subject']==='Reply'));
mailSame($patched['body']['content'],$replies[0]['message']['body'],'Reply archive matches final draft');
$graph->requests=[];$graph->responses=[['body'=>'{"id":"draft"}'],['body'=>'{}'],['body'=>json_encode($snapshot)],new RuntimeException('proof patch failed'),['body'=>'{}']];
GraphClient::usingTransport($graph,fn()=>mailThrows($send,'proof patch failed'));
mailSame(['POST','PATCH','GET','PATCH','DELETE'],array_column($graph->requests,'method'),'Failed proof PATCH never sends');
echo "Authenticity transports: actual PHP/SMTP MIME, Graph payload, final WeMail draft and failed PATCH isolation passed.\n";
