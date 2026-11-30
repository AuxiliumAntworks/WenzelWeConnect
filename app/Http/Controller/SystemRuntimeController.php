<?php

namespace App\Http\Controller;

use App\Core\Audit;
use App\Services\BuildInspectionService;

final class SystemRuntimeController extends AbstractController
{
    public function debugMode(): void
    {
    require_login();
    if (!current_user_is_sysadmin()) { http_response_code(403); exit('Der Debug-Modus ist nur für Sysadmins verfügbar.'); }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Methode nicht erlaubt.'); }
    csrf_check();
    $enabled = (string)($_POST['enabled'] ?? '0') === '1';
    $_SESSION['sysadmin_debug_mode'] = $enabled;
    Audit::log($enabled ? 'system.debug_mode.enabled' : 'system.debug_mode.disabled', current_user_id(), 'system', 'debug_mode');
    $returnPath = trim((string)($_POST['return_path'] ?? '/system'));
    $returnParts = parse_url(\App\Http\SystemUrl::canonical($returnPath));
    $safePath = is_array($returnParts) ? (string)($returnParts['path'] ?? '') : '';
    if ($safePath !== '/system' && !str_starts_with($safePath, '/system/')) { $safePath = '/system'; }
    $safeQuery = is_array($returnParts) ? (string)($returnParts['query'] ?? '') : '';
    redirect($safePath.($safeQuery !== '' ? '?'.$safeQuery : '').'#sysadmin-debug');

    }
    public function buildCheck(): void
    {
        \require_login();
        if (!\current_user_is_sysadmin()) { http_response_code(403); echo 'Nur Sysadmins dürfen den Build-Check öffnen.'; return; }
        $root = dirname(__DIR__, 3);
        $opcacheMessage = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') === 'invalidate_opcache') {
            \csrf_check();
            $opcacheMessage = BuildInspectionService::invalidate($root);
        }
        echo $this->render('system/build-check', BuildInspectionService::inspect($root) + compact('opcacheMessage'));
    }
    public function impersonate(): void
    {
        \App\Auth\Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
        $result = \App\Services\UserImpersonationService::start(\App\Core\Database::pdo(), \current_user_id(), \current_user_is_superadmin(), \current_user_is_sysadmin(), $_SERVER, $_POST, $_SESSION, $_GET);
        if (isset($result['error'])) { http_response_code($result['status']); echo \e($result['error']); return; }
        if (isset($result['redirect'])) {
            if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
            $this->redirect($result['redirect']);
        }
        echo $this->render('users/impersonate', $result['data']);
    }
    public function stopImpersonation(): void
    {
        \App\Auth\Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
        $result = \App\Services\UserImpersonationService::stop($_SESSION);
        if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
        $this->redirect($result['redirect']);
    }
}
