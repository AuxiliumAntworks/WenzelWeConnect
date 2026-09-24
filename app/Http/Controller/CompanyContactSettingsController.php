<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;

/** Old bookmarks lead to the tenant-bound form; old global POSTs must never write. */
final class CompanyContactSettingsController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();Auth::requirePermission('offers.templates');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            http_response_code(409);return 'Firmendaten werden jetzt in der Mandantenpflege bearbeitet. Bitte dort das Formular neu öffnen.';
        }
        $this->redirect('/system/settings/tenant-company-contact',303);
    }
}
