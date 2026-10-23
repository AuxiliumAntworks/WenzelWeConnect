<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\FreightPriceUnitCatalog as Catalog;
use DomainException;

final class FreightPriceUnitController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.tariffs');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $actor = (int)\current_user_id();
        $viewRole = Auth::viewAsRoleId();
        try { Catalog::authorize($pdo,$actor,$viewRole); }
        catch (DomainException $e) {
            http_response_code(403);
            return $this->render('settings/block-templates-error',['title'=>'Kein Zugriff','message'=>$e->getMessage(),'returnUrl'=>'/system/settings/offers']);
        }
        $values = Catalog::read($pdo);
        $revision = Catalog::revision($values);
        $error = ''; $newLabel = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                Catalog::save($pdo,$actor,$viewRole,$_POST);
                $this->redirect('/system/settings/freight-price-units?saved=1',303);
            } catch (DomainException $e) {
                http_response_code(422);
                $error = $e->getMessage();
                $values = is_array($_POST['units'] ?? null) ? $_POST['units'] : $values;
                $revision = is_string($_POST['revision'] ?? null) ? $_POST['revision'] : '';
                $newLabel = is_string($_POST['new_label'] ?? null) ? $_POST['new_label'] : '';
            }
        }
        return $this->render('settings/freight-price-units',compact('values','revision','error','newLabel'));
    }
}
