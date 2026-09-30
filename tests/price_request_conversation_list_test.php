<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/price_request_conversation_fixture.php';

use App\Services\PriceRequestConversationService;
use App\Views\ViewRenderer;
function listQuestionAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$pdo=conversationFixture();
$service=new PriceRequestConversationService();
$original=$pdo->query('SELECT * FROM spot_price_requests')->fetchAll();
listQuestionAssert($service->unansweredRequestIds($pdo,[])===[], 'Empty list');
listQuestionAssert($service->state($pdo,18,1)['status']==='empty','No conversation to complete');
listQuestionAssert($service->statusesForRequests($pdo,[])===[], 'Empty status selection');
listQuestionAssert($service->statusesForRequests($pdo,[18,19,18,0,-1,999])===[18=>'empty',19=>'empty'], 'Only existing selected requests, no messages means empty');
$service->add($pdo,18,2,'Frage');
$service->add($pdo,19,1,'Frage vom Innendienst');
listQuestionAssert($service->unansweredRequestIds($pdo,[18,18,0,-1,999])===[18], 'Only selected existing requests');
foreach ([1,2,1,2] as $author) {
    $service->add($pdo,18,$author,'Austausch');
    listQuestionAssert($service->unansweredRequestIds($pdo,[18,19])===[18,19], 'Back and forth stays open');
    listQuestionAssert($service->state($pdo,18,$author)['can_complete'], 'Last author may explicitly complete too');
}
$pdo->exec("INSERT INTO users VALUES (3,'Übernehmender Kollege','third@example.test')");
$state=$service->state($pdo,18,3);
listQuestionAssert($state['can_complete'],'Unassigned third colleague may receive and complete');
$last=(int)$state['last_message_id'];
foreach ([[18,999,$last,'complete'],[19,3,$last,'complete'],[18,3,$last,'invalid']] as $args) {
    try { $service->changeStatus($pdo,...$args); throw new Exception('Unauthorized/invalid status accepted'); }
    catch (DomainException|InvalidArgumentException|RuntimeException) {}
}
$service->changeStatus($pdo,18,3,$last,'complete');
$state=$service->state($pdo,18,1);
listQuestionAssert($state['status']==='completed' && $state['completed_by_name']==='Übernehmender Kollege','Completion persists who/when');
listQuestionAssert($service->unansweredRequestIds($pdo,[18,19])===[19], 'Explicit completion clears only its own marker');
listQuestionAssert($service->statusesForRequests($pdo,[18,19])===[18=>'completed',19=>'open'], 'Overview distinguishes completed and open conversations');
$service->add($pdo,18,2,'Danke');
$service->add($pdo,18,3,'Gerne');
listQuestionAssert($service->state($pdo,18,1)['status']==='completed','Later replies never automatically reopen');
$last=(int)$service->state($pdo,18,1)['last_message_id'];
$service->changeStatus($pdo,18,1,$last,'reopen');
listQuestionAssert($service->unansweredRequestIds($pdo,[18,19])===[18,19],'Explicit reopening restores marker');
listQuestionAssert($service->statusesForRequests($pdo,[18,19])===[18=>'open',19=>'open'], 'Reopening updates overview status');
$service->add($pdo,18,2,'Neue Information');
try { $service->changeStatus($pdo,18,1,$last,'complete'); throw new Exception('Stale screen accepted'); }
catch (RuntimeException $e) { listQuestionAssert(str_contains($e->getMessage(),'geändert'),'Stale message error'); }
$pdo->exec('UPDATE spot_price_requests SET created_by=NULL WHERE id=18');
$state=$service->state($pdo,18,3);
listQuestionAssert($state['can_complete'],'Completion works independently of original request creator');
$service->changeStatus($pdo,18,3,(int)$state['last_message_id'],'complete');
$pdo->exec("UPDATE users SET name='Neuer Name' WHERE id=3");
listQuestionAssert($service->state($pdo,18,1)['completed_by_name']==='Übernehmender Kollege','Completion author snapshot preserved');
$pdo->exec('UPDATE spot_price_requests SET created_by=1 WHERE id=18');
listQuestionAssert($pdo->query('SELECT * FROM spot_price_requests')->fetchAll()===$original,'Prices/status unchanged');
$view=new ViewRenderer();
$html=$view->render('offers/price-request-conversation-badge',['r'=>['id'=>18,'conversation_status'=>'open']]);
listQuestionAssert(str_contains($html,'Offene Rückfrage') && str_contains($html,'show?id=18#rueckfragen'),'Marker link');
listQuestionAssert(!str_contains($view->render('offers/price-request-conversation-badge',['r'=>['id'=>18]]),'Offene Rückfrage'),'No false marker');
foreach (['completed'=>'Rückfragen abgeschlossen','empty'=>'Keine Rückfragen'] as $status=>$label) {
    $html=$view->render('offers/price-request-conversation-badge',['r'=>['id'=>18,'conversation_status'=>$status]]);
    listQuestionAssert(str_contains($html,$label) && str_contains($html,'show?id=18#rueckfragen'), 'Visible status with conversation link: '.$status);
}
listQuestionAssert(!str_contains($view->render('offers/price-request-conversation-badge',['r'=>['id'=>18]]),'<a '),'Unknown status must not be presented as empty or completed');
foreach ($service->statusesForRequests($pdo,[18,19]) as $id=>$status) {
    listQuestionAssert($status===$service->state($pdo,$id,1)['status'],'Overview and detail agree');
}
$pdo->exec('DELETE FROM spot_price_requests WHERE id=18');
listQuestionAssert((int)$pdo->query('SELECT COUNT(*) FROM spot_price_request_conversation_completion')->fetchColumn()===0,'Cascade completion');
$pdo->exec('DROP TABLE spot_price_request_conversation_completion');
try { $service->unansweredRequestIds($pdo,[19]); throw new Exception('Missing status table hidden'); } catch (PDOException) {}
echo "Conversation manual completion: open exchange, recipient/third user, stale requests, persistence, reopening and overview passed.\n";
