<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\UserViewPreferenceService;

final class UserViewSettingsController extends AbstractController
{
    public function index(): void
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        $userId = (int)(Auth::user()['id'] ?? 0);
        $definitions = UserViewPreferenceService::definitions();
        $error = '';
        $available = true;
        $values = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $change = UserViewPreferenceService::save(Database::pdo(),$userId,$_POST);
                UserViewPreferenceService::synchronizeMemory($_SESSION,$change['after']);
                Audit::log('user.view_preferences.updated',$userId,'user',(string)$userId,$change);
                $this->redirect('/system/view-settings?saved=1');
            } catch (\DomainException $exception) {
                http_response_code(422);
                $error = $exception->getMessage();
            } catch (\Throwable) {
                http_response_code(503);
                $error = 'Die Ansichtseinstellungen konnten nicht gespeichert werden. Bitte später erneut versuchen.';
            }
        }
        try { $values = UserViewPreferenceService::values(Database::pdo(),$userId); }
        catch (\Throwable) {
            $available = false;
            http_response_code(503);
            $error = 'Die Ansichtseinstellungen sind derzeit nicht verfügbar.';
        }
        if ($error !== '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            foreach ($definitions as $key => $definition) {
                $candidate = $_POST[$definition['name']] ?? null;
                if (is_scalar($candidate) && in_array((string)$candidate,array_map('strval',[0,...$definition['options']]),true)) { $values[$key] = (int)$candidate; }
            }
        }
        if ($error !== '' && is_string($_POST['offer_pdf_template'] ?? null)
            && array_key_exists($_POST['offer_pdf_template'],UserViewPreferenceService::OFFER_TEMPLATE_OPTIONS)) {
            $values[UserViewPreferenceService::OFFER_TEMPLATE]=$_POST['offer_pdf_template'];
        }
        echo $this->render('users/view-settings',compact('definitions','values','error','available'));
    }
}
