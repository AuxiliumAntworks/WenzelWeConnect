<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/price_request_conversation_fixture.php';

use App\Services\PriceRequestConversationService;
use App\Views\ViewRenderer;

function conversationAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$pdo = conversationFixture();
$service = new PriceRequestConversationService();
$original = $pdo->query('SELECT * FROM spot_price_requests')->fetchAll();
conversationAssert($service->messages($pdo, 18) === [], 'New conversation must be empty');
$service->add($pdo, 18, 2, "  Ist die Abholung fix?\r\nBitte bestätigen.  ");
$service->add($pdo, 18, 1, 'Ja, ab 08:00 Uhr.');
$service->add($pdo, 19, 1, 'Andere Anfrage');
$rows = $service->messages($pdo, 18);
conversationAssert($service->state($pdo,18,2)['status'] === 'open', 'Reply does not close the conversation');
conversationAssert(array_column($rows, 'user_id') === [2,1], 'Both authors retained in chronological order');
conversationAssert($rows[0]['message_text'] === "Ist die Abholung fix?\nBitte bestätigen.", 'Line breaks preserved and trimmed');
conversationAssert(count($service->messages($pdo, 19)) === 1, 'Conversations must stay isolated');
conversationAssert($pdo->query('SELECT * FROM spot_price_requests')->fetchAll() === $original, 'Prices and request status unchanged');
foreach (['', " \n\t ", str_repeat('ä', 5001), "\xFF"] as $text) {
    try { $service->add($pdo,18,1,$text); throw new LogicException('Invalid message accepted'); }
    catch (InvalidArgumentException) {}
}
foreach ([[999,1],[18,999],[0,1],[18,0]] as [$request,$user]) {
    try { $service->add($pdo,$request,$user,'Text'); throw new LogicException('Invalid author/request accepted'); }
    catch (RuntimeException $e) { conversationAssert(!$e instanceof LogicException, 'Invalid author/request accepted'); }
}
$service->add($pdo,18,1,str_repeat('ä',5000));
conversationAssert(count($service->messages($pdo,18)) === 3, 'Boundary length accepted without invalid inserts');
$pdo->exec("UPDATE users SET name='Neuer Name' WHERE id=2");
conversationAssert($service->messages($pdo,18)[0]['author_name'] === 'Disposition Test', 'Historical author retained');
$pdo->exec('DELETE FROM users WHERE id=2');
conversationAssert(count($service->messages($pdo,18)) === 3, 'Deleting a user must not remove conversation');
$view = new ViewRenderer();
$data = ['requestId'=>18,'messages'=>[['user_id'=>1,'author_name'=>'<img src=x onerror=alert(1)>','message_text'=>"<script>alert(1)</script>\nZeile 2",'created_at'=>'2026-09-30 09:15:00']],
    'currentUserId'=>1,'canWrite'=>true,'loadError'=>false,'flash'=>['error'=>'<b>Fehler</b>','message'=>'</textarea><script>alert(2)</script>']];
$html=$view->render('offers/price-request-conversation',$data);
conversationAssert(!str_contains($html,'<script>') && !str_contains($html,'<img src=x') && str_contains($html,'&lt;script&gt;'), 'Message, author and draft are escaped');
conversationAssert(str_contains($html,'name="_csrf"') && str_contains($html,'name="id" value="18"'), 'Request/CSRF fields present');
conversationAssert(str_contains($html,'30.09.2026 09:15') && str_contains($html,'· Sie'), 'Date and own author shown');
$data['flash']=['saved'=>true,'warning'=>'Versand fehlgeschlagen <script>'];
$html=$view->render('offers/price-request-conversation',$data);
conversationAssert(str_contains($html,'Nachricht gespeichert.') && str_contains($html,'uk-alert-warning') && str_contains($html,'Versand fehlgeschlagen &lt;script&gt;'),'Mail failure warning is escaped and keeps saved confirmation');
$data['canWrite']=false;
conversationAssert(!str_contains($view->render('offers/price-request-conversation',$data),'<form'), 'Read-only cannot write');
$data['messages']=[]; $data['flash']=[];
conversationAssert(str_contains($view->render('offers/price-request-conversation',$data),'Noch keine Nachrichten'), 'Empty state shown');
$data['loadError']=true;
$html=$view->render('offers/price-request-conversation',$data);
conversationAssert(str_contains($html,'konnte nicht geladen') && !str_contains($html,'Noch keine Nachrichten'), 'Load failure is not an empty conversation');
$data['conversationState']=['status'=>'completed','completed_by_name'=>'Empfänger','completed_at'=>'2026-09-30 09:15:00'];
conversationAssert(!str_contains($view->render('offers/price-request-conversation',$data),'aria-label="Rückfragestatus"'), 'Load error must not show a successful status');
$data['loadError']=false;
$data['messages']=$rows;
$html=$view->render('offers/price-request-conversation',$data);
conversationAssert(str_contains($html,'aria-label="Rückfragestatus">Abgeschlossen</span>'), 'Completed summary visible to read-only users');
$data['canWrite']=true;
$data['conversationState']['can_reopen']=true;
$data['conversationState']['last_message_id']=3;
$html=$view->render('offers/price-request-conversation',$data);
conversationAssert(!str_contains($html,'w-pr-conversation__form') && !str_contains($html,'name="message"'), 'Completed conversation hides the reply form for editors');
conversationAssert(str_contains($html,'Rückfrage erneut öffnen') && str_contains($html,'Gesprächsverlauf'), 'Completed conversation retains reopening and history');
conversationAssert(!str_contains($html,'Zum Schreiben einer Nachricht ist die Berechtigung'), 'Completed conversation does not claim editors lack permission');
$data['conversationState']=['status'=>'open'];
$html=$view->render('offers/price-request-conversation',$data);
conversationAssert(str_contains($html,'aria-label="Rückfragestatus">Offen</span>'), 'Open summary visible');
conversationAssert(str_contains($html,'name="message"') && str_contains($html,'Nachricht senden'), 'Reopened conversation restores the reply form');
$pdo->exec('DELETE FROM spot_price_requests WHERE id=18');
conversationAssert($service->messages($pdo,18) === [] && count($service->messages($pdo,19)) === 1, 'Delete removes only linked conversation');
echo "Price request conversation persistence, validation, isolation, escaping and view tests passed.\n";
