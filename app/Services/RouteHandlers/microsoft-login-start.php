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
    if (!wenzel_auth_m365_is_enabled()) { redirect('/admin/login?oauth_error='.urlencode('Microsoft Login ist nicht aktiviert.')); }
    $clientId = trim((string)offer_setting_value('auth_m365_client_id', ''));
    if ($clientId === '') { redirect('/admin/login?oauth_error='.urlencode('Microsoft Login ist nicht konfiguriert.')); }
    $state = bin2hex(random_bytes(24));
    $_SESSION['wenzel_auth_m365_state'] = $state;
    $params = [
        'client_id' => $clientId,
        'response_type' => 'code',
        'redirect_uri' => wenzel_auth_m365_redirect_uri(),
        'response_mode' => 'query',
        'scope' => wenzel_auth_m365_scope(),
        'state' => $state,
        'prompt' => 'select_account',
    ];
    redirect('https://login.microsoftonline.com/'.wenzel_auth_m365_tenant().'/oauth2/v2.0/authorize?'.http_build_query($params));

};
