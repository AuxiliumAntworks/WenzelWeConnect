<?php
declare(strict_types=1);
$scenario=$argv[1] ?? '';
ob_start(); $argv[1]='/system/offers/price-requests'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
require __DIR__.'/price_request_conversation_fixture.php';
function selected(mixed $a, mixed $b): string { return (string)$a===(string)$b?' selected':''; }
function current_user_is_superadmin(): bool { return true; }
$pdo=conversationFixture();
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$service=new App\Services\PriceRequestConversationService();
$service->add($pdo,18,2,'Offene Rückfrage');
$service->add($pdo,19,2,'Erledigte Rückfrage');
$service->add($pdo,19,1,'Antwort');
if (in_array($scenario, ['answered','reopened'], true)) {
    $service->add($pdo,18,1,'Jetzt beantwortet');
    $service->changeStatus($pdo,18,2,(int)$service->state($pdo,18,2)['last_message_id'],'complete');
}
$service->changeStatus($pdo,19,2,(int)$service->state($pdo,19,2)['last_message_id'],'complete');
if ($scenario==='reopened') $service->changeStatus($pdo,18,2,(int)$service->state($pdo,18,2)['last_message_id'],'reopen');
$pdo->exec("INSERT INTO spot_price_requests VALUES (20,'submitted','{}',1)");
$requests=[];
foreach ([18=>'Anfrage mit Rückfrage',19=>'Anfrage mit beantworteter Rückfrage',20=>'Anfrage ohne Rückfragen'] as $id=>$title) {
    $requests[]=['id'=>$id,'title'=>$title,'request_type'=>'ltl','status_code'=>'submitted','customer_name'=>'Testkunde','created_by_name'=>'Innendienst Test','data_json'=>'{}'];
}
$status=$type=$search='';
$statusOptions=App\Services\SpotPriceRequestService::statuses();
$conversationStatusLoadError=$scenario==='error';
$conversationStatuses=$conversationStatusLoadError?[]:$service->statusesForRequests($pdo,array_column($requests,'id'));
$tenant=1; $workspace='test-workspace'; $version='test';
ob_start();
require __DIR__.'/../../app/Views/workspace/shell.php';
$workspaceHtml=ob_get_clean();
$html=(new App\Views\ViewRenderer())->render('offers/price-requests',compact('requests','status','type','search','statusOptions','conversationStatuses','conversationStatusLoadError'));
$html=str_replace('</main>', $workspaceHtml.'</main>', $html);
echo str_replace('</body>', '<script src="/vendor/uikit/uikit-icons.min.js"></script></body>', $html);
