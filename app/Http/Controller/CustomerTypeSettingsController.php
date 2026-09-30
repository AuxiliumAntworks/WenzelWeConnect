<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CustomerTypeService;
use InvalidArgumentException;

final class CustomerTypeSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('settings.view');
        $error='';$input=[];
        $pdo=Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Auth::requirePermission('settings.edit');
            \csrf_check();
            $input=$_POST;
            try {
                CustomerTypeService::save($pdo,$input);
                $this->redirect('/system/settings/customer-types?saved=1');
            } catch (InvalidArgumentException $failure) {
                http_response_code(422);
                $error=$failure->getMessage();
            }
        }
        return $this->render('settings/customer-types',[
            'rows'=>CustomerTypeService::rows($pdo),
            'installed'=>CustomerTypeService::installed($pdo),
            'canEdit'=>Auth::can('settings.edit'), 'error'=>$error,'input'=>$input,
        ]);
    }
}
