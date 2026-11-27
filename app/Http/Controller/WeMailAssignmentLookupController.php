<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\WeMailAssignmentSelectionService;
use Throwable;

final class WeMailAssignmentLookupController
{
    public function search(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('customers.edit');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $kind=(string)($_GET['kind']??'customer');
        if(!in_array($kind,['customer','lead','contact'],true)){http_response_code(400);return '{"ok":false,"items":[]}';}
        // Nutzerentscheidung 26.11.2026: same follow-up rule as the assignment page (TenantWeMail).
        if(!\App\Tenancy\TenantWeMail::actionOpen($kind==='lead'?'lead':'customer')){http_response_code(403);return '{"ok":false,"items":[]}';}
        try{
            $pdo=Database::pdo();
            $mailContext=$kind==='lead'?\App\Services\LeadMailTenantContext::resolve($pdo,(int)Auth::user()['id'],(int)($_GET['connection_id']??0),(int)($_GET['mailbox_id']??0)):null;
            $result=WeMailAssignmentSelectionService::search($pdo,$kind,(string)($_GET['q']??''),(int)($_GET['customer_id']??0),(int)($_GET['page']??1),$mailContext?->access);
            return (string)json_encode(['ok'=>true]+$result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        }catch(Throwable $error){
            error_log('WeMail assignment search failed: '.$error->getMessage());
            \App\Core\ServerErrorMonitor::capture($error);http_response_code(500);return '{"ok":false,"items":[]}';
        }
    }
}
