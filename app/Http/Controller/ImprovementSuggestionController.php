<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\ImprovementSuggestionCreateService;
use App\Services\ImprovementSuggestionScreenshotService;
use App\Services\ImprovementSuggestionUrlService;
use App\Services\TrustedNetworkService;
use DomainException;
use Throwable;

final class ImprovementSuggestionController extends AbstractController
{
    public function __construct(
        private readonly ImprovementSuggestionCreateService $creation = new ImprovementSuggestionCreateService(),
        private readonly ImprovementSuggestionScreenshotService $screenshots = new ImprovementSuggestionScreenshotService(),
    ) { parent::__construct(); }

    public function create(): void
    {
        \require_login();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); echo 'Methode nicht erlaubt.'; return; }
        \csrf_check();
        $returnUrl = ImprovementSuggestionUrlService::returnUrl((string)($_POST['return_path'] ?? '/system'));
        try {
            $user = Auth::user() ?: [];
            $user['id'] = \current_user_id();
            $result = $this->creation->create(Database::pdo(), $_POST, (array)($_FILES['screenshot'] ?? []), $user, [
                'host'=>(string)($_SERVER['HTTP_HOST'] ?? ''),
                'server'=>array_intersect_key($_SERVER, array_flip(['HTTP_HOST','HTTPS','HTTP_X_FORWARDED_PROTO'])),
                'referrer'=>(string)($_SERVER['HTTP_REFERER'] ?? ''),
                'client_ip'=>TrustedNetworkService::resolveClientIp($_SERVER) ?: null,
                'user_agent'=>(string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'actor_id'=>$user['id'],
            ]);
        } catch (Throwable $e) {
            $errorReference = 'IV-'.date('Ymd-His').'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $diagnostics = ['post_keys'=>array_keys($_POST),'content_length'=>(int)($_SERVER['CONTENT_LENGTH'] ?? 0),'screenshot_upload_error'=>(int)($_FILES['screenshot']['error'] ?? UPLOAD_ERR_NO_FILE)];
            foreach (['subject','suggestion_description','description_payload','description'] as $field) {
                $diagnostics[$field.'_length'] = is_scalar($_POST[$field] ?? '') ? mb_strlen((string)($_POST[$field] ?? ''),'UTF-8') : 0;
            }
            error_log('Improvement suggestion save failed ['.$errorReference.']: '.$e->getMessage().' | request='.json_encode($diagnostics,JSON_UNESCAPED_SLASHES));
            echo $this->render('system/improvement-suggestion-create-error', ['message'=>$e->getMessage(),'errorReference'=>$errorReference,'diagnostics'=>$diagnostics,'returnUrl'=>$returnUrl]);
            return;
        }
        $this->redirect(ImprovementSuggestionUrlService::returnUrl($returnUrl, $result['flags']));
    }

    public function screenshot(): void
    {
        \require_login();
        if (!\current_user_is_sysadmin()) { http_response_code(403); echo 'Die Verbesserungsvorschläge sind nur für Sysadmins verfügbar.'; return; }
        try { $image = $this->screenshots->find(Database::pdo(), (int)($_GET['id'] ?? 0)); }
        catch (DomainException) { http_response_code(404); echo 'Screenshot nicht gefunden.'; return; }
        header('Content-Type: '.$image['mime']);
        header('Content-Length: '.(string)filesize($image['path']));
        header('Content-Disposition: inline; filename="'.$image['name'].'"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($image['path']);
    }

    public function replyImage(): void
    {
        require_login();
        \App\Auth\Auth::requirePermission('settings.view');
        if (!current_user_is_sysadmin()) { http_response_code(403); return; }
        try {
            $image = (new \App\Services\ImprovementReplyImageService())->find(
                \App\Core\Database::pdo(), (int)($_GET['reply_id'] ?? 0), (int)($_GET['image'] ?? -1)
            );
        } catch (\DomainException) { http_response_code(404); return; }
        header('Content-Type: '.$image['mime']);
        header('Content-Length: '.filesize($image['path']));
        header('Content-Disposition: inline; filename="antwort-bild.'.($image['mime'] === 'image/jpeg' ? 'jpg' : 'png').'"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($image['path']);
    }
}
