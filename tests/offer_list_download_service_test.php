<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferListDownloadService;
use App\Views\OfferStatusRenderer;

$pdo = new PDO('sqlite::memory:');
$service = new OfferListDownloadService();
$offers = [['id'=>544, 'status'=>'downloaded'], ['id'=>2, 'status'=>'downloaded', 'downloaded_at'=>'2026-09-22 10:00:00'], ['id'=>3, 'status'=>'sent'], ['id'=>4, 'status'=>'downloaded']];
if ($service->enrich($pdo, $offers) !== $offers) { throw new RuntimeException('Missing log table must be supported'); }
$pdo->exec('CREATE TABLE offer_public_pdf_access_log (offer_id INTEGER, created_at TEXT)');
$pdo->exec("INSERT INTO offer_public_pdf_access_log VALUES (544,'2026-09-20 09:00:00'),(544,'2026-09-21 13:28:33'),(2,'2026-09-21 10:00:00'),(3,'2026-09-21 11:00:00'),(999,'2099-01-01 12:00:00')");
$rows = $service->enrich($pdo, $offers);
if ($rows[0]['downloaded_at'] !== '2026-09-21 13:28:33') { throw new RuntimeException('Latest logged download missing'); }
if ($rows[1] !== $offers[1] || $rows[2] !== $offers[2] || $rows[3] !== $offers[3] || count($rows) !== count($offers)) { throw new RuntimeException('Unrelated rows or newer timestamp changed'); }
$rendered = OfferStatusRenderer::rows($rows, []);
if (!str_contains($rendered[0]['status_html'], 'Zuletzt heruntergeladen am 21.09.2026 um 13:28 Uhr')) { throw new RuntimeException('Logged timestamp not rendered'); }
if ($service->enrich($pdo, []) !== []) { throw new RuntimeException('Empty list changed'); }
echo "Offer download log enrichment: missing schema, latest timestamp, scope and rendering passed.\n";
