<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\GraphClient;
use App\Services\WeMailComposeService as Compose;
use App\Services\WeMailInlineImageService as Inline;
use App\Services\WeMailAccessPolicy as Policy;
$pdo=packageFixture();
$context=['pdo'=>$pdo,'user_id'=>7,'selection'=>['mailbox_id'=>12]];
$mailbox=['mailbox_type'=>'personal','mailbox_address'=>'me@example.test'];
$graph=new MailGraphAdapter();
$send=fn()=>Compose::send($context,$mailbox,'original-id','reply','controlled-token','<p>Jörg Müller</p>','to@example.test','cc@example.test','bcc@example.test','Grüße Österreich','<p>Rückfrage Größe</p>',[['name'=>'Österreich.txt','mime'=>'text/plain','content'=>'Grüße']]);
$snapshot=['subject'=>'Grüße Österreich','body'=>['contentType'=>'HTML','content'=>'<p>Rückfrage Größe</p>'],
    'toRecipients'=>[['emailAddress'=>['address'=>'to@example.test']]], 'ccRecipients'=>[['emailAddress'=>['address'=>'cc@example.test']]], 'bccRecipients'=>[['emailAddress'=>['address'=>'bcc@example.test']]],
    'attachments'=>[['name'=>'Übernommen.pdf','contentType'=>'application/pdf','contentBytes'=>base64_encode("%PDF\0forward")]],
    'attachments@odata.nextLink'=>'https://graph.microsoft.com/v1.0/me/messages/draft-1/attachments?$skip=1'];
$graph->responses=[['body'=>'{"id":"draft-1"}'],['body'=>'{}'],['body'=>'{}'],['body'=>json_encode($snapshot)],['body'=>'{"value":[]}'],['body'=>'{}']];
GraphClient::usingTransport($graph,fn()=>mailSame('Antwort gesendet.',$send(),'Reply sends draft'));
mailSame(['POST','PATCH','POST','GET','GET','POST'],array_column($graph->requests,'method'),'Draft, update, attachment, snapshot with pagination, send sequence');
$logs=glob($_ENV['MAIL_LOG_DIRECTORY'].'/*/*.json');
$logged=json_decode(file_get_contents(end($logs)),true);
mailSame('accepted',$logged['status'],'WeMail transport acceptance logged');
mailSame('bcc@example.test',$logged['message']['bcc'],'WeMail full BCC logged');
mailSame("%PDF\0forward",base64_decode($logged['message']['attachments'][0]['content_base64']),'Inherited attachment logged');
$payload=json_decode($graph->requests[1]['body'],true);
mailSame('Grüße Österreich',$payload['subject'],'Subject preserves Unicode');
mailSame('bcc@example.test',$payload['bccRecipients'][0]['emailAddress']['address'],'BCC preserved');
mailSame('Grüße',base64_decode(json_decode($graph->requests[2]['body'],true)['contentBytes']),'Attachment bytes preserved');
$graph->requests=[];$graph->responses=[['body'=>'{"id":"draft-2"}'],new RuntimeException('PATCH failed'),['body'=>'{}']];
GraphClient::usingTransport($graph,fn()=>mailThrows($send,'PATCH failed'));
mailSame(['POST','PATCH','DELETE'],array_column($graph->requests,'method'),'Unsent draft cleaned after preparation failure');
$graph->requests=[];$graph->responses=[['body'=>'{"id":"draft-3"}'],['body'=>'{}'],['body'=>'{}'],['body'=>json_encode($snapshot)],['body'=>'{"value":[]}'],new RuntimeException('send uncertain')];
GraphClient::usingTransport($graph,fn()=>mailThrows($send,'Kontrolle im Postfach'));
mailSame(['POST','PATCH','POST','GET','GET','POST'],array_column($graph->requests,'method'),'Uncertain send neither retried nor deleted');
$html='<img src="cid:Gr%C3%B6%C3%9Fe@id">';
mailCheck(str_contains(Inline::embedInlineImages($html,['größe@id'=>'data:image/png;base64,eA==']),'data:image/png'),'CID normalization preserves Unicode');
$selection=['connection_id'=>1,'connections'=>[['id'=>1,'granted_scopes'=>'Mail.ReadWrite']]];
mailSame(true,Policy::mailWriteAccess($selection,$mailbox)['allowed'],'Personal write scope recognized');
mailSame(false,Policy::mailWriteAccess($selection,['mailbox_type'=>'shared'])['allowed'],'Personal scope cannot authorize shared mailbox');
echo "wemail compose service test passed\n";
