<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Services\CustomerPortalPresentationService;

final class CustomerPortalController extends AbstractController
{
    public function index(): string
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
        return $this->render('portal/home', [
            'portal'=>CustomerPortalPresentationService::forHost(Database::pdo(), (string)($_SERVER['HTTP_HOST'] ?? '')),
        ]);
    }
}
