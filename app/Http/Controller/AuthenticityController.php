<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Services\{AuthenticityRegistry, AuthenticityService};
use App\Security\Csrf;
use App\Core\ServerErrorMonitor;
use Throwable;

final class AuthenticityController
{
    public function show(): string
    {
        $this->headers();
        $csrf = Csrf::token($_SESSION);
        $root = dirname(__DIR__, 3);
        $asset = static fn(string $path): string => $path.'?v='.substr(hash_file('sha256', $root.'/public'.$path), 0, 16);
        ob_start(); require $root.'/app/Views/authenticity/check.php'; return (string)ob_get_clean();
    }

    public function verify(): string
    {
        $this->headers(); header('Content-Type: application/json; charset=utf-8');
        $reply = static fn(array $data): string => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!Csrf::valid($_SESSION ?? [], $_POST, $_SERVER)) {
            http_response_code(419); return $reply(['error'=>'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.']);
        }
        if (!empty($_FILES) || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048) {
            http_response_code(413); return $reply(['error'=>'Bitte nur Prüfcode oder Fingerabdruck übermitteln.']);
        }
        try {
            $service = AuthenticityService::configured();
            if (!$service) {
                http_response_code(503);
                ServerErrorMonitor::capture(new \RuntimeException('Echtheitsprüfung ist deaktiviert: AUTHENTICITY_CHECK_ENABLED ist nicht 1.'));
                return $reply(['error'=>'Die Prüfung ist derzeit nicht verfügbar. Bitte versuchen Sie es später erneut.']); }
            if (!(new AuthenticityRegistry())->allow((string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
                http_response_code(429); header('Retry-After: 60'); return $reply(['error'=>'Zu viele Prüfungen. Bitte in einer Minute erneut versuchen.']);
            }
            $kind = $_POST['kind'] ?? null; $value = $_POST['value'] ?? null;
            if (!in_array($kind, ['mail','file'], true) || !is_string($value) || strlen($value) > 80) {
                http_response_code(422); return $reply(['error'=>'Bitte einen gültigen Prüfcode oder SHA-256-Fingerabdruck eingeben.']);
            }
            $authority = (string)($_SERVER['HTTP_HOST'] ?? '');
            $matches = $kind === 'mail' ? array_filter([$service->checkMail($value, $authority)]) : $service->checkFile($value, $authority);
            return $reply(['matches'=>array_values($matches)]);
        } catch (Throwable $error) {
            http_response_code(503);
            ServerErrorMonitor::capture($error);
            error_log('Echtheitsprüfung: '.ServerErrorMonitor::redact($error->getMessage()));
            return $reply(['error'=>'Die Prüfung ist derzeit nicht verfügbar. Bitte versuchen Sie es später erneut.']);
        }
    }

    private function headers(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; worker-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    }
}
