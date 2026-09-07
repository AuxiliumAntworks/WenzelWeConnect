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
    try {
        if (!wenzel_auth_m365_is_enabled()) { throw new RuntimeException('Microsoft Login ist nicht aktiviert.'); }
        $state = (string)($_GET['state'] ?? '');
        if ($state === '' || !hash_equals((string)($_SESSION['wenzel_auth_m365_state'] ?? ''), $state)) { throw new RuntimeException('OAuth-State ist ungültig. Bitte Microsoft Login erneut starten.'); }
        unset($_SESSION['wenzel_auth_m365_state']);
        if (!empty($_GET['error'])) { throw new RuntimeException((string)($_GET['error_description'] ?? $_GET['error'])); }
        $code = (string)($_GET['code'] ?? '');
        if ($code === '') { throw new RuntimeException('Microsoft hat keinen Autorisierungscode geliefert.'); }
        $token = wenzel_auth_m365_exchange_code($code);
        $access = (string)($token['access_token'] ?? '');
        if ($access === '') { throw new RuntimeException('Microsoft hat kein Access Token geliefert.'); }
        $me = \App\Services\GraphClient::request('GET', 'https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName,displayName', $access);
        $email = strtolower(trim((string)($me['mail'] ?? $me['userPrincipalName'] ?? '')));
        if ($email === '') { throw new RuntimeException('Microsoft hat keine E-Mail-Adresse geliefert.'); }
        if (!wenzel_auth_m365_allowed_domain($email)) { throw new RuntimeException('Diese Microsoft-Domain ist für den Login nicht freigegeben.'); }
        $user = wenzel_auth_m365_find_user_by_email($email);
        if (!$user) { throw new RuntimeException('Für '.$email.' existiert kein aktiver Benutzer im System.'); }
        wenzel_auth_m365_record_login($user, $email, $me);

        wenzel_auth_m365_complete_login($user, $email, $me);
        redirect(wenzel_after_login_redirect_path('/admin'));
    } catch (Throwable $e) {
        Audit::log('login.microsoft_failed', null, 'users', null, ['error'=>$e->getMessage()]);
        redirect('/admin/login?oauth_error='.urlencode($e->getMessage()));
    }

};
