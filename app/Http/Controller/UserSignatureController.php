<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;

final class UserSignatureController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        $pdo = Database::pdo();
        \App\Services\UserSignatureSchemaService::ensure($pdo);
        $user = Auth::user() ?: [];
        $userId = (int)($user['id'] ?? \current_user_id() ?? 0);
        $isSuperadmin = Auth::isSuperadmin($userId);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if ((string)($_POST['action'] ?? '') === 'save_layout') {
                if (!$isSuperadmin) {
                    http_response_code(403);
                    exit('Zugriff verweigert.');
                }
                \App\Services\SignatureTemplateService::saveTemplateHtml(\App\Core\Database::pdo(), (string)($_POST['template_html'] ?? ''));
                Audit::log('signature.layout.updated', $userId, 'offer_settings', 'signature_template_html');
                $this->redirect('/system/signature?layout_saved=1#signature-layout');
            }
            if ((string)($_POST['action'] ?? '') === 'import_ad') {
                try {
                    $result = \App\Services\M365ProfileService::read($pdo, $userId);
                    $count = \App\Services\SignatureM365ProfileService::import($pdo, $userId, is_array($result['profile'] ?? null) ? $result['profile'] : [], $userId);
                    Audit::log('signature.user.imported_ad', $userId, 'user', (string)$userId, ['fields' => $count, 'connection_id' => (int)($result['connection']['id'] ?? 0)]);
                    $this->redirect('/system/signature?ad_loaded='.(int)$count);
                } catch (\Throwable $e) {
                    Audit::log('signature.user.import_ad_failed', $userId, 'user', (string)$userId, ['error' => $e->getMessage()]);
                    $this->redirect('/system/signature?ad_error='.\urlencode($e->getMessage()));
                }
            }
            \App\Services\UserSignatureService::saveValues(
                $pdo,
                $userId,
                is_array($_POST['fields'] ?? null) ? $_POST['fields'] : [],
                is_array($_POST['ad_request'] ?? null) ? $_POST['ad_request'] : [],
                $userId
            );
            Audit::log('signature.user.updated', $userId, 'user', (string)$userId);
            $this->redirect('/system/signature?saved=1');
        }

        $rules = \App\Services\SignatureFieldService::rules(\App\Core\Database::pdo());
        $defs = \App\Services\SignatureFieldService::definitions();
        $stored = \App\Services\UserSignatureService::values($pdo, $userId);
        $values = \App\Services\UserSignatureService::effectiveValues($pdo, $userId);
        $template = \App\Services\SignatureTemplateService::templateHtml(\App\Core\Database::pdo());
        $html = \App\Services\SignatureTemplateService::renderHtml(\App\Core\Database::pdo(), $values);
        $plain = \App\Views\UserSignatureRenderer::plain($values);
        $adValues = [];
        $adLoadedAt = '';
        $adError = '';
        try {
            $adResult = \App\Services\M365ProfileService::read($pdo, $userId);
            $adValues = \App\Services\SignatureM365ProfileService::values(is_array($adResult['profile'] ?? null) ? $adResult['profile'] : []);
            $adLoadedAt = (string)($adResult['loaded_at'] ?? '');
        } catch (\Throwable $e) {
            $adError = $e->getMessage();
        }

        return (new \App\Views\ViewRenderer())->render('users/signature', get_defined_vars());
    }
}
