<?php
declare(strict_types=1);
$scenario=$argv[1] ?? 'open';
function current_user_id(): int { return 2; }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
ob_start(); $argv[1]='/system/offers/price-requests/show'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
require __DIR__.'/price_request_conversation_fixture.php';
$pdo=conversationFixture();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$service=new App\Services\PriceRequestConversationService();
$service->add($pdo,18,2,"Ist die Abholung am Freitag fix?\nBitte auch die Ladezeit bestätigen.");
$service->add($pdo,18,1,"Ja, Freitag von 08:00 bis 12:00 Uhr.\nBitte bei Tor 2 anmelden.");
$service->add($pdo,18,2,str_repeat('LangeReferenz',35));
if ($scenario==='closed') $service->changeStatus($pdo,18,1,(int)$service->state($pdo,18,1)['last_message_id'],'complete');
page_start('Preisanfrage Tagespreis');
// Exercise the same automatic editor initialization as the production footer.
echo '<form id="editor-control"><textarea class="uk-textarea" name="control">Kontrollfeld</textarea></form>';
$conversationHtml = (new App\Views\ViewRenderer())->render('offers/price-request-conversation',[
    'requestId'=>18,'messages'=>$service->messages($pdo,18),'flash'=>[],
    'currentUserId'=>2,'canWrite'=>true,'loadError'=>false,
    'conversationState'=>$service->state($pdo,18,2),
]);
$r = ['id'=>18, 'dispatchers'=>[], 'payload'=>[], 'status_code'=>'submitted'];
$payload = ['type'=>'ltl'];
$loadSecuringHtml = '<p>Ladungssicherung</p>';
$offerLabel = 'noch keinem Angebot zugeordnet';
echo (new App\Views\ViewRenderer())->render('offers/price-request-detail-panels', compact('r', 'payload', 'loadSecuringHtml', 'offerLabel', 'conversationHtml'));
foreach (['vendor/editorjs/editorjs.umd.js', 'vendor/editorjs/header.umd.js', 'vendor/editorjs/list.umd.js', 'assets/admin/editorjs-init.js'] as $asset) {
    echo '<script src="/'.$asset.'"></script>';
}
page_end();
