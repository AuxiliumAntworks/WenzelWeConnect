<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\Http\SignatureContactRequest;
use App\Services\ContactVCardService;
use App\Services\SignatureContactService;
use App\Views\ViewRenderer;
use PDO;
use Throwable;

final class SignatureContactController
{
    public function __construct(private readonly ?PDO $pdo = null) {}

    public function show(): string
    {
        return $this->respond(SignatureContactRequest::basePath($_SERVER));
    }

    public function showMounted(): string
    {
        return $this->respond('/signatur');
    }

    private function respond(string $basePath): string
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
        header('Referrer-Policy: no-referrer');
        header('Content-Type: text/html; charset=UTF-8');
        $path = SignatureContactRequest::path($_SERVER, $basePath);
        // Direct PHP entry for hosts that do not rewrite contact paths correctly.
        if ($path === '/index.php' && is_string($_GET['contact'] ?? null)) {
            $path = '/'.rawurlencode($_GET['contact']);
        }
        $contact = null;
        $portrait = null;
        $message = 'Der Pfad ist nicht vollständig.';
        $detail = 'Bitte öffnen Sie den vollständigen Kontaktlink aus der E-Mail-Signatur Ihres Ansprechpartners.';
        http_response_code(200);
        if ($path !== '/' && $path !== '/index.php') {
            $email = SignatureContactService::emailFromPath($path);
            try {
                if ($email !== null) {
                    $contact = (new SignatureContactService($this->pdo ?? Database::pdo()))->find($email);
                }
                if ($contact === null) {
                    http_response_code(404);
                    $message = 'Dieser Kontakt ist nicht verfügbar.';
                    $detail = 'Bitte prüfen Sie den Kontaktlink oder wenden Sie sich an Ihren Ansprechpartner.';
                } else {
                    $portrait = SignatureContactService::portrait($contact);
                    if (($_GET['download'] ?? '') === '1') {
                        $content = ContactVCardService::render($contact, $portrait);
                        header('Content-Type: text/vcard; charset=UTF-8');
                        header('Content-Disposition: '.ContactVCardService::downloadDisposition($contact));
                        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' ? '' : $content;
                    }
                }
            } catch (Throwable $error) {
                error_log('Signature contact unavailable: '.$error::class);
                http_response_code(503);
                header('Retry-After: 60');
                $contact = null;
                $message = 'Der Kontakt kann gerade nicht geladen werden.';
                $detail = 'Bitte versuchen Sie es in wenigen Minuten erneut.';
            }
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') { return ''; }
        return (new ViewRenderer())->render('signature-contact/page', [
            'contact'=>$contact, 'portrait'=>$portrait, 'message'=>$message, 'detail'=>$detail,
            'basePath'=>$basePath,
            'footerWebsite'=>SignatureContactService::companyWebsite($this->pdo ?? Database::optionalPdo()),
            'branding'=>\App\Services\SignatureBrandingService::values($this->pdo ?? Database::optionalPdo()),
        ]);
    }

    public function robots(): string
    {
        header('Content-Type: text/plain; charset=UTF-8');
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' ? '' : "User-agent: *\nDisallow: /\n";
    }
}
