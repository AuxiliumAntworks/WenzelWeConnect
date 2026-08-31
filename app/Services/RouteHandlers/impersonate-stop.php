<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();
    $originUserId = (int)($_SESSION['superadmin_impersonation_origin_user_id'] ?? 0);
    $targetUserId = (int)($_SESSION['superadmin_impersonated_user_id'] ?? 0);
    if ($originUserId > 0) {
        $_SESSION['user_id'] = $originUserId;
        $_SESSION['2fa_passed'] = true;
        Audit::log('superadmin.impersonation.stopped', $originUserId, 'user', (string)$targetUserId, []);
    }
    unset($_SESSION['superadmin_impersonated_user_id']);
    unset($_SESSION['superadmin_impersonation_origin_user_id']);
    unset($_SESSION['superadmin_view_role_id']);
    redirect('/admin?impersonation_stopped=1');

};
