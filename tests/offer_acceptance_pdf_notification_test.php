<?php
declare(strict_types=1);

namespace App\Services {
    // Isolate PDF rendering; acceptance, recipient selection, mail preparation,
    // token validation, the download controller and status tracking stay real.
    final class OfferPdfAttachmentService {
        public static int $calls = 0;
        public static function create(\PDO $pdo, ?int $actorId, int $offerId): array {
            \mailSame(null, $actorId, 'Forwarded PDF requires no logged-in user');
            \mailSame(21, $offerId, 'Mail token resolves the accepted offer');
            self::$calls++;
            return [[], 'angenommen.pdf', '%PDF-accepted-offer'];
        }
    }
}

namespace {
    require __DIR__.'/support/portal_reminder_lead_bootstrap.php';

    use App\Services\OfferPortalActionService as Actions;
    use App\Services\OfferPortalNotificationService as Notices;
    use App\Services\OfferPortalTokenService as Tokens;
    use App\Services\OfferPdfAttachmentService;

    $mode = $argv[1] ?? '';
    if ($mode === '') {
        foreach (['plain', 'html', 'revoked', 'invalid', 'missing'] as $variant) {
            $process = proc_open([PHP_BINARY, __FILE__, $variant], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
            $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            mailSame(0, proc_close($process), $variant.' acceptance mail/download test: '.$out.$err);
        }
        $routes = (string)file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
        mailCheck(str_contains($routes, "\$router->get('/angebot/download', [PublicOfferAssetController::class, 'download'], Router::PUBLIC)"), 'PDF route explicitly permits access without login');
        echo "offer acceptance PDF notification tests passed\n";
        exit;
    }

    $pdo = domainFixture();
    $pdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY,name TEXT)');
    $_SESSION = [];
    $_SERVER = ['REQUEST_METHOD'=>'GET', 'REMOTE_ADDR'=>'192.0.2.1', 'HTTP_HOST'=>'example.test', 'HTTPS'=>'on'];
    // The sales contact deliberately has no corresponding WeConnect user.
    $pdo->exec("INSERT INTO wenzel_contacts (id,name,email,is_active,sort_order) VALUES (14,'Externer Kundenbetreuer','extern@example.test',1,4)");
    $pdo->exec("UPDATE offer_contact_assignments SET contact_id=14 WHERE offer_id=21 AND assignment_role='sales'");
    $pdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role) VALUES (21,11,'processor')");
    communicationSetting($pdo, 'system_mail_template_enabled', $mode === 'html' ? '1' : '0');
    communicationSetting($pdo, 'system_mail_template_logo_url', 'https://example.test/logo.png');
    $token = Tokens::token($pdo, 21);
    mailSame('', Tokens::downloadUrl($pdo, 999), 'Missing offer does not produce a PDF link');
    $transport = new RecordingOfferTransport();
    $notify = static function () use ($pdo, $token, $transport): void {
        mailSame(false, $pdo->inTransaction(), 'Acceptance notification follows commit');
        Notices::notify($pdo, Tokens::find($pdo, $token), 'accepted', '', 'Müller', 'kunde@example.test', $transport, $_SERVER);
    };
    mailSame(['done'=>'accepted'], Actions::apply($pdo, $token, ['customer_action'=>'accepted'], [], null, static function (): void {}, $notify), 'Customer accepts offer');
    mailSame(['joerg@example.test', 'extern@example.test'], array_map(static fn($mail) => $mail->to, $transport->messages), 'Inside and outside sales receive acceptance, including recipients without an account');
    $pdfUrl = 'https://example.test/angebot/download?token='.$token;
    foreach ($transport->messages as $mail) {
        mailCheck(str_contains($mail->body, $pdfUrl), 'Every acceptance notification contains the public PDF URL');
        mailCheck(str_contains($mail->body, 'https://example.test/system/offers/show?id=21'), 'Internal offer link remains available');
        mailSame('kunde@example.test', $mail->replyTo, 'Customer reply-to remains available');
        if ($mode === 'html') {
            mailCheck(str_contains($mail->body, 'href="'.$pdfUrl.'"'), 'PDF link is clickable with the HTML mail template');
        }
    }
    // Follow the URL taken from the delivered mail without a session or account.
    preg_match('~https://example\.test/angebot/download\?token=([a-f0-9]{48})~', $transport->messages[0]->body, $match);
    mailSame($token, $match[1] ?? '', 'Mail reuses the existing offer capability');
    parse_str((string)parse_url($match[0], PHP_URL_QUERY), $_GET);
    if ($mode === 'revoked') {
        $pdo->exec('UPDATE offers SET public_access_enabled=0 WHERE id=21');
        mailSame($pdfUrl, Tokens::downloadUrl($pdo, 21, $_SERVER), 'Generating the link never re-enables disabled access');
    } elseif ($mode === 'invalid') {
        $_GET['token'] = str_repeat('z', 48);
    } elseif ($mode === 'missing') {
        $_GET = ['id'=>21];
    }
    $_SERVER['REQUEST_URI'] = '/angebot/download?'.http_build_query($_GET);
    ob_start();
    (new App\Http\Controller\PublicOfferAssetController())->download();
    $output = (string)ob_get_clean();
    if (in_array($mode, ['revoked', 'invalid', 'missing'], true)) {
        mailSame(404, http_response_code(), 'Unavailable token is rejected without authentication fallback');
        mailSame(0, OfferPdfAttachmentService::$calls, 'Invalid access cannot generate a PDF');
    } else {
        mailSame('%PDF-accepted-offer', $output, 'Forwarded PDF link returns unchanged PDF bytes without login');
        mailSame(1, OfferPdfAttachmentService::$calls, 'PDF is generated once');
        mailSame(1, (int)$pdo->query('SELECT COUNT(*) FROM offer_public_pdf_access_log')->fetchColumn(), 'PDF opening is tracked');
    }
    mailSame('accepted', $pdo->query('SELECT status FROM offers WHERE id=21')->fetchColumn(), 'PDF opening cannot change accepted status');
    $repeat = $mode === 'revoked' ? ['error'=>'token'] : ['done'=>'accepted'];
    mailSame($repeat, Actions::apply($pdo, $token, ['customer_action'=>'accepted'], [], null, static function (): void {}, $notify), 'Repeated action respects acceptance and revocation');
    mailSame(2, count($transport->messages), 'Opening the PDF and repeating acceptance send no duplicate notifications');
}
