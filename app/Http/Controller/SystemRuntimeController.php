<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class SystemRuntimeController extends AbstractController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function debugMode(): void { $this->service->handle('debug-mode'); }
    public function buildCheck(): void { $this->service->handle('build-check'); }
    public function impersonate(): void
    {
        \App\Auth\Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
        $result = \App\Services\UserImpersonationService::start(\App\Core\Database::pdo(), \current_user_id(), \current_user_is_superadmin(), \current_user_is_sysadmin(), $_SERVER, $_POST, $_SESSION);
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
