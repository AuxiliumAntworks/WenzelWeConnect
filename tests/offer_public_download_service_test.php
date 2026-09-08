<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\OfferPublicDownloadService as Downloads;
use App\Services\OfferPortalTokenService as Tokens;
use App\Services\OfferPublicPortalService as Portal;
$pdo=domainFixture();
$token=Tokens::token($pdo,21);$offer=Tokens::find($pdo,$token);
$server=['REMOTE_ADDR'=>'192.0.2.10','HTTP_X_FORWARDED_FOR'=>'203.0.113.8','HTTP_REFERER'=>'https://secret:password@example.test/angebot?token=secret#secret','REQUEST_URI'=>'/angebot/download?token=secret','HTTP_COOKIE'=>'secret-cookie','HTTP_AUTHORIZATION'=>'Bearer secret','HTTP_ACCEPT_LANGUAGE'=>'de-AT','HTTP_USER_AGENT'=>'Browser Österreich','HTTP_ACCEPT'=>'application/pdf'];
Downloads::track($pdo,$offer,'Größe.pdf',123,$server);
$row=Downloads::rows($pdo,21)[0];
mailSame('downloaded',$row['status_after'],'Download status recorded');
mailSame('https://example.test/angebot',$row['referrer'],'Referrer query, userinfo and fragment excluded');
mailSame('/angebot/download',$row['request_path'],'Token omitted from request path');
mailCheck(!str_contains(json_encode($row),'secret'),'Secrets excluded from persisted metadata');
mailSame('192.0.2.10',$row['client_ip'],'Untrusted forwarded IP ignored');
mailSame('Browser Österreich',$row['user_agent'],'Unicode agent');
mailSame(1,Downloads::count($pdo,21),'Offer-scoped count');
$pdo->exec("UPDATE offers SET status='accepted',sent_at='2026-09-01 10:00:00' WHERE id=21");
Downloads::track($pdo,$offer,'Größe.pdf',123,[]);
$row=Downloads::rows($pdo,21)[0];
mailSame('accepted',$row['status_before'],'Tracking reloads current status');
mailSame('accepted',$row['status_after'],'Stale snapshot cannot undo acceptance');
mailSame('2026-09-01 10:00:00',$pdo->query('SELECT sent_at FROM offers WHERE id=21')->fetchColumn(),'First delivery time preserved');
$pdo->exec("UPDATE offers SET status='sent' WHERE id=21");
$pdo->exec("CREATE TRIGGER fail_download BEFORE INSERT ON offer_public_pdf_access_log BEGIN SELECT RAISE(FAIL,'forced tracking failure'); END");
mailThrows(static fn()=>Downloads::track($pdo,$offer,'Größe.pdf',123,[]),'forced tracking failure');
mailSame('sent',$pdo->query('SELECT status FROM offers WHERE id=21')->fetchColumn(),'Tracking failure rolls status back');
mailSame(2,Downloads::count($pdo,21),'Failed tracking creates no partial row');
mailSame(0,Downloads::count($pdo,22),'Other offer count isolated');
$log=App\Services\OfferPdfDownloadService::pageData($pdo,21);
mailSame(2,$log['totalAccessCount'],'Prepared administrative log count');
mailSame(2,count($log['rows']),'Prepared administrative log rows');
mailSame(1,$log['uniqueIpCount'],'Prepared unique IP count');
mailThrows(static fn()=>App\Services\OfferPdfDownloadService::pageData($pdo,999),'Angebot nicht gefunden');
// Exercise the complete prepared page, including its capability-bearing links.
$offer=Tokens::find($pdo,$token);
$data=Portal::pageData($pdo,$offer,[])+['token'=>$token,'portalNoindexNofollow'=>true];
set_error_handler(static function(int $severity,string $message): never {throw new RuntimeException($message);});
try {$html=(new App\Views\ViewRenderer())->render('offers/public-portal',$data);}
finally {restore_error_handler();}
foreach (['Müller &amp; Söhne','Überführung Österreich','/angebot/download?token='.$token,'name="token" value="'.$token.'"','Änderungen anfordern'] as $needle) {mailCheck(str_contains($html,$needle),'Public page preserves '.$needle);}
echo "offer public download service test passed\n";
