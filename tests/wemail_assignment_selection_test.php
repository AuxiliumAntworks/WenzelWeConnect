<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\{WeMailAssignmentSelectionService as Selection,WeMailAssignmentService as Assignment};
use App\Views\ViewRenderer;
function page_start(string $title,string $subtitle=''):void {echo '<main>';}
function page_end():void {echo '</main>';}
$pdo=packageFixture();
$pdo->createFunction('SUBSTRING_INDEX',static fn($value,$separator,$count)=>implode($separator,array_slice(explode($separator,$value),$count<0?$count:0,$count<0?null:$count)));
$pdo->exec("UPDATE customers SET email='office@mueller.example',main_customer_number='K-100',city='Graz' WHERE id=1");
$pdo->exec("INSERT INTO customers(id,name,email,status,main_customer_number,city) VALUES(2,'Özlem GmbH','office@ozlem.example','active','K-200','Wien'),(3,'Archivfirma','old@archive.example','archived','K-300','Graz')");
$pdo->exec("INSERT INTO customer_contacts(id,customer_id,first_name,last_name,email) VALUES(41,1,'Jörg','Müller','joerg@mueller.example')");
$incoming=['subject'=>'Grüße <script>evil</script>','from'=>['emailAddress'=>['address'=>'JOERG@MUELLER.EXAMPLE']],'hasAttachments'=>true];
$mailbox=['mailbox_address'=>'me@wenzel.example'];
mailSame(1,Selection::detect($pdo,$incoming,$mailbox,[])['id'],'Contact email prefills company');
$incoming['from']['emailAddress']['address']='office@ozlem.example';
mailSame(2,Selection::detect($pdo,$incoming,$mailbox,[])['id'],'Company email detection');
$incoming['from']['emailAddress']['address']='new@mueller.example';
mailSame(1,Selection::detect($pdo,$incoming,$mailbox,[])['id'],'Unique company domain');
$pdo->exec("INSERT INTO customers(id,name,email,status) VALUES(4,'Andere Firma','other@mueller.example','active')");
mailSame(null,Selection::detect($pdo,$incoming,$mailbox,[]),'Shared domain not auto-selected');
$incoming['from']['emailAddress']['address']='unknown@gmail.com';mailSame(null,Selection::detect($pdo,$incoming,$mailbox,[]),'Public mailbox domain not guessed');
$incoming['from']['emailAddress']['address']='old@archive.example';mailSame(null,Selection::detect($pdo,$incoming,$mailbox,[]),'Archived company not preselected');
$outgoing=['from'=>['emailAddress'=>['address'=>'me@wenzel.example']],'toRecipients'=>[['emailAddress'=>['address'=>'office@ozlem.example']]]];
mailSame(2,Selection::detect($pdo,$outgoing,$mailbox,[])['id'],'Outgoing mail uses recipient');
$outgoing['ccRecipients']=[['emailAddress'=>['address'=>'office@mueller.example']]];
mailSame(null,Selection::detect($pdo,$outgoing,$mailbox,[]),'Multiple recipient companies require manual selection');
mailSame(1,Selection::search($pdo,'customer','K-100 Graz')['items'][0]['id'],'Multi-term number and city search');
mailSame([],Selection::search($pdo,'customer','Archivfirma')['items'],'Archived company excluded from live search');
mailSame([],Selection::search($pdo,'customer','M')['items'],'Short query bounded');
mailSame(2,Selection::search($pdo,'customer','Özlem')['items'][0]['id'],'Unicode search');
$insert=$pdo->prepare('INSERT INTO leads(id,customer_id,responsible_user_id,created_by,lead_type_code,status_code,subject,created_at,updated_at) VALUES(:id,1,8,7,"phone","open",:subject,NOW(),NOW())');
for($i=100;$i<125;$i++){$insert->execute([':id'=>$i,':subject'=>'Rückfrage '.$i]);}
$pdo->exec("UPDATE leads SET customer_id=2 WHERE id=32");
$pdo->exec("UPDATE leads SET deleted_at='2026-09-09' WHERE id=124");
$first=Selection::search($pdo,'lead','',1);$second=Selection::search($pdo,'lead','',1,2);
mailSame(20,count($first['items']),'Leads paged');mailSame(true,$first['more'],'Additional leads announced');mailSame(5,count($second['items']),'Second page available beyond initial list');
mailSame([],array_intersect(array_column($first['items'],'id'),array_column($second['items'],'id')),'Stable pages');
mailSame([31],array_column(Selection::search($pdo,'lead','Größe',1)['items'],'id'),'Lead subject search within company');
mailSame([32],array_column(Selection::search($pdo,'lead','',2)['items'],'id'),'Lead list strictly belongs to selected company');
mailThrows(fn()=>Selection::validateTarget($pdo,'lead',32,1),'Lead des');
mailThrows(fn()=>Selection::validateTarget($pdo,'lead',124,1),'Lead des');
mailThrows(fn()=>Assignment::assign(['pdo'=>$pdo],'unused','lead',32,'mail',1),'Lead des');
Selection::validateTarget($pdo,'lead',31,1);Selection::validateTarget($pdo,'customer',1,1);
$incoming['from']['emailAddress']['address']='joerg@mueller.example';
$data=Selection::initial($pdo,$incoming,$mailbox,[],'lead',0,0);
mailSame(1,$data['selectedCustomer']['id'],'Automatic company prefill');mailSame(0,$data['selectedTargetId'],'Lead is not silently selected');
mailSame(2,Selection::initial($pdo,$incoming,$mailbox,[],'lead',0,2)['selectedCustomer']['id'],'Manual company takes precedence over sender');
mailSame(100,Selection::initial($pdo,$incoming,$mailbox,[],'lead',100,1)['selectedTargetId'],'Explicit old lead resolved outside first page');
$queryCount=count($pdo->queries);
$html=(new ViewRenderer())->render('mail/assign',$data+['content'=>'mail','target'=>'lead','message'=>$incoming,'messageId'=>'message-1','context'=>['selection'=>['connection_id'=>7,'mailbox_id'=>13,'folder_id'=>'folder-1']],'backUrl'=>'/mail']);
mailSame($queryCount,count($pdo->queries),'Assignment view receives prepared data');
foreach(['id="assignCompanySearch"','name="customer_id" value="1"','id="assignLeadId"','id="assignContactId" name="customer_contact_id"','value="41" selected>Müller, Jörg','wemail-assignment.js','Grüße &lt;script&gt;evil&lt;/script&gt;','name="connection_id" value="7"','name="mailbox_id" value="13"','name="folder_id" value="folder-1"'] as $needle){mailCheck(str_contains($html,$needle),'Assignment form retains '.$needle);}
$customerData=Selection::initial($pdo,$incoming,$mailbox,[],'customer',1,1);
$customerHtml=(new ViewRenderer())->render('mail/assign',$customerData+['content'=>'attachments','target'=>'customer','message'=>$incoming,'messageId'=>'message-1','context'=>['selection'=>['connection_id'=>7,'mailbox_id'=>13,'folder_id'=>'folder-1']],'backUrl'=>'/mail']);
$dom=new DOMDocument();@$dom->loadHTML($customerHtml);$xpath=new DOMXPath($dom);
mailSame(1,$xpath->query('//input[@id="assignCustomerTarget" and @name="target_id" and @value="1"]')->length,'Customer attachment target remains valid HTML');
mailSame(0,$xpath->query('//select[@name="customer_contact_id"]')->length,'Company document assignment does not change a lead contact');
$connectionId=mailConnection($pdo);
$context=['pdo'=>$pdo,'user_id'=>7,'selection'=>['connection_id'=>$connectionId,'mailbox'=>['mailbox_type'=>'shared','mailbox_address'=>'shared@wenzel.example']]];
$graph=new \MailGraphAdapter();$graph->responses=[['body'=>json_encode($incoming)]];
$page=\App\Services\GraphClient::usingTransport($graph,fn()=>Assignment::pageData($context,'message-with-context','lead'));
mailSame(1,$page['selectedCustomer']['id'],'Message loaded by page service supplies automatic company');
mailCheck(str_contains(rawurldecode($graph->requests[0]['url']),'from,toRecipients,ccRecipients'),'Graph query includes sender and recipients');
mailCheck(str_contains(rawurldecode($graph->requests[0]['url']),'shared@wenzel.example'),'Selected shared mailbox retained');
foreach(['anonymous'=>401,'denied'=>403] as $mode=>$status){
    $process=proc_open([PHP_BINARY,__DIR__.'/support/user_access_worker.php','App\\Http\\Controller\\WeMailAssignmentLookupController','search',$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    mailSame(0,proc_close($process),'Lookup access worker '.$error);
    $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);mailSame($status,$result['status'],'Lookup requires authentication/edit permission');mailSame(0,$result['queries'],'Denied lookup cannot read customer data');
}
echo "wemail assignment selection tests passed\n";
