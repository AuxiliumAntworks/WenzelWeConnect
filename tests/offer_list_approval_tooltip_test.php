<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferListApprovalService;
use App\Views\OfferStatusRenderer;

function approvalTooltipAssert(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$service = new OfferListApprovalService();
$offers = [['id'=>1,'status'=>'approval_pending'],['id'=>2,'status'=>'draft'],['id'=>3,'status'=>'waiting_approval']];
approvalTooltipAssert($service->enrich($pdo,$offers) === $offers, 'Legacy schema must remain readable.');
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE offer_approvals (id INTEGER PRIMARY KEY, offer_id INTEGER, approver_contact_id INTEGER, status TEXT)');
$pdo->exec("INSERT INTO wenzel_contacts VALUES (10,'Anna & Partner'),(20,'Berta <img src=x onerror=alert(1)>'),(30,'Claus')");
$pdo->exec("INSERT INTO offer_approvals VALUES (1,1,10,'approved'),(2,1,20,'pending'),(3,1,30,'rejected'),(4,1,40,'pending'),(5,2,10,'approved'),(6,99,30,'pending')");
$enriched = $service->enrich($pdo,$offers);
approvalTooltipAssert(count($enriched[0]['approval_details']) === 4, 'Decisions missing or foreign offer leaked.');
approvalTooltipAssert(!isset($enriched[1]['approval_details']), 'Non-pending offer unnecessarily enriched.');
approvalTooltipAssert($enriched[2]['approval_details'] === [], 'Empty pending offer not represented.');
$rendered = OfferStatusRenderer::rows($enriched, []);
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">'.$rendered[0]['status_html']);
$span = $dom->getElementsByTagName('span')[0];
$plain = $span->getAttribute('title');
foreach (['Anna & Partner: Freigegeben','Berta <img src=x onerror=alert(1)>: Noch offen','Claus: Abgelehnt','Kontakt #40: Noch offen'] as $line) {
    approvalTooltipAssert(str_contains($plain,$line), 'Missing decision: '.$line);
}
approvalTooltipAssert($span->getAttribute('tabindex') === '0', 'Tooltip not keyboard reachable.');
$config = json_decode($span->getAttribute('uk-tooltip'),true,512,JSON_THROW_ON_ERROR);
approvalTooltipAssert(str_contains($config['title'],'<br>') && !str_contains($config['title'],'<img'), 'Tooltip line breaks or safe HTML missing.');
approvalTooltipAssert(!str_contains($rendered[1]['status_html'],'uk-tooltip'), 'Draft status changed.');
approvalTooltipAssert(str_contains($rendered[2]['status_html'],'Keine Freigebenden hinterlegt.'), 'Missing empty-state explanation.');
approvalTooltipAssert($service->enrich($pdo,[]) === [], 'Empty list changed.');
echo "offer_list_approval_tooltip_test: OK\n";
