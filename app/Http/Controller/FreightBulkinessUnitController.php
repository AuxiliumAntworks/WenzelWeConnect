<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\FreightBulkinessUnitCatalog as Catalog;
use DomainException;

final class FreightBulkinessUnitController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.tariffs');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $actor = (int)\current_user_id();
        $viewRole = Auth::viewAsRoleId();
        try { Catalog::authorize($pdo, $actor, $viewRole); }
        catch (DomainException $failure) {
            http_response_code(403);
            return $this->render('settings/block-templates-error', ['title'=>'Kein Zugriff','message'=>$failure->getMessage(),'returnUrl'=>'/system/settings/offers']);
        }
        $rows = Catalog::current($pdo);
        $revision = Catalog::revision($rows);
        $id = is_string($_GET['edit'] ?? null) ? $_GET['edit'] : '';
        $name = $rows[$id]['name'] ?? '';
        $error = '';
        $fieldError = false;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '!invalid';
            $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
            $revision = is_string($_POST['revision'] ?? null) ? $_POST['revision'] : '';
            try {
                Catalog::save($pdo, $actor, $viewRole, $id, $name, $revision);
                $this->redirect('/system/settings/bulkiness-units?saved=1', 303);
            } catch (DomainException $failure) {
                $status = in_array($failure->getCode(), [403,409,422], true) ? $failure->getCode() : 422;
                http_response_code($status);
                $error = $failure->getMessage();
                $fieldError = $status === 422;
            }
        } elseif ($id !== '' && !isset($rows[$id])) {
            http_response_code(404);
            return $this->render('settings/block-templates-error', ['title'=>'Einheit nicht gefunden','message'=>'Die gewählte Sperrigkeitseinheit ist nicht vorhanden.','returnUrl'=>'/system/settings/bulkiness-units']);
        }
        return $this->render('settings/bulkiness-units', compact('rows','revision','id','name','error','fieldError'));
    }
}
