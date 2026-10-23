<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferServiceParameterSettings;
use App\Services\OfferServiceParameterTexts;
use DomainException;

final class OfferServiceParameterController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.services');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $service = new OfferServiceParameterSettings($pdo);
        $actor = (int)\current_user_id();
        $viewRole = Auth::viewAsRoleId();
        try { $service->authorize($actor, $viewRole); }
        catch (DomainException $error) {
            http_response_code(403);
            return $this->render('settings/block-templates-error', ['title'=>'Kein Zugriff','message'=>$error->getMessage(),'returnUrl'=>'/system/settings/services']);
        }
        $values = OfferServiceParameterTexts::current($pdo);
        $revision = OfferServiceParameterTexts::revision($values);
        $error = '';
        $newParameter = ['label'=>'','unit'=>'','kind'=>'eur'];
        $createError = false;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $createError = ($_POST['action'] ?? '') === 'create';
            if (is_array($_POST['new_parameter'] ?? null)) $newParameter = $_POST['new_parameter'];
            try {
                $service->save($actor, $viewRole, $_POST['parameters'] ?? null, (string)($_POST['revision'] ?? ''), $createError ? $newParameter : null);
                $this->redirect('/system/settings/service-parameters?saved=1', 303);
            } catch (DomainException $exception) {
                http_response_code(409);
                $error = $exception->getMessage();
                // Retain submitted text and original revision; never silently overwrite a concurrent edit.
                $values = is_array($_POST['parameters'] ?? null) ? $_POST['parameters'] : $values;
                $revision = is_string($_POST['revision'] ?? null) ? $_POST['revision'] : '';
            }
        }
        $defaults = OfferServiceParameterTexts::defaults();
        return $this->render('settings/service-parameters', compact('values','revision','error','defaults','newParameter','createError'));
    }
}
