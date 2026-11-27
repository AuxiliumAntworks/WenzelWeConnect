<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\AfterLoginRedirectService;
use App\Services\DevicePairingService;
use App\Services\MicrosoftLoginFlowService;
use App\Services\UserInvitationAcceptanceService;

final class AuthenticationController extends AbstractController
{
    public function microsoftStart(): void
    {
        $this->redirect(MicrosoftLoginFlowService::start(Database::pdo(), $_SERVER, $_SESSION));
    }
    public function microsoftCallback(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
        $pdo = Database::pdo();
        $result = MicrosoftLoginFlowService::callback($pdo, $_GET, $_SERVER, $_SESSION);
        $this->redirect($result['next'] ?? AfterLoginRedirectService::resolve($pdo, (int)($_SESSION['user_id'] ?? 0), Auth::can('customers.edit'), Auth::consumeIntendedUrl('')));
    }
    public function twoFactor(): void { $this->redirect('/system/login'); }
    public function logout(): void
    {
        Audit::log('logout', \current_user_id());
        // Verknüpfte Mandantenkonten mit abmelden; nicht im Ansichtswechsel/Impersonation (fremdes Konto).
        if (!Auth::isImpersonating() && !Auth::isViewAsActive()) {
            try { (new \App\Auth\AccountLinkService(Database::pdo()))->logoutLinked((int)(Auth::user()['id'] ?? 0), microtime(true)); }
            catch (\Throwable) { /* Abmelden darf daran nicht scheitern. */ }
        }
        session_destroy();
        $this->redirect('/system/login');
    }
    public function inviteLogin(): void
    {
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($isPost) { \csrf_check(); }
        $result = UserInvitationAcceptanceService::process(Database::pdo(), trim((string)($_GET['token'] ?? $_POST['token'] ?? '')), $isPost ? $_POST : null);
        if (isset($result['redirect'])) { $this->redirect($result['redirect']); }
        echo $this->render('auth/invitation', $result['data']);
    }
    public function devicePairing(): void
    {
        $pdo = Database::pdo();
        $token = trim((string)($_GET['token'] ?? ''));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $body = json_decode((string)file_get_contents('php://input'), true);
            $result = DevicePairingService::register($pdo, $token, is_array($body) ? $body : [], $_SERVER, $_SESSION);
            $status = (int)($result['status'] ?? 200);
            unset($result['status']);
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        echo $this->render('auth/device-pairing', DevicePairingService::pageData($pdo, $token, $_SESSION, $_SERVER) + ['brandTitle'=>\App\Services\BrandingService::adminTitle($pdo), 'brandSubtitle'=>\App\Services\BrandingService::loginSubtitle($pdo)]);
    }
}
