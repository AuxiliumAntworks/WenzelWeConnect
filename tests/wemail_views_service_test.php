<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\WeMailInboxService;
use App\Services\WeMailListingService;
use App\Services\WeMailLeadCreationService;
use App\Services\LeadMailMessageService;
use App\Views\ViewRenderer;
function page_start(string $title,string $subtitle=''): void { echo '<main><h1>'.e($title).'</h1>'; }
function page_end(): void { echo '</main>'; }
$pdo=packageFixture();
$message=['id'=>'one','internetMessageId'=>'<stable@example.test>','subject'=>'Grüße <script>evil</script>','from'=>['emailAddress'=>['name'=>'Müller','address'=>'sender@example.test']],'receivedDateTime'=>'2026-09-08T10:00:00Z','body'=>['contentType'=>'text','content'=>'Rückfrage Größe']];
$pagination=['page'=>1,'per_page'=>25,'offset'=>0,'allowed'=>[25],'total'=>null,'pages'=>null];
$selection=['connection_id'=>0,'mailbox_id'=>0,'folder_id'=>'inbox','mailbox'=>null,'connections'=>[]];
set_error_handler(static function(int $severity,string $message,string $file,int $line): never { throw new ErrorException($message,0,$severity,$file,$line); });
try {
 $listing=WeMailListingService::pageData($pdo,8,$selection,'',false,$pagination,true,false,false);
 mailSame(false,$listing['connected'],'Missing mailbox returns page error without network');
 $data=WeMailInboxService::surfaceData($pdo,8,[],$selection,[],[$message],[],0,0,'inbox','Posteingang',null,'',false,'',$pagination,false);
 $queryCount=count($pdo->queries);
 $html=(new ViewRenderer())->render('mail/inbox',$data);
 mailSame($queryCount,count($pdo->queries),'Inbox view performs no database queries');
 mailCheck(str_contains($html,'Grüße &lt;script&gt;evil&lt;/script&gt;'),'Subject escaped with umlauts preserved');
 mailCheck(str_contains($html,'wemail-reader__text'),'Reader remains present');
 $defaults=App\Services\WeMailComposeService::defaults($message,['mailbox_address'=>'me@example.test'],['email'=>'me@example.test'],'reply');
 mailSame(['sender@example.test'],$defaults['toDefault'],'Reply prefills sender');
 $quote=App\Views\WeMailComposeRenderer::quote($message,'reply',$defaults['subjectOriginal']);
 mailCheck(str_contains($quote,'Rückfrage Größe'),'Quote retains original text');
 // Existing source is resolved before any repeated import or remote call.
 $source=LeadMailMessageService::sourceReference(8,$message);
 $pdo->prepare('UPDATE leads SET source="outlook_mail",source_reference=:source WHERE id=31')->execute([':source'=>$source]);
 $result=WeMailLeadCreationService::create($pdo,8,['customer_id'=>1,'subject'=>'Grüße'], $message,'one',['mailbox_address'=>'me@example.test'],['name'=>'Müller','email'=>'sender@example.test'],$source,0,0,'inbox','Text','2026-09-08 12:00:00');
 mailSame(31,$result['leadId'],'Repeated create resolves existing lead');
 mailSame(2,(int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn(),'Repeated create does not add lead');
} finally { restore_error_handler(); }
echo "wemail views service test passed\n";
