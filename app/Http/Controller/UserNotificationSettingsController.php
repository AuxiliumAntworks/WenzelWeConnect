<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\UserNotificationSettingsService;

final class UserNotificationSettingsController extends AbstractController
{
    public function save(): void
    {
        \require_login(); Auth::requirePermission('users.manage'); \csrf_check();
        $id=(int)($_POST['user_id']??0);
        try {
            UserNotificationSettingsService::save(Database::pdo(),$id,(array)($_POST['preferences']??[]),(int)\current_user_id(),true,Auth::isSysadmin());
        } catch (\Throwable $error) {
            $_SESSION['notification_preferences_error']=$error->getMessage();
            $this->redirect('/system/users/edit?id='.$id.'#notification-preferences');
        }
        $this->redirect('/system/users/edit?id='.$id.'&notification_preferences_saved=1#notification-preferences');
    }
}
