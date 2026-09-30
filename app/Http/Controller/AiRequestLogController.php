<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\AiRequestLogService;
use Throwable;

final class AiRequestLogController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        header('Cache-Control: no-store');
        if (!Auth::isSuperadmin()) {
            http_response_code(403);
            return 'Das KI-Protokoll ist ausschließlich für Superadmins verfügbar.';
        }
        try {
            $data = (new AiRequestLogService())->pageData(Database::pdo(), $_GET);
            $data['error'] = '';
        } catch (Throwable) {
            $data = ['error'=>'Das KI-Protokoll ist derzeit nicht verfügbar. Bitte Datenbank und Migration 357 prüfen. Ersatzprotokolle liegen unter storage/logs/ai.'];
        }
        return $this->render('system/ai-request-log', $data);
    }
}
