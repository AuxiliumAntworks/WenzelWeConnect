<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\TenantImprintService;
use DomainException;

final class ImprintController extends AbstractController
{
    public function index(): void
    {
        Auth::requireLogin();
        header('Cache-Control: private, no-store');
        $imprint = null;
        $message = '';
        try {
            $imprint = (new TenantImprintService(Database::pdo()))->current(
                (int)(Auth::user()['id'] ?? 0), $_SESSION
            );
            if ($imprint === null) {
                $message = 'Bitte einen freigegebenen Arbeitsmandanten auswählen.';
            }
        } catch (DomainException) {
            http_response_code(403);
            $message = 'Der Arbeitsmandant ist nicht mehr verfügbar.';
        } catch (\Throwable $error) {
            http_response_code(503);
            error_log('WeConnect Impressum: '.get_class($error));
            $message = 'Das Impressum ist vorübergehend nicht verfügbar.';
        }
        echo $this->render('legal/imprint', compact('imprint', 'message'));
    }
}
