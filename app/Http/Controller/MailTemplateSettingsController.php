<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Services\MailTemplateSettingsService;
use InvalidArgumentException;

final class MailTemplateSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login(); Auth::requirePermission('settings.mail'); \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) { http_response_code(503); return $this->render('settings/mail-templates-missing'); }
            try {
                MailTemplateSettingsService::save($pdo, $_POST, \current_user_id());
            } catch (InvalidArgumentException $error) {
                http_response_code(422);
                return $this->render('settings/mail-templates', ['groups'=>MailTemplateSettingsService::pageData($pdo, $_POST), 'error'=>$error->getMessage()]);
            }
            $this->redirect('/system/settings/mail-templates?saved=1');
        }
        return $this->render('settings/mail-templates', ['groups'=>MailTemplateSettingsService::pageData($pdo)]);
    }
}
