<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static function user(): array { return []; } }
}
namespace {
    require __DIR__.'/support/price_request_conversation_mail_fake.php';
    require __DIR__.'/../app/bootstrap.php';
    require __DIR__.'/support/price_request_conversation_fixture.php';

    use App\Services\MailDeliveryService;
    use App\Services\PriceRequestConversationNotificationService;
    use App\Services\PriceRequestConversationService;

    function notificationAssert(bool $ok, string $message): void {
        if (!$ok) throw new RuntimeException($message);
    }
    $pdo=conversationFixture();
    $_SERVER['HTTP_HOST']='weconnect.example.test';
    $_SERVER['HTTPS']='on';
    $service=new PriceRequestConversationNotificationService();
    $privateText='VERTRAULICH: Abholung um 08:00, Sonderpreis 123,45 <script>geheim</script>';
    (new PriceRequestConversationService())->add($pdo,18,2,$privateText);
    notificationAssert($service->notify($pdo,18,2),'Question notification succeeds');
    notificationAssert(array_column(MailDeliveryService::$sent,'to')===['office@example.test'],'Dispatcher notifies only request creator');
    $mail=MailDeliveryService::$sent[0];
    notificationAssert($mail['fromEmail']==='dispatch@example.test' && $mail['m365Sender']['mailbox_address']==='dispatch@example.test','Use author mailbox as actual sender, not only Reply-To');
    notificationAssert(str_contains($mail['body'],'https://weconnect.example.test/system/offers/price-requests/show?id=18#rueckfragen'),'Direct authenticated conversation link');
    notificationAssert(str_contains($mail['body'],'Bitte antworten Sie nicht auf diese E-Mail'),'Reply in application instruction');
    notificationAssert(!str_contains(json_encode($mail),'VERTRAULICH') && !str_contains(json_encode($mail),'123,45'),'No excerpt, full text or prices in mail');
    notificationAssert($mail['cc']==='' && $mail['bcc']==='' && $mail['html'],'No extra recipients');

    $pdo->exec("INSERT INTO users VALUES (3,'Zweiter Disponent','second@example.test'),(4,'Andere Anfrage','other@example.test'),(5,'Doppelte Mail','DISPATCH@example.test')");
    $pdo->exec('INSERT INTO spot_price_request_dispatchers VALUES (18,1),(18,3),(18,5),(19,4)');
    MailDeliveryService::$sent=[];
    notificationAssert($service->notify($pdo,18,1),'Creator response succeeds');
    notificationAssert(array_column(MailDeliveryService::$sent,'to')===['dispatch@example.test','second@example.test'],'Only assigned dispatchers, no self or duplicate mail');
    notificationAssert(MailDeliveryService::$sent[0]['fromEmail']==='office@example.test' && MailDeliveryService::$sent[0]['m365Sender']['id']===1,'Creator response uses creator sender context');
    foreach ([false,true] as $throw) {
        MailDeliveryService::$sent=[];
        MailDeliveryService::$fail=['dispatch@example.test'];
        MailDeliveryService::$throw=$throw;
        notificationAssert(!$service->notify($pdo,18,1),'Transport error reported');
        notificationAssert(count(MailDeliveryService::$sent)===2,'Other recipients still notified after failure');
    }
    MailDeliveryService::$fail=[];
    $pdo->exec("UPDATE users SET email='' WHERE id=2");
    notificationAssert(!$service->notify($pdo,18,1),'Invalid recipient address reported');
    $pdo->exec('DELETE FROM spot_price_request_dispatchers WHERE request_id=18');
    notificationAssert(!$service->notify($pdo,18,1),'No recipient reported');
    $pdo->exec('UPDATE spot_price_requests SET created_by=NULL WHERE id=18');
    notificationAssert(!$service->notify($pdo,18,2),'Missing creator reported');
    notificationAssert(!$service->notify($pdo,999,2),'Missing request reported');
    $thirdPdo=conversationFixture();
    $thirdPdo->exec("INSERT INTO users VALUES (3,'Dritter Kollege','third@example.test'),(4,'Fremde Anfrage','other@example.test'),(5,'Vierter Kollege','fourth@example.test')");
    $messages=new PriceRequestConversationService();
    $messages->add($thirdPdo,18,2,'Frage');
    $messages->add($thirdPdo,18,1,'Antwort');
    $messages->add($thirdPdo,19,4,'Fremder Gesprächsverlauf');
    $messages->add($thirdPdo,18,3,'Dritter mischt sich ein');
    MailDeliveryService::$sent=[];
    notificationAssert($service->notify($thirdPdo,18,3),'Third participant notification succeeds');
    notificationAssert(array_column(MailDeliveryService::$sent,'to')===['office@example.test','dispatch@example.test'],'Third notifies all previous participants, not other requests');
    $messages->add($thirdPdo,18,1,'Antwort an alle');
    MailDeliveryService::$sent=[];
    notificationAssert($service->notify($thirdPdo,18,1),'Reply notifies unassigned third participant too');
    notificationAssert(array_column(MailDeliveryService::$sent,'to')===['dispatch@example.test','third@example.test'],'Third stays in recipient circle');
    $thirdPdo->exec('DELETE FROM spot_price_request_dispatchers WHERE request_id=18');
    $messages->add($thirdPdo,18,5,'Vierter Beitrag');
    MailDeliveryService::$sent=[];
    notificationAssert($service->notify($thirdPdo,18,5),'Fourth participant notification');
    notificationAssert(array_column(MailDeliveryService::$sent,'to')===['office@example.test','dispatch@example.test','third@example.test'],'All previous authors remain notified after assignment changes');
    notificationAssert(!str_contains(json_encode(MailDeliveryService::$sent),'Vierter Beitrag'),'Message content still excluded');
    MailDeliveryService::$sent=[];
    notificationAssert(!$service->notifyCompleted($thirdPdo,18,5),'No completion notice for open conversation');
    notificationAssert(MailDeliveryService::$sent===[],'Unpersisted completion sends no mail');
    $messages->changeStatus($thirdPdo,18,5,(int)$messages->state($thirdPdo,18,5)['last_message_id'],'complete');
    notificationAssert(!$service->notifyCompleted($thirdPdo,18,1),'Only actual completing actor is used as sender');
    notificationAssert($service->notifyCompleted($thirdPdo,18,5),'Completing last author notifies all other participants');
    notificationAssert(array_column(MailDeliveryService::$sent,'to')===['office@example.test','dispatch@example.test','third@example.test'],'Completion reaches all others including third participant');
    foreach (MailDeliveryService::$sent as $mail) {
        notificationAssert(str_contains($mail['subject'],'Rückfragen beantwortet und abgeschlossen'),'Distinct completion subject');
        notificationAssert(str_contains($mail['body'],'als beantwortet bestätigt und abgeschlossen'),'Completion mail makes final status clear');
        notificationAssert(str_contains($mail['body'],'show?id=18#rueckfragen'),'Completion conversation link');
        notificationAssert(!str_contains($mail['body'],'Vierter Beitrag') && !str_contains($mail['body'],'neue Rückfrage oder Antwort'),'No message text or misleading new-message wording');
    }
    echo "Conversation notification: recipients, privacy, links, deduplication and delivery failures passed.\n";
}
