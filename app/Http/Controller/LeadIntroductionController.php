<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\NewsletterService;

final class LeadIntroductionController extends AbstractController
{
    public function show(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('customers.edit');
        Auth::requirePermission('newsletters.manage');
        (new NewsletterService(Database::pdo()))->tenantScope()?->requireType('presentation');
        $flash = $_SESSION['lead_introduction_flash'] ?? null;
        unset($_SESSION['lead_introduction_flash']);

        return $this->render('leads/introduction', [
            'templates' => (new NewsletterService(Database::pdo()))->campaignTemplates('presentation'),
            'flash' => $flash,
        ]);
    }
}
