<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\UserAccountEditorService;
use App\Services\UserEditPageService;
use App\Services\UserInvitationActionService;
use App\Services\UserProfileService;
use App\Services\UserPreferenceService;
use App\Services\UserReassignmentActionService;
use App\Services\UserRoleEditorService;
use App\Services\UserProfilePhotoService;
use Throwable;

final class UserAdministrationController extends AbstractController
{
    private function access(bool $manage = true): void
    {
        Auth::requireLogin();
        if ($manage) { Auth::requirePermission('users.manage'); }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
    }

    private function respond(array $result, string $view): void
    {
        if (isset($result['redirect'])) { $this->redirect($result['redirect']); }
        if (isset($result['error'])) {
            http_response_code((int)($result['status'] ?? 422));
            echo \e($result['error']);
            return;
        }
        echo $this->render($view, $result['data']);
    }

    public function profile(): void
    {
        $this->access(false);
        $permissions = [];
        foreach (UserPreferenceService::definitions() as $definition) {
            if (!empty($definition['permission'])) { $permissions[$definition['permission']] = Auth::can($definition['permission']); }
        }
        // Nutzerauftrag 26.11.2026: Vorbelegung für neue Angebote nur mit Angebotsbearbeitung; Kundenbetreuer wie im Angebotsformular.
        $permissions[UserProfileService::OFFER_DEFAULTS_PERMISSION] = Auth::can('offers.edit');
        $permissions[UserProfileService::OFFER_DEFAULTS_SALES] = \App\Services\SalesAssignmentPolicy::canManage();
        $result = UserProfileService::process(Database::pdo(), Auth::user() ?: [], $permissions, $_GET, $_POST, $_SERVER, $_SESSION, \current_user_id());
        if (isset($result['data']) && is_array($result['data'])) {
            $result['data']['accountLinks'] = AccountLinkController::profileData((int)\current_user_id(), $_SERVER, $_SESSION);
        }
        $this->respond($result, 'users/profile');
    }

    public function edit(): void
    {
        $this->access();
        $pdo = Database::pdo();
        $result = UserAccountEditorService::process($pdo, $_GET, $_POST, $_SERVER, $_SESSION, \current_user_id(), \current_user_is_sysadmin(), \current_user_is_superadmin());
        if (isset($result['data'])) {
            $result['data'] = (new UserEditPageService())->data($pdo, $result['data'], $_GET, $_SESSION, Auth::isSuperadmin(), (int)\current_user_id());
        }
        $this->respond($result, 'users/edit');
    }

    public function editRole(): void
    {
        $this->access();
        $result = UserRoleEditorService::process(Database::pdo(), (int)\current_user_id(), \current_user_is_sysadmin(), $_GET, $_POST, $_SERVER);
        $this->respond($result, 'users/role');
    }

    public function microsoftAssignmentCatalog(): void
    {
        $this->access();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $data=(new \App\Services\UserMicrosoftAssignmentService(Database::pdo()))->catalog((int)\current_user_id(),(int)($_GET['user_id']??0),(int)($_GET['connection_id']??0),(int)($_GET['mailbox_id']??0));
            echo json_encode(['calendars'=>$data['calendars'],'mailboxes'=>$data['mailboxes']],JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            http_response_code(422);
            echo json_encode(['error'=>'Die Kalender und Postfächer konnten nicht geladen werden. Bitte Kontoverbindung und Berechtigung prüfen.']);
        }
    }

    public function provisionMicrosoftCalendars(): void
    {
        $this->access();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $data=(new \App\Services\LeadTenantCalendarProvisionService(Database::pdo()))->ensure(
                (int)\current_user_id(),(int)($_POST['user_id']??0),(int)($_POST['tenant_id']??0),
                (int)($_POST['connection_id']??0),(int)($_POST['mailbox_id']??0),(string)($_POST['expected']??''));
            echo json_encode(['calendars'=>$data['calendars'],'mailboxes'=>$data['mailboxes'],'selection'=>$data['selection'],'created'=>$data['created']],JSON_THROW_ON_ERROR);
        } catch (\DomainException $error) {
            http_response_code(422);
            echo json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            error_log('Microsoft calendar provisioning failed: '.$error->getMessage());
            http_response_code(422);
            echo json_encode(['error'=>'Die Kalender konnten im gewählten Postfach nicht eingerichtet werden. Bitte Microsoft-Kalenderberechtigung prüfen und erneut laden.'],JSON_THROW_ON_ERROR);
        }
    }

    public function reassignRecords(): void
    {
        $this->access();
        $this->respond(UserReassignmentActionService::process(Database::pdo(), $_GET, $_POST, $_SERVER, \current_user_id()), 'users/reassign');
    }

    public function invite(): void
    {
        $this->access();
        $this->respond(UserInvitationActionService::send(Database::pdo(), Auth::user() ?: [], \current_user_id(), \current_user_is_sysadmin(), $_GET, $_POST, $_SERVER), 'users/edit');
    }

    public function microsoftPhoto(): void
    {
        $this->access(false);
        try {
            $photo = UserProfilePhotoService::load(Database::pdo(), (int)\current_user_id(), (int)($_GET['connection_id'] ?? 0));
            header('Content-Type: '.$photo['mime']);
            header('Cache-Control: private, max-age=300');
            header('X-Content-Type-Options: nosniff');
            echo $photo['body'];
        } catch (Throwable) { http_response_code(404); }
    }
}
