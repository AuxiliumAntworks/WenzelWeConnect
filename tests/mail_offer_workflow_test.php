<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';require __DIR__.'/support/mail_offer_fixture.php';
use App\Services\{MailOfferSessionService as Sessions,MailOfferSourceService as Source,MailOfferDraftService};
$session=[];$fixture=mailOfferFixture();$token=Sessions::start($session,1,$fixture['mail']);
mailSame(48,strlen($token),'Opaque token');mailSame($fixture['mail'],Sessions::get($session,$token,1)['mail'],'Source preserved');
mailThrows(fn()=>Sessions::get($session,$token,2),'Arbeitskontext');
$other=$session;$other['tenant_workspace']=['tenant'=>2];mailThrows(fn()=>Sessions::get($other,$token,1),'Arbeitskontext');
$expired=$session;$expired['mail_offer_reviews'][$token]['expires']=time()-1;mailThrows(fn()=>Sessions::get($expired,$token,1),'abgelaufen');
$catalog=mailOfferTemplates();$input=['block_template_id'=>'17','reviewed'=>'1'];
mailCheck(Sessions::confirm($fixture,$input,$catalog)['prepared'],'Confirmed review');
mailThrows(fn()=>Sessions::confirm($fixture,array_replace($input,['block_template_id'=>'19']),$catalog),'Angebotsvorlage');
mailThrows(fn()=>Sessions::confirm($fixture,array_replace($input,['block_template_id'=>'18']),$catalog),'deckt nicht alle');
$confirmed=Sessions::confirm($fixture,$input,$catalog);
mailSame(17,$confirmed['block_template_id'],'Required complete template');
mailSame('fixture-17',$confirmed['template_fingerprint'],'Confirmed template revision');

$unclear=$fixture;$unclear['analysis']['services']=[];$unclear['analysis']['questions']=['Welche Leistung?'];
mailThrows(fn()=>Sessions::confirm($unclear,$input,$catalog),'Rückfragen');
mailThrows(fn()=>Sessions::confirm($fixture,array_replace($input,['block_template_id'=>'999']),$catalog),'Angebotsvorlage');
mailThrows(fn()=>Sessions::confirm($fixture,array_replace($input,['block_template_id'=>'']),$catalog),'Angebotsvorlage');
mailThrows(fn()=>Sessions::confirm($fixture,array_replace($input,['reviewed'=>'']),$catalog),'prüfen');
mailThrows(fn()=>Sessions::confirm($fixture,$input+['clarification'=>'Changed'],$catalog),'geändert');
$resolved=Sessions::confirm($unclear,$input+['clarification'=>'Einmaliger Transport','resolved'=>'1'],$catalog);
mailSame('Einmaliger Transport',$resolved['clarification'],'Manual resolution preserved');
for($i=0;$i<12;$i++)Sessions::start($session,1,$fixture['mail']);mailSame(8,count($session['mail_offer_reviews']),'Bounded session memory');
$pdo=new MailTestPdo();$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
$pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER,email TEXT,email_secondary TEXT,status TEXT)');
$pdo->exec("INSERT INTO customers VALUES(1,'Alpha','office@alpha.test','active'),(2,'Beta','office@beta.test','active')");
$pdo->exec("INSERT INTO customer_contacts VALUES(1,1,'person@alpha.test','second@alpha.test','active')");
mailSame(1,Source::match($pdo,'person@alpha.test')['contact_id'],'Exact contact');
mailSame(1,Source::match($pdo,'SECOND@alpha.test')['contact_id'],'Secondary exact contact');
mailSame(0,Source::match($pdo,'other@alpha.test')['customer_id'],'Domain alone must not assign');
$pdo->exec("INSERT INTO customer_contacts VALUES(2,2,'person@alpha.test','','active')");mailSame(0,Source::match($pdo,'person@alpha.test')['customer_id'],'Ambiguous customer');
$pdo->exec("UPDATE customer_contacts SET customer_id=1 WHERE id=2");$m=Source::match($pdo,'person@alpha.test');mailSame(1,$m['customer_id'],'Same customer match');mailSame(0,$m['contact_id'],'Ambiguous contact');
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
mailThrows(fn()=>(new MailOfferDraftService())->create($pdo,$fixture,[],1),'Mandantenbetrieb');
$_ENV['TENANT_OFFER_READS']='0';
mailThrows(fn()=>(new MailOfferDraftService())->create($pdo,$fixture,['booking_fallback_present'=>'1'],1),'Angebotsschema');
mailCheck(!$pdo->inTransaction(),'Schema preflight must precede transaction');
$router=require __DIR__.'/../app/Http/routes.php';$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach(['GET','POST'] as $method)foreach(['/mail/offer'=>'review','/system/offers/from-mail/create'=>'create'] as $url=>$action){
    mailSame('offers.edit',$routes[$method][$url]['access'],'Explicit route permission');
    mailSame([App\Http\Controller\MailOfferController::class,$action],$routes[$method][$url]['handler'],'Named controller');
}
echo "Mail offer workflow: session isolation/expiry/cap, manual clarification, tampering, exact/ambiguous senders, tenant boundary and routes passed.\n";
