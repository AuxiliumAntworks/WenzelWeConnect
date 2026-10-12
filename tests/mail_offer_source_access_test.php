<?php
declare(strict_types=1);
namespace App\Services {
    final class M365SelectionService {public static array $result=[];public static function selection(\PDO $p,int $a,int $c,int $m,string $f): array{return self::$result;}}
    final class M365ConnectionTokenService {public static int $calls=0;public static function accessToken(\PDO $p,int $a,int $c): string{self::$calls++;return 'synthetic-token';}}
    final class M365MailboxService {public static function messageUrl(array $box,string $id): string{return '/synthetic/messages/'.rawurlencode($id);}}
    final class GraphClient {public static array $message=[];public static function request(string $method,string $url,string $access): array{return self::$message;}}
}
namespace {
    require __DIR__.'/support/mail_communication_bootstrap.php';require __DIR__.'/support/mail_offer_fixture.php';
    use App\Services\{MailOfferSourceService as Source,M365SelectionService,M365ConnectionTokenService,GraphClient,MailOfferSessionService,MailOfferPricePrefillService,MailOfferAiService};
    $pdo=new MailTestPdo();$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
    $pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER,email TEXT,status TEXT)');
    $pdo->exec("INSERT INTO customers VALUES(1,'Fixture','fixture@example.invalid','active')");
    $pdo->exec("INSERT INTO customer_contacts VALUES(2,1,'fixture@example.invalid','active')");
    $input=['message_id'=>'chosen/id','connection_id'=>1,'mailbox_id'=>2,'folder_id'=>'inbox'];
    M365SelectionService::$result=['connection_id'=>99,'mailbox_id'=>3,'mailbox'=>['id'=>3],'folder_id'=>'inbox'];
    mailThrows(fn()=>Source::load($pdo,1,$input),'nicht mehr zugänglich');mailSame(0,M365ConnectionTokenService::$calls,'Fallback mailbox must not get token');
    M365SelectionService::$result=['connection_id'=>1,'mailbox_id'=>2,'mailbox'=>['id'=>2],'folder_id'=>'inbox'];
    GraphClient::$message=['subject'=>'Synthetic','from'=>['emailAddress'=>['name'=>'Fixture','address'=>'fixture@example.invalid']], 'body'=>['contentType'=>'html','content'=>'<p>Bitte Transport von Wien nach Graz.</p>'],'hasAttachments'=>true];
    $mail=Source::load($pdo,1,$input);
    mailSame('chosen/id',$mail['message_id'],'Selected message identity');mailSame(1,$mail['match']['customer_id'],'Customer source');
    mailCheck(!str_contains($mail['text'],'<p>')&&$mail['has_attachments'],'Text and attachment notice');
    GraphClient::$message['body']['content']='';mailThrows(fn()=>Source::load($pdo,1,$input),'keinen lesbaren Text');
    GraphClient::$message['body']['content']=str_repeat('x',20001);mailThrows(fn()=>Source::load($pdo,1,$input),'20.000');
    $fixture=mailOfferFixture();$session=[];$token=MailOfferSessionService::start($session,1,$fixture['mail']);
    $fixture['analysis']=MailOfferAiService::validate($fixture['analysis'],$fixture['mail']['text'],[['id'=>7]],['EUR'=>'Europalette']);
    $fixture['offer_id']=77;$session['mail_offer_reviews'][$token]=$fixture;
    $pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_id INTEGER,customer_contact_id INTEGER,created_by INTEGER,offer_number TEXT)');
    $pdo->exec("INSERT INTO offers VALUES(77,10,20,1,'WEL26-00642')");
    $prefill=MailOfferPricePrefillService::load($pdo,$session,['mail_offer_token'=>$token,'mail_type'=>'ltl'],1);
    mailCheck(str_starts_with($prefill['note'], "Zu Angebotsentwurf WEL26-00642\n"), 'Official number in prefilled note');
    mailSame(10,$prefill['customer_id'],'Use actually saved customer, not stale mail match');mailSame(20,$prefill['contact_id'],'Use saved contact');
    mailSame('Wien',$prefill['ltl'][0]['sender_stops'][0]['city'],'Pre-filled pickup');mailSame('',$prefill['ltl'][0]['positions'][0]['price'],'Never set price');
    $post=['mail_offer_prefilled'=>'1','spot_request_type'=>'ltl','spot_request_ltl_relations'=>$prefill['ltl']];
    MailOfferPricePrefillService::validatePost($post);
    $post['spot_request_ltl_relations'][0]['sender_stops'][0]['country']='';
    mailThrows(fn()=>MailOfferPricePrefillService::validatePost($post),'fehlende Abhol- und Lieferländer');
    $post['mail_offer_prefilled']='0';MailOfferPricePrefillService::validatePost($post);
    $incomplete=$fixture;$incomplete['analysis']['relations'][0]['sender']['country']='';
    mailSame([],\App\Services\MailOfferDataService::spotRows($incomplete,['EUR'=>'Europalette']),'Incomplete country must not trigger legacy AT default');
    mailCheck(str_contains(\App\Services\MailOfferDataService::note($incomplete),'Wien'),'Incomplete route retained in source notes');
    mailSame('',''.\App\Services\MailOfferDataService::relations($incomplete,'ltl')[0]['sender_stops'][0]['country'],'Quick request retains missing country');
    mailThrows(fn()=>MailOfferPricePrefillService::load($pdo,$session,['mail_offer_token'=>$token],2),'Arbeitskontext');
    $pdo->exec('UPDATE offers SET created_by=2');mailThrows(fn()=>MailOfferPricePrefillService::load($pdo,$session,['mail_offer_token'=>$token],1),'nicht verfügbar');
    echo "Mail offer source: exact selected mailbox/message, no fallback-token access, text extraction, size bounds and owner-bound price prefill passed.\n";
}
