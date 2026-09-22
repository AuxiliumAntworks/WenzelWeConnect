<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\TenderCategoryService;
use InvalidArgumentException;

final class TenderCategorySettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        Auth::requirePermission('offers.templates');
        $error='';$input=[];
        $pdo=Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Auth::requirePermission('tenders.edit');
            \csrf_check();
            $input=$_POST;
            try {
                TenderCategoryService::save($pdo,$input);
                $this->redirect('/system/settings/tender-categories?saved=1');
            } catch (InvalidArgumentException $failure) {
                http_response_code(422);
                $error=$failure->getMessage();
            }
        }
        return $this->render('settings/tender-categories',[
            'rows'=>TenderCategoryService::rows($pdo),
            'installed'=>TenderCategoryService::installed($pdo),
            'canEdit'=>Auth::can('tenders.edit'), 'error'=>$error,'input'=>$input,
        ]);
    }
}
