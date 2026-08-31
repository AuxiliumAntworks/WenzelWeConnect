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
    if (!current_user_is_sysadmin()) { http_response_code(403); exit('Der Debug-Modus ist nur für Sysadmins verfügbar.'); }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Methode nicht erlaubt.'); }
    csrf_check();
    $enabled = (string)($_POST['enabled'] ?? '0') === '1';
    $_SESSION['sysadmin_debug_mode'] = $enabled;
    Audit::log($enabled ? 'system.debug_mode.enabled' : 'system.debug_mode.disabled', current_user_id(), 'system', 'debug_mode');
    $returnPath = trim((string)($_POST['return_path'] ?? '/admin'));
    $returnParts = parse_url($returnPath);
    $safePath = is_array($returnParts) ? (string)($returnParts['path'] ?? '') : '';
    if ($safePath !== '/admin' && !str_starts_with($safePath, '/admin/')) { $safePath = '/admin'; }
    $safeQuery = is_array($returnParts) ? (string)($returnParts['query'] ?? '') : '';
    redirect($safePath.($safeQuery !== '' ? '?'.$safeQuery : '').'#sysadmin-debug');

};
